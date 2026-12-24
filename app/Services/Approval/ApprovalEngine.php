<?php

namespace App\Services\Approval;

use App\Models\ApprovalDelegation;
use App\Models\ApprovalHistory;
use App\Models\ApprovalStep;
use App\Models\ApprovalTask;
use App\Models\ApprovalWorkflow;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Notifications\SystemNotice;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\RiskEngine;
use App\Services\AuditLogger;
use App\Services\Employee\HierarchyService;
use App\Services\Notify\Notifier;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/** Alur persetujuan berjenjang yang dikonfigurasi lewat approval_workflows dan approval_steps. */
class ApprovalEngine
{
    public function __construct(
        private readonly AttendanceEngine $attendance,
        private readonly HierarchyService $hierarchy,
        private readonly Notifier $notifier,
        private readonly RiskEngine $risk,
    ) {}

    public function submit(Model $request): void
    {
        DB::transaction(function () use ($request) {
            $request = $request::lockForUpdate()->find($request->id);
            if ($request->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Pengajuan ini sudah dikirim.']);
            }
            $this->validateForSubmission($request);
            $request->update(['status' => 'submitted', 'submitted_at' => now()]);
            $this->history($request, 'submitted');

            $workflow = ApprovalWorkflow::with('steps')->where('request_type', $request->requestType())->where('is_active', true)->first();
            $employee = $request->employee;
            $seq = 0;
            foreach ($workflow?->steps ?? [] as $step) {
                $approver = match ($step->approver_type) {
                    'direct_supervisor' => $this->hierarchy->actingSupervisorId($employee) ?? $employee->supervisor_id,
                    'second_supervisor' => $employee->second_supervisor_id,
                    'approving_official' => $employee->approver_id,
                    'employee' => $step->employee_id,
                    default => null,
                };
                $isRole = $step->approver_type === 'role';
                $skip = ! $isRole && (! $approver || $approver === $employee->id || ! Employee::active()->whereKey($approver)->exists());
                $task = $request->tasks()->create([
                    'sequence' => ++$seq, 'approver_type' => $step->approver_type, 'approver_employee_id' => $approver,
                    'role_name' => $step->role_name, 'status' => $skip ? 'skipped' : 'waiting',
                ]);
                if ($skip) {
                    $this->history($request, 'skipped', $task->sequence, 'Langkah dilewati: '.(ApprovalStep::TYPES[$step->approver_type] ?? $step->approver_type).' belum ditetapkan atau tidak aktif.');
                }
            }
            if (! $request->tasks()->where('status', 'waiting')->exists()) {
                // Tidak boleh ada pengajuan yang lolos tanpa satu pun pemeriksa.
                $request->tasks()->create(['sequence' => $seq + 1, 'approver_type' => 'role', 'role_name' => 'admin-kepegawaian', 'status' => 'waiting']);
            }
            $this->advance($request);
            if ($request instanceof AttendanceCorrection) {
                $this->risk->afterCorrectionRequest($employee);
            }
        });
        $request->refresh();
    }

    /** Bolehkah pengguna memutuskan tugas ini? Mengembalikan pegawai yang diwakilinya bila melalui delegasi. */
    public function authority(ApprovalTask $task, User $user): array
    {
        $own = $user->employee;
        $requestable = $task->requestable;
        if ($task->status !== 'pending' || ! $requestable || ($own && $requestable->employee_id === $own->id)) {
            return [false, null];
        }
        if ($task->approver_type === 'role') {
            return [$user->hasRole($task->role_name) || ($user->hasRole('super-admin') && $user->can('requests.manage')), null];
        }
        if ($own && $task->approver_employee_id === $own->id) {
            return [$user->can('team.approve'), null];
        }
        if ($own && $this->delegatorsFor($own)->contains($task->approver_employee_id)) {
            return [true, $task->approver_employee_id];
        }

        return [false, null];
    }

