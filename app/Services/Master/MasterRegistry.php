<?php

namespace App\Services\Master;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EmployeeShift;
use App\Models\EmployeeType;
use App\Models\GeofencePolygon;
use App\Models\HolidayCalendar;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use App\Models\RemunerationRule;
use App\Models\ScoringPolicy;
use App\Models\ShiftTemplate;
use App\Models\WorkLocation;
use App\Models\WorkSchedule;
use App\Services\Metrics\AttendanceMetrics;
use App\Services\Metrics\FormulaEngine;
use Illuminate\Validation\ValidationException;

/** Definisi sumber daya data master: kolom tabel, field formulir, validasi, dan aturan penghapusan. */
class MasterRegistry
{
    public const WEEKDAYS = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function all(): array
    {
        $code = fn (string $table) => self::f('Kode', 'text', "required|string|max:30|alpha_dash|unique:$table,code,{id}");
        $name = self::f('Nama', 'text', 'required|string|max:255');
        $active = self::f('Aktif', 'boolean', 'boolean');
        $units = fn () => ['' => 'Semua unit'] + OrganizationalUnit::orderBy('name')->pluck('name', 'id')->all();
        $yes = fn ($r) => $r->is_active ? 'Aktif' : 'Nonaktif';

        return [
            'departments' => [
                'title' => 'Bidang', 'singular' => 'Bidang', 'model' => Department::class, 'permission' => 'master.manage', 'search' => ['code', 'name'], 'order' => ['name'], 'defaults' => ['is_active' => true],
                'hint' => 'Pengelompokan tertinggi di atas unit kerja, misalnya bidang akademik atau bidang umum.',
                'columns' => ['Kode' => 'code', 'Nama' => 'name', 'Status' => $yes], 'blockers' => [[OrganizationalUnit::class, 'department_id', 'unit kerja']],
                'fields' => fn () => ['code' => $code('departments'), 'name' => $name, 'is_active' => $active],
            ],
            'units' => [
                'title' => 'Unit kerja', 'singular' => 'Unit kerja', 'model' => OrganizationalUnit::class, 'permission' => 'master.manage', 'search' => ['code', 'name'], 'order' => ['name'], 'with' => ['parent', 'department'], 'defaults' => ['is_active' => true],
                'hint' => 'Unit dapat bertingkat. Subunit cukup diberi induk.',
                'columns' => ['Kode' => 'code', 'Nama' => 'name', 'Jenis' => 'type', 'Induk' => fn ($r) => $r->parent?->name, 'Bidang' => fn ($r) => $r->department?->name, 'Status' => $yes],
                'blockers' => [[Employee::class, 'unit_id', 'pegawai'], [OrganizationalUnit::class, 'parent_id', 'subunit']],
                'fields' => fn () => [
                    'code' => $code('organizational_units'), 'name' => $name, 'type' => self::f('Jenis', 'text', 'nullable|string|max:50', 'Fakultas, divisi, bagian, ruang, dan sebagainya.'),
                    'parent_id' => self::f('Unit induk', 'select', 'nullable|exists:organizational_units,id', '', ['' => 'Tanpa induk'] + OrganizationalUnit::orderBy('name')->pluck('name', 'id')->all()),
                    'department_id' => self::f('Bidang', 'select', 'nullable|exists:departments,id', '', ['' => 'Tanpa bidang'] + Department::orderBy('name')->pluck('name', 'id')->all()), 'is_active' => $active,
                ],
                'prepare' => function (array $d, $row) {
                    $parent = $d['parent_id'] ? OrganizationalUnit::find($d['parent_id']) : null;
                    if ($row->id && $parent && in_array($row->id, $parent->ancestorIds(), true)) {
                        throw ValidationException::withMessages(['parent_id' => 'Unit induk tidak boleh unit itu sendiri atau turunannya.']);
                    }

                    return $d;
                },
            ],
            'employee-types' => [
                'title' => 'Jenis pegawai', 'singular' => 'Jenis pegawai', 'model' => EmployeeType::class, 'permission' => 'master.manage', 'search' => ['code', 'name'], 'order' => ['name'], 'defaults' => ['is_active' => true],
                'columns' => ['Kode' => 'code', 'Nama' => 'name', 'Status' => $yes], 'blockers' => [[Employee::class, 'employee_type_id', 'pegawai']],
                'fields' => fn () => ['code' => $code('employee_types'), 'name' => $name, 'is_active' => $active],
            ],
            'positions' => [
                'title' => 'Jabatan', 'singular' => 'Jabatan', 'model' => EmployeePosition::class, 'permission' => 'master.manage', 'search' => ['code', 'name'], 'order' => ['level'], 'defaults' => ['is_active' => true, 'level' => 9],
                'columns' => ['Kode' => 'code', 'Nama' => 'name', 'Tingkat' => 'level', 'Status' => $yes], 'blockers' => [[Employee::class, 'position_id', 'pegawai']],
                'prepare' => self::guardSupervisorPosition(...),
                'fields' => fn () => ['code' => $code('employee_positions'), 'name' => $name, 'level' => self::f('Tingkat', 'number', 'required|integer|between:1,20', '1 adalah tingkat tertinggi.'), 'is_active' => $active],
            ],
            'locations' => [
                'title' => 'Lokasi kerja', 'singular' => 'Lokasi kerja', 'model' => WorkLocation::class, 'permission' => 'locations.manage', 'search' => ['code', 'name'], 'order' => ['name'], 'defaults' => ['is_active' => true],
                'hint' => 'Lokasi adalah tempatnya; batas wilayah absensinya digambar pada menu Area GPS.',
                'columns' => ['Kode' => 'code', 'Nama' => 'name', 'Kategori' => 'category', 'Alamat' => 'address', 'Status' => $yes], 'blockers' => [[GeofencePolygon::class, 'work_location_id', 'area GPS'], [Employee::class, 'work_location_id', 'pegawai']],
                'fields' => fn () => ['code' => $code('work_locations'), 'name' => $name, 'category' => self::f('Kategori', 'text', 'nullable|string|max:50', 'Kampus, rumah sakit, kantor cabang, dan sebagainya.'), 'address' => self::f('Alamat', 'textarea', 'nullable|string|max:1000'), 'is_active' => $active],
            ],
            'schedules' => [
                'title' => 'Jadwal kerja', 'singular' => 'Jadwal kerja', 'model' => WorkSchedule::class, 'permission' => 'schedules.manage', 'search' => ['code', 'name'], 'order' => ['priority', 'desc'], 'with' => ['unit'], 'exclusive' => 'is_default',
                'hint' => 'Prioritas tertinggi menang. Untuk Ramadan, buat jadwal dengan masa berlaku dan prioritas lebih tinggi daripada jadwal biasa.',
                'defaults' => ['is_active' => true, 'type' => 'regular', 'work_days' => [1, 2, 3, 4, 5], 'priority' => 0, 'start_time' => '08:00', 'end_time' => '17:00'] + self::timingDefaults(),
                'columns' => ['Kode' => 'code', 'Nama' => 'name', 'Hari' => fn ($r) => collect($r->work_days)->map(fn ($d) => self::WEEKDAYS[$d] ?? '')->implode(' '), 'Jam' => fn ($r) => substr($r->start_time, 0, 5).'–'.substr($r->end_time, 0, 5), 'Berlaku' => fn ($r) => $r->valid_from ? $r->valid_from->format('d/m/Y').'–'.($r->valid_until?->format('d/m/Y') ?? '…') : 'Selalu', 'Unit' => fn ($r) => $r->unit?->name ?? 'Umum', 'Prioritas' => 'priority', 'Status' => fn ($r) => $r->is_active ? ($r->is_default ? 'Default' : 'Aktif') : 'Nonaktif'],
                'blockers' => [[Employee::class, 'work_schedule_id', 'pegawai']],
                'fields' => fn () => [
                    'code' => $code('work_schedules'), 'name' => $name,
                    'type' => self::f('Jenis', 'select', 'required|in:regular,flexible,ramadan,special', '', ['regular' => 'Reguler', 'flexible' => 'Fleksibel', 'ramadan' => 'Ramadan', 'special' => 'Khusus']),
                    'work_days' => self::f('Hari kerja', 'weekdays', 'required|array|min:1'), ...self::timing(),
                    'friday_start' => self::f('Jam masuk khusus Jumat', 'time', 'nullable|date_format:H:i|required_with:friday_end', 'Kosongkan bila sama dengan hari lain.', virtual: true),
                    'friday_end' => self::f('Jam pulang khusus Jumat', 'time', 'nullable|date_format:H:i|required_with:friday_start', '', virtual: true),
                    'unit_id' => self::f('Berlaku untuk unit', 'select', 'nullable|exists:organizational_units,id', 'Termasuk seluruh subunitnya.', $units()),
                    'valid_from' => self::f('Berlaku mulai', 'date', 'nullable|date'), 'valid_until' => self::f('Berlaku sampai', 'date', 'nullable|date|after_or_equal:valid_from'),
                    'priority' => self::f('Prioritas', 'number', 'required|integer|between:0,100'), 'is_default' => self::f('Jadwal default', 'boolean', 'boolean', 'Dipakai pegawai yang tidak punya jadwal lain.'), 'is_active' => $active,
                ],
                'prepare' => function (array $d) {
                    $d['work_days'] = array_map('intval', $d['work_days']);
                    $d['day_overrides'] = ! empty($d['friday_start']) ? [5 => ['start_time' => $d['friday_start'], 'end_time' => $d['friday_end']]] : null;
                    unset($d['friday_start'], $d['friday_end']);

                    return $d;
                },
            ],
            'shifts' => [
                'title' => 'Templat shift', 'singular' => 'Shift', 'model' => ShiftTemplate::class, 'permission' => 'schedules.manage', 'search' => ['code', 'name'], 'order' => ['start_time'],
                'hint' => 'Tugaskan shift ke pegawai lewat menu Penugasan shift.', 'defaults' => ['is_active' => true, 'color' => '#0b6e4f', 'start_time' => '07:00', 'end_time' => '15:00'] + self::timingDefaults(),
                'columns' => ['Kode' => 'code', 'Nama' => 'name', 'Jam' => fn ($r) => substr($r->start_time, 0, 5).'–'.substr($r->end_time, 0, 5).($r->crosses_midnight ? ' (+1 hari)' : ''), 'Toleransi' => fn ($r) => $r->late_tolerance_minutes.' mnt', 'Status' => $yes],
                'blockers' => [[EmployeeShift::class, 'shift_template_id', 'penugasan']],
                'fields' => fn () => ['code' => $code('shift_templates'), 'name' => $name, 'color' => self::f('Warna', 'color', 'required|regex:/^#[0-9a-fA-F]{6}$/'), ...self::timing(), 'is_active' => $active],
            ],
            'holidays' => [
                'title' => 'Hari libur', 'singular' => 'Hari libur', 'model' => HolidayCalendar::class, 'permission' => 'schedules.manage', 'search' => ['name'], 'order' => ['date', 'desc'], 'with' => ['unit'],
                'hint' => 'Isi berdasarkan SKB Tiga Menteri tentang hari libur nasional dan cuti bersama yang berlaku, ditambah libur institusi.',
                'columns' => ['Tanggal' => fn ($r) => $r->date->translatedFormat('l, j F Y'), 'Nama' => 'name', 'Jenis' => fn ($r) => ['nasional' => 'Libur nasional', 'cuti_bersama' => 'Cuti bersama', 'institusi' => 'Libur institusi'][$r->type], 'Unit' => fn ($r) => $r->unit?->name ?? 'Semua'],
                'fields' => fn () => ['date' => self::f('Tanggal', 'date', 'required|date'), 'name' => $name, 'type' => self::f('Jenis', 'select', 'required|in:nasional,cuti_bersama,institusi', '', ['nasional' => 'Libur nasional', 'cuti_bersama' => 'Cuti bersama', 'institusi' => 'Libur institusi']), 'unit_id' => self::f('Berlaku untuk', 'select', 'nullable|exists:organizational_units,id', '', $units())],
            ],
            'leave-types' => [
                'title' => 'Jenis cuti', 'singular' => 'Jenis cuti', 'model' => LeaveType::class, 'permission' => 'workflows.manage', 'search' => ['code', 'name'], 'order' => ['name'], 'defaults' => ['is_active' => true, 'attendance_status' => 'cuti'],
                'columns' => ['Kode' => 'code', 'Nama' => 'name', 'Kuota tahunan' => fn ($r) => $r->annual_quota === null ? 'Tanpa kuota' : $r->annual_quota.' hari', 'Maks. sekali ajukan' => fn ($r) => $r->max_days ? $r->max_days.' hari' : '–', 'Dokumen' => fn ($r) => $r->requires_document ? 'Wajib' : 'Opsional', 'Status' => $yes],
                'blockers' => [[LeaveRequest::class, 'leave_type_id', 'pengajuan']],
                'fields' => fn () => [
                    'code' => $code('leave_types'), 'name' => $name, 'attendance_status' => self::f('Tercatat sebagai', 'select', 'required|in:cuti,sakit', '', ['cuti' => 'Cuti', 'sakit' => 'Sakit']),
                    'annual_quota' => self::f('Kuota tahunan (hari)', 'number', 'nullable|integer|between:0,365', 'Kosongkan bila tidak memakai kuota.'), 'max_days' => self::f('Maksimum sekali ajukan (hari kerja)', 'number', 'nullable|integer|between:1,365'),
                    'requires_document' => self::f('Wajib dokumen pendukung', 'boolean', 'boolean'), 'is_active' => $active,
                ],
            ],
            'scoring' => [
                'title' => 'Kebijakan penilaian disiplin', 'singular' => 'Kebijakan', 'model' => ScoringPolicy::class, 'permission' => 'settings.attendance', 'search' => ['code', 'name'], 'order' => ['id'], 'exclusive' => 'is_active',
                'hint' => 'Satu kebijakan aktif pada satu waktu. Hasil dibatasi 0 sampai 100. Skor adalah alat bantu, bukan dasar tunggal sanksi.',
                'columns' => ['Kode' => 'code', 'Nama' => 'name', 'Rumus' => 'formula', 'Status' => $yes],
                'fields' => fn () => ['code' => $code('scoring_policies'), 'name' => $name, 'formula' => self::f('Rumus', 'formula', 'required|string|max:2000'), 'weights' => self::f('Bobot', 'params', '', 'Satu per baris, misalnya: bobot_terlambat = 1.5'), 'is_active' => $active],
                'prepare' => fn (array $d) => self::checkFormula($d, 'weights'),
            ],
            'remuneration-rules' => [
                'title' => 'Aturan remunerasi', 'singular' => 'Aturan', 'model' => RemunerationRule::class, 'permission' => 'remuneration.manage', 'search' => ['code', 'name'], 'order' => ['sequence'], 'with' => ['employeeType'], 'defaults' => ['is_active' => true, 'sequence' => 1, 'type' => 'allowance'],
                'hint' => 'Tunjangan menambah, potongan mengurangi. Nilai negatif dibulatkan menjadi nol.',
                'columns' => ['Kode' => 'code', 'Nama' => 'name', 'Jenis' => fn ($r) => $r->type === 'allowance' ? 'Tunjangan' : 'Potongan', 'Rumus' => 'formula', 'Berlaku untuk' => fn ($r) => $r->employeeType?->name ?? 'Semua', 'Status' => $yes],
                'fields' => fn () => [
                    'code' => $code('remuneration_rules'), 'name' => $name, 'type' => self::f('Jenis', 'select', 'required|in:allowance,deduction', '', ['allowance' => 'Tunjangan', 'deduction' => 'Potongan']), 'formula' => self::f('Rumus', 'formula', 'required|string|max:2000'),
                    'parameters' => self::f('Parameter', 'params', '', 'Satu per baris, misalnya: tarif = 35000'), 'employee_type_id' => self::f('Berlaku untuk jenis pegawai', 'select', 'nullable|exists:employee_types,id', '', ['' => 'Semua'] + EmployeeType::orderBy('name')->pluck('name', 'id')->all()),
                    'sequence' => self::f('Urutan', 'number', 'required|integer|between:1,999'), 'is_active' => $active,
                ],
                'prepare' => fn (array $d) => self::checkFormula($d, 'parameters'),
            ],
        ];
    }

