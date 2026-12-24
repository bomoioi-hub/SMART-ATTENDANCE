<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function employees(Request $request)
    {
        abort_unless($request->user()->can('employees.view_all') || $request->user()->can('team.view'), 403);
        $q = $request->validate(['q' => 'nullable|string|max:100', 'per_page' => 'nullable|integer|between:1,100']);

        return Employee::active()->visibleTo($request->user())->search($q['q'] ?? null)->with(['unit', 'position'])->orderBy('name')->paginate($q['per_page'] ?? 25)
            ->through(fn ($e) => ['id' => $e->id, 'number' => $e->employee_number, 'nip' => $e->nip, 'name' => $e->fullName(), 'unit' => $e->unit?->name, 'position' => $e->position?->name]);
    }

    public function attendance(Request $request)
    {
        abort_unless($request->user()->can('attendance.monitor') || $request->user()->can('team.view'), 403);
        $f = $request->validate(['from' => 'required|date', 'until' => 'required|date|after_or_equal:from', 'per_page' => 'nullable|integer|between:1,200']);

        return AttendanceRecord::with('employee:id,employee_number,name')->whereIn('employee_id', Employee::visibleTo($request->user())->select('employees.id'))->whereDate('work_date', '>=', $f['from'])->whereDate('work_date', '<=', $f['until'])->orderBy('work_date')->orderBy('id')->paginate($f['per_page'] ?? 100)
            ->through(fn ($r) => ['employee' => $r->employee?->employee_number, 'name' => $r->employee?->name, 'date' => $r->work_date->toDateString(), 'status' => $r->status->value, 'check_in' => $r->check_in_at?->toIso8601String(), 'check_out' => $r->check_out_at?->toIso8601String(), 'late_minutes' => $r->late_minutes, 'work_minutes' => $r->work_minutes]);
    }
}
