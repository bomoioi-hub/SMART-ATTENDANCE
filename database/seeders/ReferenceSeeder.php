<?php

namespace Database\Seeders;

use App\Models\ApprovalWorkflow;
use App\Models\EmployeePosition;
use App\Models\EmployeeType;
use App\Models\LeaveType;
use App\Models\ScoringPolicy;
use App\Models\WorkSchedule;
use App\Services\Approval\RequestTypes;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Data acuan yang dibutuhkan setiap instalasi. Aman dijalankan ulang; tidak menimpa perubahan admin. */
class ReferenceSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $new = [];
        foreach (config('attendance.permissions') as $group => $items) {
            foreach ($items as $name => $label) {
                $p = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['label' => $label, 'group' => $group]);
                if ($p->wasRecentlyCreated) {
                    $new[] = $name;
                }
            }
        }
        foreach (config('attendance.roles') as $name => [$label, $permissions]) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['label' => $label, 'is_system' => true]);
            $grant = $permissions === '*' ? Permission::pluck('name')->all() : ($role->wasRecentlyCreated ? $permissions : array_intersect($permissions, $new));
            $role->givePermissionTo($grant);
        }

        foreach ([['PNS', 'PNS'], ['PPPK', 'PPPK'], ['TETAP', 'Pegawai tetap'], ['KONTRAK', 'Pegawai kontrak'], ['HONORER', 'Tenaga honorer'], ['DOSEN', 'Dosen'], ['TENDIK', 'Tenaga kependidikan'], ['OUTSOURCING', 'Pegawai outsourcing'], ['SWASTA', 'Pegawai swasta']] as [$code, $name]) {
            EmployeeType::firstOrCreate(['code' => $code], ['name' => $name]);
        }
        foreach ([['PIMPINAN', 'Pimpinan lembaga', 1], ['KEPALA', 'Kepala unit', 3], ['KASUBBAG', 'Kepala subbagian', 5], ['SVP', 'Supervisor', 7], ['STAF', 'Staf', 9]] as [$code, $name, $level]) {
            EmployeePosition::firstOrCreate(['code' => $code], ['name' => $name, 'level' => $level]);
        }
        foreach ([
            ['TAHUNAN', 'Cuti tahunan', 'cuti', 12, 12, false], ['SAKIT', 'Cuti sakit', 'sakit', null, null, true], ['MELAHIRKAN', 'Cuti melahirkan', 'cuti', null, 90, true],
            ['PENTING', 'Cuti alasan penting', 'cuti', null, 30, false], ['KHUSUS', 'Cuti khusus', 'cuti', null, null, false],
        ] as [$code, $name, $status, $quota, $max, $doc]) {
            LeaveType::firstOrCreate(['code' => $code], ['name' => $name, 'attendance_status' => $status, 'annual_quota' => $quota, 'max_days' => $max, 'requires_document' => $doc]);
        }
        foreach (RequestTypes::LABELS as $type => $label) {
            $w = ApprovalWorkflow::firstOrCreate(['request_type' => $type], ['name' => $label]);
            if ($w->wasRecentlyCreated) {
                $w->steps()->create(['sequence' => 1, 'approver_type' => 'direct_supervisor']);
                $w->steps()->create(['sequence' => 2, 'approver_type' => 'role', 'role_name' => 'admin-kepegawaian']);
            }
        }
        ScoringPolicy::firstOrCreate(['code' => 'DEFAULT'], [
            'name' => 'Kebijakan awal', 'is_active' => true,
            'formula' => 'persen_sah - bobot_alpa * alpa - bobot_terlambat * terlambat - bobot_menit * menit_terlambat - bobot_pulang_cepat * pulang_cepat',
            'weights' => ['bobot_alpa' => 5, 'bobot_terlambat' => 1, 'bobot_menit' => 0.02, 'bobot_pulang_cepat' => 1],
        ]);
        if (! WorkSchedule::exists()) {
            WorkSchedule::create([
                'code' => 'REGULER', 'name' => 'Reguler Senin–Jumat', 'type' => 'regular', 'work_days' => [1, 2, 3, 4, 5], 'start_time' => '08:00', 'end_time' => '16:30',
                'day_overrides' => [5 => ['start_time' => '08:00', 'end_time' => '17:00']], 'late_tolerance_minutes' => 10, 'break_start' => '12:00', 'effective_minutes' => 450, 'is_default' => true,
            ]);
        }
    }
}
