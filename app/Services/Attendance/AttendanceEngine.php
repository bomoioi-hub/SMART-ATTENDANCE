<?php

namespace App\Services\Attendance;

use App\Enums\DayStatus;
use App\Models\AttendanceEvent;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\OfficialTravelRequest;
use App\Models\OvertimeRequest;
use App\Models\PermissionRequest;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Inti pemrosesan absensi. Semua waktu berasal dari server. Kejadian (attendance_events) adalah sumber kebenaran;
 * rekaman harian (attendance_records) selalu dihitung ulang darinya lewat syncDay().
 */
class AttendanceEngine
{
    public function __construct(public readonly ScheduleResolver $schedules) {}

    /**
     * Menentukan tanggal kerja untuk suatu kejadian, termasuk shift yang melewati tengah malam.
     *
     * @throws AttendanceException
     */
    public function resolve(Employee $employee, string $type, CarbonInterface $now): DaySchedule
    {
        if (! $employee->is_active) {
            throw new AttendanceException('inactive', 'Akun pegawai tidak aktif.');
        }
        $days = collect([0, -1, 1])->map(fn ($d) => $this->schedules->forDate($employee, Carbon::parse($now->toDateString())->addDays($d)));

        if (in_array($type, ['overtime_in', 'overtime_out'], true)) {
            foreach ([$days[0], $days[1]] as $day) {
                if ($this->approvedOn(OvertimeRequest::class, $employee, $day->date)->exists()) {
                    return $day;
                }
            }
            throw new AttendanceException('no_overtime', 'Belum ada pengajuan lembur yang disetujui untuk hari ini.');
        }
        if (in_array($type, ['travel_in', 'travel_out'], true)) {
            if (! $this->approvedOn(OfficialTravelRequest::class, $employee, $days[0]->date)->exists()) {
                throw new AttendanceException('no_travel', 'Belum ada pengajuan dinas luar yang disetujui untuk hari ini.');
            }

            return $days[0];
        }

        $work = $days->filter->isWork();
        if ($type === 'check_in') {
            $match = $work->filter(fn ($s) => $now->between($s->checkInOpens(), $s->checkInCloses()))
                ->sortBy(fn ($s) => abs($now->diffInMinutes($s->start)))->first();
            if ($match) {
                return $match;
            }
        } else {
            $open = AttendanceRecord::where('employee_id', $employee->id)->whereNotNull('check_in_at')->whereNull('check_out_at')
                ->whereDate('work_date', '>=', Carbon::parse($now->toDateString())->subDay())->orderByDesc('work_date')->get();
            foreach ($open as $record) {
                $day = $work->first(fn ($s) => $s->date->isSameDay($record->work_date));
                if ($day && $now->lte($day->checkOutCloses())) {
                    return $day;
                }
            }
            $match = $work->filter(fn ($s) => $now->between($s->start, $s->checkOutCloses()))->sortByDesc(fn ($s) => $s->start)->first();
            if ($match) {
                return $match;
            }
        }

        $today = $days[0];
        if (! $today->isWork()) {
            throw new AttendanceException('not_scheduled', "Anda tidak dijadwalkan bekerja hari ini ({$today->name}).");
        }
        throw new AttendanceException('outside_window', $type === 'check_in'
            ? "Absen masuk dibuka pukul {$today->checkInOpens()->format('H.i')} sampai {$today->checkInCloses()->format('H.i')} untuk jadwal {$today->hours()}."
            : "Absen ini berlaku sejak pukul {$today->start->format('H.i')} sampai {$today->checkOutCloses()->format('H.i')}.");
    }

    /** @throws AttendanceException bila kejadian sejenis sudah tercatat atau urutannya tidak masuk akal */
    public function assertNotDuplicate(Employee $employee, string $type, DaySchedule $day): void
    {
        $events = $this->eventsOn($employee, $day->date);
        $live = $events->whereIn('status', ['accepted', 'pending']);
        if (in_array($type, ['break_start', 'break_end'], true)) {
            $last = $live->whereIn('type', ['break_start', 'break_end'])->last()?->type;
            if ($type === 'break_start' && $last === 'break_start') {
                throw new AttendanceException('duplicate', 'Istirahat sudah dimulai dan belum diakhiri.');
            }
            if ($type === 'break_end' && $last !== 'break_start') {
                throw new AttendanceException('sequence', 'Istirahat belum dimulai.');
            }

            return;
        }
        if ($live->where('type', $type)->isNotEmpty()) {
            throw new AttendanceException('duplicate', (AttendanceEvent::TYPES[$type] ?? 'Absensi').' untuk hari kerja ini sudah tercatat pukul '.$live->where('type', $type)->first()->occurred_at->format('H.i').'.');
        }
        foreach (['overtime_out' => 'overtime_in', 'travel_out' => 'travel_in'] as $out => $in) {
            if ($type === $out && $live->where('type', $in)->isEmpty()) {
                throw new AttendanceException('sequence', AttendanceEvent::TYPES[$in].' belum tercatat.');
            }
        }
    }

