<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\OrganizationalUnit;
use App\Models\ShiftTemplate;
use App\Services\Attendance\ScheduleResolver;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ShiftController extends Controller
{
    public function index(Request $request, ScheduleResolver $resolver)
    {
        $f = $request->validate(['week' => 'nullable|date', 'unit' => 'nullable|integer', 'q' => 'nullable|string|max:100']);
        $start = Carbon::parse($f['week'] ?? today())->startOfWeek();
        $days = collect(range(0, 6))->map(fn ($i) => $start->copy()->addDays($i));
        $rows = Employee::active()->with(['unit', 'subunit'])->search($f['q'] ?? null)->when($f['unit'] ?? null, fn ($q, $u) => $q->where('unit_id', $u))->orderBy('name')->paginate(15)->withQueryString();
        $shifts = EmployeeShift::with('shift')->whereIn('employee_id', $rows->pluck('id'))->whereDate('date', '>=', $days->first())->whereDate('date', '<=', $days->last())->get()->keyBy(fn ($s) => $s->employee_id.'|'.$s->date->toDateString());
        $grid = $rows->mapWithKeys(fn ($e) => [$e->id => $days->map(fn ($d) => $resolver->forDate($e, $d))]);

        return view('shifts.index', ['rows' => $rows, 'days' => $days, 'grid' => $grid, 'shifts' => $shifts, 'templates' => ShiftTemplate::where('is_active', true)->orderBy('start_time')->get(), 'units' => OrganizationalUnit::orderBy('name')->pluck('name', 'id'), 'start' => $start]);
    }

    /** Menetapkan pola bergilir, misalnya P,P,S,S,M,M,L, kepada satu unit atau beberapa pegawai. */
    public function assign(Request $request)
    {
        $d = $request->validate([
            'unit_id' => ['nullable', 'required_without:employees', Rule::exists('organizational_units', 'id')->withoutTrashed()], 'employees' => 'nullable|array|max:500', 'employees.*' => Rule::exists('employees', 'id')->withoutTrashed(),
            'from' => 'required|date', 'until' => 'required|date|after_or_equal:from', 'pattern' => 'required|array|min:1|max:31', 'pattern.*' => ['required', 'string'], 'stagger' => 'nullable|integer|between:0,31',
        ]);
        $from = Carbon::parse($d['from']);
        $until = Carbon::parse($d['until']);
        if ($from->diffInDays($until) > 366) {
            return back()->withInput()->with('error', 'Rentang penjadwalan maksimum satu tahun.');
        }
        $ids = ShiftTemplate::where('is_active', true)->pluck('id')->all();
        foreach ($d['pattern'] as $p) {
            if ($p !== 'off' && ! in_array((int) $p, $ids, true)) {
                return back()->withInput()->with('error', 'Pola memuat shift yang tidak dikenal.');
            }
        }
        $employees = ! empty($d['employees']) ? $d['employees'] : Employee::active()->where('unit_id', $d['unit_id'])->orderBy('name')->pluck('id')->all();
        $n = 0;
        DB::transaction(function () use ($employees, $from, $until, $d, &$n) {
            foreach (array_values($employees) as $i => $id) {
                for ($k = 0, $day = $from->copy(); $day->lte($until); $day->addDay(), $k++) {
                    $p = $d['pattern'][($k + $i * (int) ($d['stagger'] ?? 0)) % count($d['pattern'])];
                    $rows[] = ['employee_id' => $id, 'date' => $day->toDateString(), 'shift_template_id' => $p === 'off' ? null : (int) $p, 'is_off' => $p === 'off', 'created_by' => auth()->id(), 'updated_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()];
                    $n++;
                }
                foreach (array_chunk($rows ?? [], 500) as $chunk) {
                    EmployeeShift::upsert($chunk, ['employee_id', 'date'], ['shift_template_id', 'is_off', 'updated_by', 'updated_at']);
                }
                $rows = [];
            }
        });
        AuditLogger::log('shift.assigned', null, [], ['employees' => count($employees), 'from' => $d['from'], 'until' => $d['until'], 'pattern' => $d['pattern']]);

        return back()->with('success', "$n penugasan shift disimpan untuk ".count($employees).' pegawai.');
    }

    public function cell(Request $request)
    {
        $d = $request->validate(['employee_id' => ['required', Rule::exists('employees', 'id')->withoutTrashed()], 'date' => 'required|date_format:Y-m-d', 'value' => 'required|string|max:20']);
        $key = ['employee_id' => $d['employee_id'], 'date' => $d['date']];
        if ($d['value'] === 'default') {
            EmployeeShift::where('employee_id', $d['employee_id'])->whereDate('date', $d['date'])->delete();
        } else {
            abort_unless($d['value'] === 'off' || ShiftTemplate::where('is_active', true)->whereKey($d['value'])->exists(), 422);
            EmployeeShift::updateOrCreate($key, ['shift_template_id' => $d['value'] === 'off' ? null : $d['value'], 'is_off' => $d['value'] === 'off']);
        }
        AuditLogger::log('shift.changed', Employee::find($d['employee_id']), [], $d);

        return response()->json(['ok' => true]);
    }
}