    /** "nama = angka" per baris menjadi larik. Baris yang tidak dikenali dipertahankan agar validasi menolaknya. */
    public static function parseParams(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', trim($text)) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            if (preg_match('/^\s*([a-z][a-z0-9_]{0,40})\s*[=:]\s*(-?\d+(?:[.,]\d+)?)\s*$/i', $line, $m)) {
                $out[strtolower($m[1])] = (float) str_replace(',', '.', $m[2]);
            } else {
                $out['baris_'.($i + 1)] = trim($line);
            }
        }

        return $out;
    }

    private static function checkFormula(array $d, string $params): array
    {
        $d[$params] ??= [];
        if ($clash = array_intersect_key($d[$params], AttendanceMetrics::VARIABLES)) {
            throw ValidationException::withMessages([$params => 'Nama ini dipakai sistem: '.implode(', ', array_keys($clash))]);
        }
        if ($error = app(FormulaEngine::class)->check($d['formula'], $d[$params])) {
            throw ValidationException::withMessages(['formula' => $error]);
        }

        return $d;
    }

    private static function f(string $label, string $type, string $rules, string $help = '', array $options = [], bool $virtual = false): array
    {
        return compact('label', 'type', 'rules', 'help', 'options', 'virtual');
    }

    private static function timingDefaults(): array
    {
        return ['checkin_open_minutes' => 120, 'checkin_close_minutes' => 240, 'checkout_close_minutes' => 360, 'late_tolerance_minutes' => 10, 'early_leave_tolerance_minutes' => 0, 'break_start' => '12:00', 'break_minutes' => 60, 'effective_minutes' => 480, 'overtime_after_minutes' => 30, 'flex_minutes' => 0];
    }

    private static function timing(): array
    {
        $m = 'required|integer|between:0,1440';

        return [
            'start_time' => self::f('Jam masuk', 'time', 'required|date_format:H:i'), 'end_time' => self::f('Jam pulang', 'time', 'required|date_format:H:i|different:start_time'),
            'crosses_midnight' => self::f('Melewati tengah malam', 'boolean', 'boolean', 'Jam pulang jatuh pada hari berikutnya.'),
            'checkin_open_minutes' => self::f('Absen masuk dibuka (menit sebelum)', 'number', $m), 'checkin_close_minutes' => self::f('Absen masuk ditutup (menit sesudah)', 'number', $m), 'checkout_close_minutes' => self::f('Absen pulang ditutup (menit sesudah)', 'number', $m),
            'late_tolerance_minutes' => self::f('Toleransi terlambat (menit)', 'number', $m), 'early_leave_tolerance_minutes' => self::f('Toleransi pulang cepat (menit)', 'number', $m),
            'break_start' => self::f('Mulai istirahat', 'time', 'nullable|date_format:H:i'), 'break_minutes' => self::f('Durasi istirahat (menit)', 'number', $m), 'effective_minutes' => self::f('Jam kerja efektif (menit)', 'number', $m),
            'overtime_after_minutes' => self::f('Lembur dihitung setelah (menit)', 'number', $m), 'flex_minutes' => self::f('Rentang fleksibel (menit)', 'number', $m, 'Jam masuk boleh bergeser sejauh ini; jam pulang ikut bergeser.'),
        ];
    }

    /** Mengganti nama jabatan yang sudah dipakai menjadi (atau dari) supervisor setara dengan mengubah hak absen pemegangnya. */
    private static function guardSupervisorPosition(array $d, EmployeePosition $row): array
    {
        if ($row->exists && ! auth()->user()->isSuperAdmin() && (new EmployeePosition($d))->isMultiSite() !== $row->isMultiSite() && Employee::where('position_id', $row->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'Jabatan ini sudah dipakai pegawai. Mengubahnya menjadi atau dari supervisor hanya dapat dilakukan Super Admin.']);
        }

        return $d;
    }
}