    /**
     * Mencatat kejadian secara atomik. $data berisi kolom attendance_events selain identitas dan waktu.
     *
     * @throws AttendanceException
     */
    public function record(Employee $employee, string $type, CarbonInterface $now, array $data = [], ?DaySchedule $day = null): AttendanceEvent
    {
        return DB::transaction(function () use ($employee, $type, $now, $data, $day) {
            // Kunci baris pegawai: dua permintaan bersamaan tidak dapat sama-sama lolos pemeriksaan duplikasi.
            Employee::whereKey($employee->id)->lockForUpdate()->first();
            $day ??= $this->resolve($employee, $type, $now);
            $this->assertNotDuplicate($employee, $type, $day);

            $record = AttendanceRecord::firstOrCreate(
                ['employee_id' => $employee->id, 'work_date' => $day->date->toDateString()],
                ['status' => DayStatus::Pending],
            );
            $event = AttendanceEvent::create([
                'status' => 'accepted', 'method' => 'live_ai', ...$data,
                'receipt_no' => self::receipt($now), 'attendance_record_id' => $record->id,
                'employee_id' => $employee->id, 'type' => $type, 'occurred_at' => $now,
            ]);
            $this->syncDay($employee, $day->date, $now);

            return $event->refresh();
        });
    }

    /** Menghitung ulang rekaman satu hari dari jadwal, kejadian, dan pengajuan yang disetujui. Aman dipanggil berulang. */
    public function syncDay(Employee $employee, CarbonInterface $date, ?CarbonInterface $now = null): ?AttendanceRecord
    {
        $now ??= now();
        $day = $this->schedules->forDate($employee, $date);
        $events = $this->eventsOn($employee, $day->date);
        $ok = $events->where('status', 'accepted');
        $pending = $events->where('status', 'pending')->isNotEmpty();
        $closed = $day->isClosedAt($now);

        $leave = $this->approvedOn(LeaveRequest::class, $employee, $day->date)->with('leaveType')->first();
        $permissions = $this->approvedOn(PermissionRequest::class, $employee, $day->date)->get()->keyBy('kind');
        $travel = $this->approvedOn(OfficialTravelRequest::class, $employee, $day->date)->first();
        $overtime = $this->approvedOn(OvertimeRequest::class, $employee, $day->date)->first();
        $cover = $leave ?? $travel ?? $permissions->first(fn ($p) => in_array($p->kind, ['pribadi', 'tidak_masuk', 'wfh', 'wfa'], true));

        if ($events->isEmpty() && ! $cover && ! $closed) {
            // Hari masih berjalan dan belum ada apa pun; bersihkan sisa rekaman, misalnya setelah pengajuan dibatalkan.
            AttendanceRecord::where('employee_id', $employee->id)->whereDate('work_date', $day->date)->delete();

            return null;
        }

        $in = $ok->whereIn('type', ['check_in', 'travel_in'])->first()?->occurred_at;
        $out = $ok->whereIn('type', ['check_out', 'travel_out'])->last()?->occurred_at;
        [$late, $early, $break, $work, $extra] = [0, 0, 0, 0, 0];
        $inStatus = $outStatus = null;
        $end = $day->end;

        if ($day->isWork()) {
            if ($in) {
                $flex = $day->rule('flex_minutes');
                $late = (int) floor(max(0, $day->start->copy()->addMinutes($flex)->diffInMinutes($in, false)));
                if ($late <= $day->rule('late_tolerance_minutes')) {
                    $late = 0;
                }
                if ($flex > 0 && $in->gt($day->start)) { // jam pulang ikut bergeser sejauh rentang fleksibel
                    $end = $day->end->copy()->addMinutes(min($flex, (int) $day->start->diffInMinutes($in)));
                }
                if ($permissions->has('terlambat')) {
                    $late = 0;
                }
                $inStatus = $late > 0 ? 'terlambat' : 'tepat_waktu';
            }
            if ($out) {
                $early = (int) ceil(max(0, $out->diffInMinutes($end, false)));
                if ($early <= $day->rule('early_leave_tolerance_minutes') || $permissions->has('pulang_awal')) {
                    $early = 0;
                }
                $outStatus = $early > 0 ? 'pulang_awal' : 'tepat_waktu';
            }
        }
        if ($in && $out && $out->gt($in)) {
            $gross = (int) $in->diffInMinutes($out);
            $taken = $this->breakMinutes($ok);
            // Istirahat wajib hanya dipotong bila durasi kerja memang melewatinya.
            $break = $taken ?? ($gross > 300 ? $day->rule('break_minutes') : 0);
            $work = max(0, $gross - $break);
        }
        if ($overtime) {
            $extra = $this->overtimeMinutes($ok, $overtime, $out, $end, $day);
        }

        $status = match (true) {
            $pending => DayStatus::Pending,
            $leave && ! $in => $leave->leaveType->attendance_status === 'sakit' ? DayStatus::Sick : DayStatus::Leave,
            (bool) $travel => DayStatus::Travel,
            $permissions->has('wfh') => DayStatus::Wfh,
            $permissions->has('wfa') => DayStatus::Wfa,
            ! $in && ! $out && ($permissions->has('tidak_masuk') || $permissions->has('pribadi')) => DayStatus::Permission,
            ! $day->isWork() && ! $in => $day->kind === 'holiday' ? DayStatus::Holiday : DayStatus::Unscheduled,
            ! $in && (bool) $out => DayStatus::NoCheckIn,
            $in && ! $out && $closed => DayStatus::NoCheckOut,
            (bool) $in => $late > 0 ? DayStatus::Late : DayStatus::OnTime,
            default => DayStatus::Absent,
        };
        if ($status === DayStatus::Absent && ! $closed) {
            AttendanceRecord::where('employee_id', $employee->id)->whereDate('work_date', $day->date)->delete(); // hanya kejadian ditolak

            return null;
        }
        // Cuti dan sejenisnya pada hari libur tidak mengubah hari libur menjadi hari cuti.
        if (! $day->isWork() && $status !== DayStatus::Pending && in_array($status, [DayStatus::Leave, DayStatus::Sick, DayStatus::Permission], true)) {
            $status = $day->kind === 'holiday' ? DayStatus::Holiday : DayStatus::Unscheduled;
        }

        $record = AttendanceRecord::firstOrNew(['employee_id' => $employee->id, 'work_date' => $day->date->toDateString()]);
        $record->fill([
            'work_schedule_id' => $day->scheduleId, 'shift_template_id' => $day->shiftId, 'schedule_name' => $day->name,
            'scheduled_in' => $day->start, 'scheduled_out' => $day->end,
            'check_in_at' => $in, 'check_out_at' => $out, 'in_status' => $inStatus, 'out_status' => $outStatus,
            'late_minutes' => $late, 'early_minutes' => $early, 'break_minutes' => $break, 'work_minutes' => $work, 'overtime_minutes' => $extra,
            'status' => $status, 'needs_verification' => $pending, 'is_closed' => $closed,
            'is_corrected' => $ok->contains('method', 'correction'),
            'source_type' => $cover?->getMorphClass(), 'source_id' => $cover?->id,
        ])->save();

        return $record;
    }

