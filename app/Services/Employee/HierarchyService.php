<?php

namespace App\Services\Employee;

use App\Models\Employee;
use App\Models\EmployeeSupervisor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Hubungan atasan-bawahan: penetapan, riwayat, dan pencegahan hierarki melingkar. */
class HierarchyService
{
    private const COLUMNS = ['direct' => 'supervisor_id', 'indirect' => 'second_supervisor_id', 'approver' => 'approver_id'];

    private const LABELS = ['direct' => 'atasan langsung', 'indirect' => 'atasan tingkat kedua', 'approver' => 'pejabat penyetuju', 'acting' => 'atasan pengganti'];

    /** Seluruh bawahan (semua tingkat) melalui garis atasan langsung. */
    public function descendantIds(int $employeeId): array
    {
        $children = [];
        foreach (DB::table('employees')->whereNull('deleted_at')->whereNotNull('supervisor_id')->get(['id', 'supervisor_id']) as $row) {
            $children[$row->supervisor_id][] = $row->id;
        }
        $found = [];
        $queue = $children[$employeeId] ?? [];
        while ($queue) {
            $id = array_shift($queue);
            if (isset($found[$id]) || $id === $employeeId) {
                continue;
            }
            $found[$id] = true;
            array_push($queue, ...($children[$id] ?? []));
        }

        return array_keys($found);
    }

    public function wouldCreateCycle(?int $employeeId, ?int $supervisorId): bool
    {
        if (! $employeeId || ! $supervisorId) {
            return false;
        }

        return $employeeId === $supervisorId || in_array($supervisorId, $this->descendantIds($employeeId), true);
    }

    /** Menetapkan atasan dan menyimpan riwayatnya. $type: direct|indirect|approver */
    public function assign(Employee $employee, string $type, ?int $supervisorId, ?string $notes = null): void
    {
        $column = self::COLUMNS[$type];
        if ((int) $employee->$column === (int) $supervisorId) {
            return;
        }
        DB::transaction(function () use ($employee, $type, $supervisorId, $column, $notes) {
            // Kunci baris hierarki supaya dua perubahan bersamaan tidak membentuk lingkaran.
            DB::table('employees')->whereNotNull('supervisor_id')->lockForUpdate()->pluck('id');
            if ($supervisorId === $employee->id || ($type === 'direct' && $this->wouldCreateCycle($employee->id, $supervisorId))) {
                throw ValidationException::withMessages([
                    $column => 'Penetapan '.self::LABELS[$type].' ini membentuk hubungan melingkar. Pilih orang yang bukan pegawai itu sendiri maupun bawahannya.',
                ]);
            }
            EmployeeSupervisor::where('employee_id', $employee->id)->where('type', $type)->whereNull('valid_until')
                ->update(['valid_until' => today()]);
            if ($supervisorId) {
                EmployeeSupervisor::create([
                    'employee_id' => $employee->id, 'supervisor_id' => $supervisorId, 'type' => $type,
                    'valid_from' => today(), 'notes' => $notes,
                ]);
            }
            $employee->auditReason = $notes;
            $employee->update([$column => $supervisorId]);
        });
    }

    /** Atasan pengganti yang berlaku hari ini, bila ada. */
    public function actingSupervisorId(Employee $employee): ?int
    {
        return EmployeeSupervisor::where('employee_id', $employee->id)->where('type', 'acting')
            ->whereDate('valid_from', '<=', today())->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()))
            ->latest('id')->value('supervisor_id');
    }

    /** Pohon organisasi untuk org chart. */
    public function tree(): array
    {
        $rows = Employee::active()->with(['position:id,name', 'unit:id,name', 'profile:id,employee_id,photo_path'])->orderBy('name')->get();
        $by = $rows->groupBy(fn ($e) => $e->supervisor_id && $rows->contains('id', $e->supervisor_id) ? $e->supervisor_id : 0);
        $build = function (int $parent, array $seen) use (&$build, $by) {
            return ($by[$parent] ?? collect())->reject(fn ($e) => in_array($e->id, $seen, true))->map(fn ($e) => [
                'id' => $e->id, 'name' => $e->fullName(), 'initials' => $e->initials(),
                'position' => $e->position?->name, 'unit' => $e->unit?->name,
                'children' => $build($e->id, [...$seen, $e->id]),
            ])->values()->all();
        };

        return $build(0, []);
    }
}
