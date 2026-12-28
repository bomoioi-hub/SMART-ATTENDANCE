<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EmployeeSupervisor;
use App\Models\EmployeeType;
use App\Models\GeofencePolygon;
use App\Models\OrganizationalUnit;
use App\Models\RegisteredDevice;
use App\Models\WorkLocation;
use App\Models\WorkSchedule;
use App\Services\Ai\BiometricVault;
use App\Services\AuditLogger;
use App\Services\Employee\EmployeeService;
use App\Services\Employee\HierarchyService;
use App\Services\Report\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class EmployeeController extends Controller
{
    public function __construct(private readonly EmployeeService $service) {}

    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'unit' => 'nullable|integer', 'type' => 'nullable|integer', 'status' => 'nullable|in:active,inactive,deleted', 'face' => 'nullable|in:none,enrolled']);
        $q = Employee::with(['unit', 'position', 'supervisor', 'type', 'user.roles', 'profile'])->visibleTo($request->user())->search($f['q'] ?? null)
            ->when($f['unit'] ?? null, fn ($w, $v) => $w->where(fn ($x) => $x->where('unit_id', $v)->orWhere('subunit_id', $v)))
            ->when($f['type'] ?? null, fn ($w, $v) => $w->where('employee_type_id', $v))
            ->when(($f['face'] ?? null) === 'enrolled', fn ($w) => $w->where('face_status', 'enrolled'))
            ->when(($f['face'] ?? null) === 'none', fn ($w) => $w->where('face_status', '!=', 'enrolled'));
        match ($f['status'] ?? 'active') {
            'inactive' => $q->where('is_active', false),
            'deleted' => $request->user()->can('employees.manage') ? $q->onlyTrashed() : $q->active(),
            default => $q->active(),
        };

        return view('employees.index', ['rows' => $q->orderBy('name')->paginate(20)->withQueryString(), 'units' => OrganizationalUnit::orderBy('name')->pluck('name', 'id'), 'types' => EmployeeType::orderBy('name')->pluck('name', 'id')]);
    }

    /** Pencarian untuk dropdown atasan dan pemilih pegawai lain. */
    public function options(Request $request, HierarchyService $hierarchy)
    {
        $d = $request->validate(['q' => 'nullable|string|max:100', 'except_tree' => 'nullable|integer']);
        $skip = ! empty($d['except_tree']) ? [(int) $d['except_tree'], ...$hierarchy->descendantIds((int) $d['except_tree'])] : [];

        return Employee::active()->with(['position:id,name', 'unit:id,name'])->search($d['q'] ?? null)->whereNotIn('employees.id', $skip)->orderBy('name')->limit(15)->get()
            ->map(fn ($e) => ['id' => $e->id, 'text' => $e->fullName(), 'sub' => collect([$e->nip ?: $e->employee_number, $e->position?->name, $e->unit?->name])->filter()->implode(' · ')]);
    }

    public function create()
    {
        return view('employees.form', $this->formData(new Employee(['is_active' => true])));
    }

    public function store(Request $request)
    {
        [$e, $password] = $this->service->save($request->validate($this->service->rules()));

        return redirect()->route('employees.show', $e)->with('success', 'Pegawai ditambahkan.')->with('temp_password', $password);
    }

    public function show(Request $request, Employee $employee)
    {
        $u = $request->user();
        abort_unless(Employee::visibleTo($u)->whereKey($employee->id)->exists(), 403);
        $employee->load(['type', 'position', 'unit', 'subunit', 'workLocation', 'supervisor', 'secondSupervisor', 'approver', 'schedule', 'user.roles', 'profile', 'devices', 'supervisorHistory.supervisor', 'histories.author', 'locationAccess.polygon', 'activeTemplate']);

        return view('employees.show', [
            'e' => $employee, 'nik' => $employee->nik && $u->can('employees.manage') ? str_repeat('•', 12).substr($employee->nik, -4) : null,
            'recent' => $employee->attendance()->whereDate('work_date', '<=', today())->orderByDesc('work_date')->limit(10)->get(),
            'subordinates' => $employee->subordinates()->active()->with('position')->orderBy('name')->get(),
        ]);
    }

    public function edit(Employee $employee)
    {
        return view('employees.form', $this->formData($employee));
    }

    public function update(Request $request, Employee $employee)
    {
        $data = $request->validate($this->service->rules($employee));
        if ($request->user()->isSuperAdmin() || ! $employee->isMultiSite()) {
            $data['polygons'] ??= []; // tidak ada yang dicentang berarti dikosongkan; untuk supervisor kolomnya memang tidak ditampilkan
        }
        [, $password] = $this->service->save($data, $employee);

        return redirect()->route('employees.show', $employee)->with('success', 'Perubahan disimpan.')->with('temp_password', $password);
    }

    public function destroy(Request $request, Employee $employee)
    {
        $reason = $request->validate(['change_reason' => 'required|string|min:5|max:255'])['change_reason'];
        abort_if($employee->user_id === $request->user()->id, 422, 'Anda tidak dapat menghapus data diri sendiri.');
        if ($employee->subordinates()->exists()) {
            return back()->with('error', 'Pegawai ini masih menjadi atasan langsung. Pindahkan bawahannya lebih dulu.');
        }
        $this->service->save(['is_active' => false, 'change_reason' => $reason], $employee);
        app(BiometricVault::class)->purge($employee);
        $employee->delete();

        return redirect()->route('employees.index')->with('success', 'Pegawai dihapus dari daftar. Riwayat absensinya tetap tersimpan.');
    }

    public function restore(int $id)
    {
        $e = Employee::onlyTrashed()->findOrFail($id);
        $e->restore();
        $e->update(['face_status' => 'none']);
        AuditLogger::log('employee.restored', $e);

        return redirect()->route('employees.show', $e)->with('success', 'Pegawai dipulihkan dalam keadaan nonaktif. Aktifkan lewat halaman ubah data.');
    }

    public function resetPassword(Employee $employee)
    {
        return back()->with('temp_password', $this->service->resetPassword($employee));
    }

    public function resetFace(Request $request, Employee $employee)
    {
        $this->service->authorizeFaceReset($employee, $request->validate(['change_reason' => 'required|string|min:5|max:255'])['change_reason']);

        return back()->with('success', 'Template wajah lama dihapus. Pegawai dapat melakukan registrasi ulang.');
    }

    public function device(Request $request, Employee $employee, RegisteredDevice $device)
    {
        abort_unless($device->employee_id === $employee->id, 404);
        $action = $request->validate(['action' => 'required|in:approve,block,delete'])['action'];
        AuditLogger::log("device.$action", $employee, ['device' => $device->label, 'status' => $device->status]);
        $action === 'delete' ? $device->delete() : $device->update(['status' => $action === 'approve' ? 'active' : 'blocked', 'approved_by' => $request->user()->id]);

        return back()->with('success', 'Perangkat diperbarui.');
    }

    /** Atasan pengganti dengan masa berlaku. */
    public function acting(Request $request, Employee $employee, HierarchyService $hierarchy)
    {
        $d = $request->validate(['supervisor_id' => ['required', Rule::exists('employees', 'id')->withoutTrashed()], 'valid_from' => 'required|date', 'valid_until' => 'required|date|after_or_equal:valid_from', 'notes' => 'nullable|string|max:255']);
        if ($hierarchy->wouldCreateCycle($employee->id, (int) $d['supervisor_id'])) {
            return back()->withErrors(['supervisor_id' => 'Atasan pengganti tidak boleh pegawai itu sendiri atau bawahannya.']);
        }
        $row = EmployeeSupervisor::create($d + ['employee_id' => $employee->id, 'type' => 'acting']);
        AuditLogger::log('employee.acting_supervisor', $employee, [], $d);

        return back()->with('success', 'Atasan pengganti ditetapkan.');
    }

    public function importForm()
    {
        return view('employees.import', ['columns' => EmployeeService::IMPORT_COLUMNS]);
    }

    public function import(Request $request)
    {
        $file = $request->validate(['file' => 'required|file|max:5120|mimes:xlsx|mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip'])['file'];
        @set_time_limit(300);
        $r = $this->service->import($file->getRealPath());

        return back()->with('success', "Impor selesai: {$r['created']} pegawai baru, {$r['updated']} diperbarui.")->with('accounts', $r['accounts']);
    }

    public function template(TableExporter $exporter)
    {
        return $exporter->xlsx('templat-import-pegawai', EmployeeService::IMPORT_COLUMNS, [
            ['CONTOH-001', '199001012020011001', 'Nama Contoh', 'Dr.', 'M.Kom.', 'contoh@example.org', '081200000000', 'Tetap', EmployeeType::value('code') ?? '', EmployeePosition::value('code') ?? '', 'Penata', 'III/c', OrganizationalUnit::value('code') ?? '', '', '2020-01-01', 'contoh001', 'pegawai'],
        ]);
    }

    public function export(TableExporter $exporter)
    {
        AuditLogger::log('employee.exported');
        $rows = Employee::with(['type', 'position', 'unit', 'supervisor', 'user.roles'])->orderBy('name')->lazy(200)->map(fn ($e) => [
            $e->employee_number, $e->nip, $e->name, $e->front_title, $e->back_title, $e->email, $e->phone, $e->employment_status, $e->type?->code, $e->position?->code,
            $e->rank, $e->grade, $e->unit?->code, $e->supervisor?->employee_number, $e->joined_at?->toDateString(), $e->user?->username, $e->user?->roles->first()?->name,
        ]);

        return $exporter->xlsx('data-pegawai-'.now()->format('Ymd'), EmployeeService::IMPORT_COLUMNS, $rows);
    }

    private function formData(Employee $e): array
    {
        $e->loadMissing(['user.roles', 'supervisor', 'secondSupervisor', 'approver', 'locationAccess']);
        $list = fn ($m) => $m::where('is_active', true)->orderBy('name')->pluck('name', 'id');

        return [
            'e' => $e, 'types' => $list(EmployeeType::class), 'positions' => $list(EmployeePosition::class), 'units' => $list(OrganizationalUnit::class), 'locations' => $list(WorkLocation::class),
            'schedules' => $list(WorkSchedule::class), 'polygons' => $list(GeofencePolygon::class), 'roles' => Role::orderBy('id')->get(), 'selected' => $e->locationAccess->pluck('geofence_polygon_id')->all(),
        ];
    }
}