    /** Menutup hari: membuat status akhir untuk seluruh pegawai aktif, termasuk yang tidak absen sama sekali. */
    public function closeDay(CarbonInterface $date): int
    {
        $n = 0;
        Employee::active()->where(fn ($q) => $q->whereNull('joined_at')->orWhereDate('joined_at', '<=', $date))
            ->with(['unit', 'subunit'])->chunkById(200, function ($rows) use ($date, &$n) {
                foreach ($rows as $employee) {
                    $n += $this->syncDay($employee, $date) ? 1 : 0;
                }
            });

        return $n;
    }

    /** Mode lokasi hari ini: office, remote (WFH/WFA), atau travel. */
    public function locationMode(Employee $employee, CarbonInterface $date, string $type): array
    {
        $travel = $this->approvedOn(OfficialTravelRequest::class, $employee, $date)->with('polygon')->first();
        if ($travel) {
            return ['travel', $travel];
        }
        $remote = $this->approvedOn(PermissionRequest::class, $employee, $date)->whereIn('kind', ['wfh', 'wfa'])->exists();

        return [$remote ? 'remote' : 'office', null];
    }

    public function approvedOn(string $model, Employee $employee, CarbonInterface $date)
    {
        return $model::where('employee_id', $employee->id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date);
    }

    public static function receipt(CarbonInterface $now): string
    {
        return 'SA-'.$now->format('ymd').'-'.strtoupper(Str::random(8));
    }

    private function eventsOn(Employee $employee, CarbonInterface $date)
    {
        return AttendanceEvent::where('employee_id', $employee->id)
            ->whereHas('record', fn ($q) => $q->whereDate('work_date', $date))->orderBy('occurred_at')->orderBy('id')->get();
    }

    private function breakMinutes($events): ?int
    {
        $total = null;
        $start = null;
        foreach ($events->whereIn('type', ['break_start', 'break_end']) as $e) {
            if ($e->type === 'break_start') {
                $start = $e->occurred_at;
            } elseif ($start) {
                $total += (int) $start->diffInMinutes($e->occurred_at);
                $start = null;
            }
        }

        return $total;
    }

    /** Lembur dibayar hanya bila disetujui, dan tidak pernah melebihi menit yang disetujui. */
    private function overtimeMinutes($events, OvertimeRequest $request, ?CarbonInterface $out, ?CarbonInterface $end, DaySchedule $day): int
    {
        $from = $events->firstWhere('type', 'overtime_in')?->occurred_at;
        $to = $events->where('type', 'overtime_out')->last()?->occurred_at;
        if ($from && $to) {
            $actual = (int) max(0, $from->diffInMinutes($to, false));
        } elseif ($out && $end && $day->isWork()) {
            $actual = (int) max(0, $end->diffInMinutes($out, false));
            $actual = $actual >= $day->rule('overtime_after_minutes') ? $actual : 0;
        } else {
            $actual = 0;
        }

        return min($actual, $request->approved_minutes);
    }
}