    public function decide(ApprovalTask $task, User $user, bool $approve, ?string $notes): void
    {
        DB::transaction(function () use ($task, $user, $approve, $notes) {
            $task = ApprovalTask::lockForUpdate()->findOrFail($task->id);
            [$allowed, $behalf] = $this->authority($task, $user);
            abort_unless($allowed, 403, 'Anda tidak berwenang memutuskan pengajuan ini.');
            $request = $task->requestable;
            $task->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $user->id, 'decided_at' => now(), 'notes' => $notes]);
            $this->history($request, $approve ? 'approved' : 'rejected', $task->sequence, $notes, $behalf);
            AuditLogger::log('request.'.($approve ? 'approved' : 'rejected'), $request, [], ['step' => $task->sequence, 'on_behalf_of' => $behalf], $notes);

            if (! $approve) {
                $request->tasks()->where('status', 'waiting')->update(['status' => 'skipped']);
                $request->update(['status' => 'rejected', 'decided_at' => now()]);
                $this->tellRequester($request, 'Pengajuan ditolak', $notes);

                return;
            }
            $this->advance($request);
        });
    }

    public function cancel(Model $request, User $user, ?string $notes): void
    {
        DB::transaction(function () use ($request, $user, $notes) {
            $request = $request::lockForUpdate()->find($request->id);
            $isOwner = $user->employee?->id === $request->employee_id;
            $isAdmin = $user->can('requests.manage');
            $wasApproved = $request->status === 'approved';
            abort_unless(($isOwner && in_array($request->status, ['draft', 'submitted', 'pending'], true)) || ($isAdmin && in_array($request->status, ['draft', 'submitted', 'pending', 'approved'], true)), 403, 'Pengajuan ini tidak dapat dibatalkan.');
            $request->tasks()->whereIn('status', ['waiting', 'pending'])->update(['status' => 'skipped']);
            $request->update(['status' => 'cancelled', 'decided_at' => now()]);
            $this->history($request, 'cancelled', null, $notes);
            if ($wasApproved) {
                $this->revert($request);
            }
        });
    }

    /** Tugas yang menunggu keputusan pengguna ini, termasuk lewat delegasi. */
    public function inbox(User $user): Builder
    {
        $own = $user->employee;
        $ids = $own ? $this->delegatorsFor($own)->when($user->can('team.approve'), fn ($c) => $c->push($own->id))->all() : [];
        $roles = $user->hasRole('super-admin') ? Role::pluck('name')->all() : $user->getRoleNames()->all();

        return ApprovalTask::where('status', 'pending')
            ->where(fn ($q) => $q->whereIn('approver_employee_id', $ids)->orWhere(fn ($r) => $r->where('approver_type', 'role')->whereIn('role_name', $roles)))
            ->whereHasMorph('requestable', array_values(RequestTypes::MODELS), fn ($q) => $q->when($own, fn ($w) => $w->where('employee_id', '!=', $own->id)));
    }

    private function delegatorsFor(Employee $delegate)
    {
        return ApprovalDelegation::where('delegate_id', $delegate->id)->where('is_active', true)
            ->whereDate('valid_from', '<=', today())->whereDate('valid_until', '>=', today())->pluck('delegator_id');
    }

    private function advance(Model $request): void
    {
        $next = $request->tasks()->where('status', 'waiting')->first();
        if (! $next) {
            $request->update(['status' => 'approved', 'decided_at' => now()]);
            $this->apply($request);
            $this->tellRequester($request, 'Pengajuan disetujui');

            return;
        }
        $next->update(['status' => 'pending']);
        if ($request->status !== 'pending') {
            $request->update(['status' => 'pending']);
        }
        $notice = new SystemNotice('Pengajuan menunggu keputusan Anda', "{$request->employee->name}: {$request->kindLabel()} ({$request->request_no}).", route('approvals.index'), 'approval');
        if ($next->approver_type === 'role') {
            $this->notifier->toRole($next->role_name, $notice);
        } else {
            $ids = ApprovalDelegation::where('delegator_id', $next->approver_employee_id)->where('is_active', true)->whereDate('valid_from', '<=', today())->whereDate('valid_until', '>=', today())->pluck('delegate_id')->push($next->approver_employee_id);
            $this->notifier->toEmployees($ids->all(), $notice);
        }
    }

    private function validateForSubmission(Model $r): void
    {
        $overlap = $r::where('employee_id', $r->employee_id)->whereKeyNot($r->id)->whereIn('status', ['submitted', 'pending', 'approved'])
            ->whereDate('start_date', '<=', $r->end_date)->whereDate('end_date', '>=', $r->start_date)
            ->when($r->requestType() === 'permission', fn ($q) => $q->where('kind', $r->kind))->exists();
        if ($overlap && ! ($r instanceof AttendanceCorrection)) {
            throw ValidationException::withMessages(['start_date' => 'Sudah ada pengajuan sejenis yang berlaku pada tanggal tersebut.']);
        }
        if ($r instanceof LeaveRequest) {
            $type = $r->leaveType;
            $days = $this->attendance->schedules->countWorkingDays($r->employee, $r->start_date, $r->end_date);
            if ($days === 0) {
                throw ValidationException::withMessages(['start_date' => 'Rentang ini tidak memuat hari kerja, jadi tidak perlu cuti.']);
            }
            if ($type->max_days && $days > $type->max_days) {
                throw ValidationException::withMessages(['end_date' => "{$type->name} maksimum {$type->max_days} hari kerja."]);
            }
            if ($type->requires_document && ! $r->document_path) {
                throw ValidationException::withMessages(['document' => "{$type->name} memerlukan dokumen pendukung."]);
            }
            if ($type->annual_quota !== null && self::balance($r->employee, $type, $r->start_date->year)->remaining() < $days) {
                throw ValidationException::withMessages(['end_date' => "Sisa {$type->name} tidak mencukupi untuk $days hari kerja."]);
            }
            $r->update(['working_days' => $days]);
        }
    }

    public static function balance(Employee $employee, LeaveType $type, int $year): LeaveBalance
    {
        return LeaveBalance::firstOrCreate(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year], ['quota' => $type->annual_quota ?? 0, 'used' => 0]);
    }

    /** Dampak setelah persetujuan akhir. */
    private function apply(Model $r): void
    {
        if ($r instanceof LeaveRequest && $r->leaveType->annual_quota !== null) {
            $balance = self::balance($r->employee, $r->leaveType, $r->start_date->year);
            $balance = LeaveBalance::lockForUpdate()->find($balance->id);
            if ($balance->remaining() < $r->working_days) {
                throw ValidationException::withMessages(['notes' => "Sisa {$r->leaveType->name} pegawai tidak lagi mencukupi."]);
            }
            $balance->increment('used', $r->working_days);
        }
        if ($r instanceof OvertimeRequest) {
            $a = Carbon::parse($r->start_time);
            $b = Carbon::parse($r->end_time);
            $r->update(['approved_minutes' => (int) $a->diffInMinutes($b->lte($a) ? $b->addDay() : $b)]);
        }
        if ($r instanceof AttendanceCorrection) {
            $this->applyCorrection($r);
        }
        $this->resync($r);
    }

    private function revert(Model $r): void
    {
        if ($r instanceof LeaveRequest && $r->leaveType->annual_quota !== null) {
            LeaveBalance::where(['employee_id' => $r->employee_id, 'leave_type_id' => $r->leave_type_id, 'year' => $r->start_date->year])->where('used', '>=', $r->working_days)->decrement('used', $r->working_days);
        }
        if ($r instanceof AttendanceCorrection) {
            AttendanceEvent::where('employee_id', $r->employee_id)->where('method', 'correction')->where('reason', $r->request_no)->update(['status' => 'rejected', 'review_notes' => 'Koreksi dibatalkan']);
            AttendanceEvent::where('employee_id', $r->employee_id)->where('status', 'rejected')->where('review_notes', 'Digantikan koreksi '.$r->request_no)->update(['status' => 'accepted', 'review_notes' => null]);
        }
        $this->resync($r);
    }

    /** Kejadian asli tidak dihapus: ditandai digantikan, lalu kejadian koreksi ditambahkan. */
    private function applyCorrection(AttendanceCorrection $r): void
    {
        $record = AttendanceRecord::firstOrCreate(['employee_id' => $r->employee_id, 'work_date' => $r->start_date->toDateString()], ['status' => 'menunggu_verifikasi']);
        $r->update(['attendance_record_id' => $record->id, 'before' => ['check_in_at' => (string) $record->check_in_at, 'check_out_at' => (string) $record->check_out_at, 'status' => $record->status->value]]);
        foreach (['check_in' => $r->requested_in, 'check_out' => $r->requested_out] as $type => $at) {
            if (! $at) {
                continue;
            }
            AttendanceEvent::where('attendance_record_id', $record->id)->where('type', $type)->whereIn('status', ['accepted', 'pending'])
                ->update(['status' => 'rejected', 'review_notes' => 'Digantikan koreksi '.$r->request_no, 'reviewed_by' => Auth::id(), 'reviewed_at' => now()]);
            AttendanceEvent::create([
                'receipt_no' => AttendanceEngine::receipt($at), 'attendance_record_id' => $record->id, 'employee_id' => $r->employee_id,
                'type' => $type, 'occurred_at' => $at, 'method' => 'correction', 'status' => 'accepted', 'reason' => $r->request_no,
                'reviewed_by' => Auth::id(), 'reviewed_at' => now(),
            ]);
        }
    }

    private function resync(Model $r): void
    {
        $this->attendance->schedules->flush();
        for ($d = $r->start_date->copy(); $d->lte($r->end_date); $d->addDay()) {
            $this->attendance->syncDay($r->employee, $d);
        }
    }

    private function history(Model $r, string $action, ?int $sequence = null, ?string $notes = null, ?int $behalf = null): void
    {
        ApprovalHistory::create(['requestable_type' => $r->getMorphClass(), 'requestable_id' => $r->id, 'sequence' => $sequence, 'action' => $action, 'user_id' => Auth::id(), 'on_behalf_of' => $behalf, 'notes' => $notes]);
    }

    private function tellRequester(Model $r, string $title, ?string $notes = null): void
    {
        if ($user = $r->employee->user) {
            $this->notifier->send($user, new SystemNotice($title, "{$r->kindLabel()} ({$r->request_no})".($notes ? ". Catatan: $notes" : '.'), route('requests.show', [$r->requestType(), $r->id]), 'request'));
        }
    }
}
