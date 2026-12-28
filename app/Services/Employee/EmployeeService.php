<?php

namespace App\Services\Employee;

use App\Models\Employee;
use App\Models\EmployeeHistory;
use App\Models\EmployeePosition;
use App\Models\EmployeeType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Models\WorkLocation;
use App\Models\WorkSchedule;
use App\Services\Ai\BiometricVault;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Permission\Models\Role;

class EmployeeService
{
    /** Kolom struktur yang perubahannya disimpan sebagai riwayat pegawai. */
    private const TRACKED = ['unit_id', 'subunit_id', 'position_id', 'rank', 'grade', 'employment_status', 'employee_type_id', 'work_location_id', 'work_schedule_id', 'supervisor_id', 'second_supervisor_id', 'approver_id', 'is_active'];

    public const IMPORT_COLUMNS = ['id_pegawai', 'nip', 'nama', 'gelar_depan', 'gelar_belakang', 'email', 'telepon', 'status_kepegawaian', 'kode_jenis', 'kode_jabatan', 'pangkat', 'golongan', 'kode_unit', 'id_atasan', 'tanggal_mulai', 'username', 'role'];

    public function __construct(private readonly HierarchyService $hierarchy, private readonly BiometricVault $vault) {}

    public function rules(?Employee $employee = null): array
    {
        $id = $employee?->id;
        $user = $employee?->user_id;

        return [
            'employee_number' => ['required', 'string', 'max:40', Rule::unique('employees')->ignore($id)],
            'nip' => ['nullable', 'string', 'max:40', Rule::unique('employees')->ignore($id)],
            'nik' => ['nullable', 'digits:16'],
            'name' => ['required', 'string', 'max:255'],
            'front_title' => ['nullable', 'string', 'max:50'],
            'back_title' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:255', 'required_with:username', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() -]+$/'],
            'employment_status' => ['nullable', 'string', 'max:50'],
            'employee_type_id' => ['nullable', Rule::exists('employee_types', 'id')->withoutTrashed()],
            'position_id' => ['nullable', Rule::exists('employee_positions', 'id')->withoutTrashed()],
            'rank' => ['nullable', 'string', 'max:60'],
            'grade' => ['nullable', 'string', 'max:20'],
            'unit_id' => ['nullable', Rule::exists('organizational_units', 'id')->withoutTrashed()],
            'subunit_id' => ['nullable', Rule::exists('organizational_units', 'id')->withoutTrashed()],
            'work_location_id' => ['nullable', Rule::exists('work_locations', 'id')->withoutTrashed()],
            'supervisor_id' => ['nullable', Rule::exists('employees', 'id')->withoutTrashed()],
            'second_supervisor_id' => ['nullable', Rule::exists('employees', 'id')->withoutTrashed()],
            'approver_id' => ['nullable', Rule::exists('employees', 'id')->withoutTrashed()],
            'work_schedule_id' => ['nullable', Rule::exists('work_schedules', 'id')->withoutTrashed()],
            'joined_at' => ['nullable', 'date'],
            'is_active' => ['boolean'],
            'username' => ['nullable', 'string', 'max:60', 'alpha_dash', Rule::unique('users')->ignore($user)],
            'role' => ['nullable', 'required_with:username', Rule::exists('roles', 'name')],
            'polygons' => ['nullable', 'array'],
            'polygons.*' => [Rule::exists('geofence_polygons', 'id')->withoutTrashed()],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'change_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array{0:Employee,1:?string} pegawai dan kata sandi sementara bila akun baru dibuat */
    public function save(array $data, ?Employee $employee = null): array
    {
        $this->guardRole($data['role'] ?? null, $employee?->user);
        $this->guardMultiSite($data, $employee);

        return DB::transaction(function () use ($data, $employee) {
            $before = $employee ? Arr::only($employee->getAttributes(), self::TRACKED) : [];
            $links = Arr::only($data, ['supervisor_id', 'second_supervisor_id', 'approver_id']);
            $attrs = Arr::except($data, ['supervisor_id', 'second_supervisor_id', 'approver_id', 'username', 'role', 'polygons', 'photo', 'change_reason']);
            if (array_key_exists('nik', $attrs) && $attrs['nik'] === null && $employee) {
                unset($attrs['nik']); // dikosongkan berarti tidak diubah; NIK lama tidak pernah ditampilkan penuh
            }
            if (isset($attrs['is_active']) && $employee && (bool) $attrs['is_active'] !== $employee->is_active) {
                $attrs['deactivated_at'] = $attrs['is_active'] ? null : now();
            }
            $reason = $data['change_reason'] ?? null;
            $employee ??= new Employee;
            $employee->auditReason = $reason;
            $employee->fill($attrs)->save();

            foreach (['direct' => 'supervisor_id', 'indirect' => 'second_supervisor_id', 'approver' => 'approver_id'] as $type => $col) {
                if (array_key_exists($col, $links)) {
                    $this->hierarchy->assign($employee, $type, $links[$col] ? (int) $links[$col] : null, $reason);
                }
            }
            if (array_key_exists('polygons', $data)) {
                $this->syncPolygons($employee, $data['polygons'] ?? []);
            }
            if (($data['photo'] ?? null) instanceof UploadedFile) {
                $this->savePhoto($employee, $data['photo']);
            }
            $password = $this->syncUser($employee, $data);
            $after = Arr::only($employee->refresh()->getAttributes(), self::TRACKED);
            $diff = array_filter($after, fn ($v, $k) => $before && (string) ($before[$k] ?? '') !== (string) $v, ARRAY_FILTER_USE_BOTH);
            if (! $before || $diff) {
                EmployeeHistory::create([
                    'employee_id' => $employee->id, 'event' => $before ? (isset($diff['unit_id']) ? 'mutasi' : 'perubahan') : 'pegawai_baru',
                    'before' => $before ? $this->readable(array_intersect_key($before, $diff)) : null, 'after' => $this->readable($before ? $diff : array_filter($after)),
                    'effective_date' => today(), 'reason' => $reason, 'created_by' => Auth::id(),
                ]);
            }

            return [$employee, $password];
        });
    }

    public function resetPassword(Employee $employee): string
    {
        $user = $employee->user ?? throw ValidationException::withMessages(['user' => 'Pegawai ini belum memiliki akun.']);
        $this->guardRole(null, $user);
        $password = $this->temporaryPassword();
        $user->update(['password' => $password, 'must_change_password' => true]);
        $user->tokens()->delete();
        AuditLogger::log('user.password_reset', $user);

        return $password;
    }

    public function authorizeFaceReset(Employee $employee, string $reason): void
    {
        DB::transaction(function () use ($employee, $reason) {
            $this->vault->purge($employee);
            $employee->auditReason = $reason;
            $employee->update(['face_status' => 'reset_authorized']);
            AuditLogger::log('face.reset', $employee, [], [], $reason);
        });
    }

    public function savePhoto(Employee $employee, UploadedFile $file): void
    {
        // Dikodekan ulang lewat GD: membuang metadata EXIF (termasuk lokasi) dan muatan tersembunyi.
        $image = @imagecreatefromstring($file->getContent()) ?: throw ValidationException::withMessages(['photo' => 'Berkas foto tidak dapat dibaca.']);
        $side = min(imagesx($image), imagesy($image));
        $out = imagecreatetruecolor(320, 320);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $image, 0, 0, intdiv(imagesx($image) - $side, 2), intdiv(imagesy($image) - $side, 3), 320, 320, $side, $side);
        ob_start();
        imagejpeg($out, null, 86);
        $path = 'photos/'.Str::uuid().'.jpg';
        Storage::disk('local')->put($path, ob_get_clean());
        $old = $employee->profile?->photo_path;
        $employee->profile()->updateOrCreate([], ['photo_path' => $path]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }

    /**
     * Import XLSX. Seluruh baris divalidasi dulu; bila ada satu saja yang salah, tidak ada yang disimpan.
     *
     * @return array{created:int,updated:int,accounts:list<array{string,string,string}>}
     */
    public function import(string $path): array
    {
        $rows = $this->readRows($path);
        $types = EmployeeType::pluck('id', 'code');
        $positions = EmployeePosition::pluck('id', 'code');
        $units = OrganizationalUnit::pluck('id', 'code');
        $existing = Employee::withTrashed()->with('user')->get()->keyBy('employee_number');
        $errors = [];
        $ready = [];
        $seen = [];
        foreach ($rows as $line => $r) {
            $e = $existing[$r['id_pegawai']] ?? null;
            $data = [
                'employee_number' => $r['id_pegawai'], 'nip' => $r['nip'], 'name' => $r['nama'], 'front_title' => $r['gelar_depan'], 'back_title' => $r['gelar_belakang'],
                'email' => $r['email'], 'phone' => $r['telepon'], 'employment_status' => $r['status_kepegawaian'], 'rank' => $r['pangkat'], 'grade' => $r['golongan'],
                'joined_at' => $r['tanggal_mulai'], 'username' => $r['username'], 'role' => $r['username'] ? ($r['role'] ?: 'pegawai') : null, 'is_active' => true,
            ];
            foreach ([['employee_type_id', 'kode_jenis', $types], ['position_id', 'kode_jabatan', $positions], ['unit_id', 'kode_unit', $units]] as [$col, $src, $map]) {
                $data[$col] = $r[$src] !== null ? ($map[$r[$src]] ?? null) : null;
                if ($r[$src] !== null && $data[$col] === null) {
                    $errors[] = "Baris $line: $src \"{$r[$src]}\" tidak ditemukan di data master.";
                }
            }
            if ($e?->trashed()) {
                $errors[] = "Baris $line: pegawai {$r['id_pegawai']} sudah dihapus. Pulihkan dulu sebelum mengimpor.";
            }
            if (isset($seen[$r['id_pegawai']])) {
                $errors[] = "Baris $line: ID pegawai sama dengan baris {$seen[$r['id_pegawai']]}.";
            }
            $seen[$r['id_pegawai']] = $line;
            foreach (Validator::make($data, $this->rules($e))->errors()->all() as $msg) {
                $errors[] = "Baris $line: $msg";
            }
            $ready[] = [$data, $e, $r['id_atasan'], $line];
        }
        foreach ($ready as [, , $boss, $line]) {
            if ($boss !== null && ! isset($seen[$boss]) && ! isset($existing[$boss])) {
                $errors[] = "Baris $line: id_atasan \"$boss\" tidak ditemukan.";
            }
        }
        if ($errors) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, 30)]);
        }

        return DB::transaction(function () use ($ready) {
            $result = ['created' => 0, 'updated' => 0, 'accounts' => []];
            foreach ($ready as [$data, $e]) {
                [$saved, $password] = $this->save($data + ['change_reason' => 'Import Excel'], $e);
                $result[$e ? 'updated' : 'created']++;
                if ($password) {
                    $result['accounts'][] = [$saved->name, $data['username'], $password];
                }
            }
            foreach ($ready as [$data, , $boss, $line]) {
                if ($boss !== null) {
                    try {
                        $this->hierarchy->assign(Employee::firstWhere('employee_number', $data['employee_number']), 'direct', Employee::where('employee_number', $boss)->value('id'), 'Import Excel');
                    } catch (ValidationException $x) {
                        throw ValidationException::withMessages(['file' => "Baris $line: ".collect($x->errors())->flatten()->first()]);
                    }
                }
            }
            AuditLogger::log('employee.imported', null, [], ['created' => $result['created'], 'updated' => $result['updated']]);

            return $result;
        });
    }

    private function readRows(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        $head = null;
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $n => $row) {
                    $cells = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (trim((string) $v) === '' ? null : trim((string) $v)), $row->toArray());
                    if ($head === null) {
                        $head = array_map(fn ($h) => Str::snake(strtolower((string) $h)), $cells);
                        if ($missing = array_diff(['id_pegawai', 'nama'], $head)) {
                            throw ValidationException::withMessages(['file' => 'Kolom wajib tidak ada: '.implode(', ', $missing).'. Gunakan templat yang disediakan.']);
                        }

                        continue;
                    }
                    if (! array_filter($cells)) {
                        continue;
                    }
                    $line = array_fill_keys(self::IMPORT_COLUMNS, null);
                    foreach ($head as $i => $h) {
                        if (array_key_exists($h, $line)) {
                            $line[$h] = $cells[$i] ?? null;
                        }
                    }
                    $rows[$n] = $line;
                    if (count($rows) > 5000) {
                        throw ValidationException::withMessages(['file' => 'Maksimum 5.000 baris per berkas.']);
                    }
                }
                break; // hanya lembar pertama
            }
        } finally {
            $reader->close();
        }
        if (! $rows) {
            throw ValidationException::withMessages(['file' => 'Berkas tidak berisi data.']);
        }

        return $rows;
    }

    private function syncUser(Employee $employee, array $data): ?string
    {
        $password = null;
        $user = $employee->user;
        if (! $user && ! empty($data['username'])) {
            $password = $this->temporaryPassword();
            $user = User::create(['name' => $employee->name, 'username' => $data['username'], 'email' => $data['email'], 'password' => $password, 'must_change_password' => true]);
            $employee->update(['user_id' => $user->id]);
        } elseif ($user) {
            $user->update(array_filter(['name' => $employee->name, 'username' => $data['username'] ?? null, 'email' => $data['email'] ?? null]) + (array_key_exists('is_active', $data) ? ['is_active' => (bool) $data['is_active']] : []));
        }
        if ($user && ! empty($data['role']) && $user->getRoleNames()->all() !== [$data['role']]) {
            $before = $user->getRoleNames()->all();
            $user->syncRoles([$data['role']]);
            AuditLogger::log('user.role_changed', $user, ['roles' => $before], ['roles' => [$data['role']]]);
        }

        return $password;
    }

    /** Admin kepegawaian tidak boleh memberikan peran yang lebih berkuasa atau mengambil alih akun istimewa. */
    private function guardRole(?string $role, ?User $target): void
    {
        $actor = Auth::user();
        if (! $actor || $actor->can('roles.manage')) {
            return;
        }
        $current = $target?->getRoleNames()->first();
        if ($target && $target->can('roles.manage')) {
            throw ValidationException::withMessages(['role' => 'Akun ini hanya dapat diubah oleh Super Admin.']);
        }
        if ($role && $role !== $current) {
            $granted = Role::findByName($role, 'web')->permissions->pluck('name');
            if ($granted->contains(fn ($p) => ! $actor->can($p) && ! in_array($p, ['team.view', 'team.approve'], true))) {
                throw ValidationException::withMessages(['role' => 'Anda tidak dapat memberikan peran dengan hak akses melebihi milik Anda.']);
            }
        }
    }

    /**
     * Penugasan area bagi jabatan supervisor hanya boleh diubah Super Admin. Mengubah jabatan menjadi supervisor juga ditolak bila
     * pegawai masih memiliki penugasan langsung; tanpa itu, area dapat dititipkan lebih dulu sebelum jabatannya diubah.
     */
    private function guardMultiSite(array $data, ?Employee $employee): void
    {
        $actor = Auth::user();
        if (! $actor || $actor->isSuperAdmin()) {
            return;
        }
        $was = (bool) $employee?->isMultiSite();
        $will = array_key_exists('position_id', $data) ? (bool) EmployeePosition::find($data['position_id'])?->isMultiSite() : $was;
        if (! $was && ! $will) {
            return;
        }
        $before = $employee ? $employee->locationAccess()->whereHas('polygon')->pluck('geofence_polygon_id')->map('intval')->sort()->values()->all() : [];
        $after = array_key_exists('polygons', $data) ? collect($data['polygons'] ?? [])->map('intval')->unique()->sort()->values()->all() : $before;
        $name = $data['name'] ?? $employee?->name;
        if ($before !== $after) {
            throw ValidationException::withMessages(['polygons' => "Penugasan area untuk jabatan supervisor ($name) hanya dapat diubah oleh Super Admin."]);
        }
        if (! $was && $after) {
            throw ValidationException::withMessages(['position_id' => "$name masih ditugaskan ke area tertentu. Minta Super Admin mengubah jabatannya menjadi supervisor."]);
        }
    }

    private function syncPolygons(Employee $employee, array $ids): void
    {
        $before = $employee->locationAccess()->pluck('geofence_polygon_id')->map('intval')->sort()->values()->all();
        $ids = collect($ids)->map('intval')->sort()->values()->all();
        if ($before === $ids) {
            return;
        }
        $employee->locationAccess()->whereNotIn('geofence_polygon_id', $ids)->delete();
        foreach ($ids as $id) {
            $employee->locationAccess()->firstOrCreate(['geofence_polygon_id' => $id]);
        }
        AuditLogger::log('employee.locations_changed', $employee, ['polygons' => $before], ['polygons' => $ids]);
    }

    private function readable(array $values): array
    {
        $names = [
            'unit_id' => ['Unit kerja', OrganizationalUnit::class], 'subunit_id' => ['Subunit', OrganizationalUnit::class], 'position_id' => ['Jabatan', EmployeePosition::class],
            'employee_type_id' => ['Jenis pegawai', EmployeeType::class], 'work_location_id' => ['Lokasi kerja', WorkLocation::class], 'work_schedule_id' => ['Jadwal kerja', WorkSchedule::class],
            'supervisor_id' => ['Atasan langsung', Employee::class], 'second_supervisor_id' => ['Atasan tingkat kedua', Employee::class], 'approver_id' => ['Pejabat penyetuju', Employee::class],
            'rank' => ['Pangkat', null], 'grade' => ['Golongan', null], 'employment_status' => ['Status kepegawaian', null], 'is_active' => ['Aktif', null],
        ];
        $out = [];
        foreach ($values as $k => $v) {
            [$label, $model] = $names[$k];
            $out[$label] = $k === 'is_active' ? ($v ? 'Ya' : 'Tidak') : ($model && $v ? $model::withTrashed()->find($v)?->name : $v);
        }

        return $out;
    }

    private function temporaryPassword(): string
    {
        return Str::password(12, symbols: false).random_int(10, 99);
    }
}
