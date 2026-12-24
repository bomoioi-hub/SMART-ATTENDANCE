<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Services\Approval\RequestTypes;
use App\Services\Attendance\ScheduleResolver;
use App\Services\Geo\GeofenceService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function show(Request $request)
    {
        $u = $request->user();
        $e = $u->employee?->load(['unit', 'position', 'supervisor']);

        return response()->json(['id' => $u->id, 'name' => $u->name, 'username' => $u->username, 'roles' => $u->getRoleNames(), 'employee' => $e ? ['id' => $e->id, 'number' => $e->employee_number, 'nip' => $e->nip, 'name' => $e->fullName(), 'unit' => $e->unit?->name, 'position' => $e->position?->name, 'supervisor' => $e->supervisor?->fullName(), 'face_enrolled' => $e->activeTemplate()->exists()] : null]);
    }

    public function today(Request $request, ScheduleResolver $schedules, GeofenceService $geo)
    {
        $e = $request->user()->employee ?? abort(404, 'Akun belum terhubung dengan pegawai.');
        $day = $schedules->forDate($e, now());
        $r = AttendanceRecord::where('employee_id', $e->id)->whereDate('work_date', today())->first();

        return response()->json([
            'server_time' => now()->toIso8601String(), 'schedule' => ['kind' => $day->kind, 'name' => $day->name, 'start' => $day->start?->toIso8601String(), 'end' => $day->end?->toIso8601String()],
            'record' => $r ? $this->record($r) : null, 'areas' => $geo->allowedPolygons($e, now())->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'geometry' => $p->geometry()]),
        ]);
    }

    public function attendance(Request $request)
    {
        $e = $request->user()->employee ?? abort(404, 'Akun belum terhubung dengan pegawai.');
        $m = Carbon::createFromFormat('Y-m-d', ($request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m')).'-01');

        return response()->json(['month' => $m->format('Y-m'), 'data' => AttendanceRecord::where('employee_id', $e->id)->whereYear('work_date', $m->year)->whereMonth('work_date', $m->month)->orderBy('work_date')->get()->map(fn ($r) => $this->record($r))]);
    }

    public function requests(Request $request)
    {
        $id = $request->user()->employee?->id ?? abort(404, 'Akun belum terhubung dengan pegawai.');

        return response()->json(['data' => collect(RequestTypes::MODELS)->flatMap(fn ($m, $t) => $m::where('employee_id', $id)->latest()->limit(20)->get()->map(fn ($r) => ['type' => $t, 'number' => $r->request_no, 'kind' => $r->kindLabel(), 'start_date' => $r->start_date->toDateString(), 'end_date' => $r->end_date->toDateString(), 'status' => $r->status]))->values()]);
    }

    private function record(AttendanceRecord $r): array
    {
        return ['date' => $r->work_date->toDateString(), 'status' => $r->status->value, 'status_label' => $r->status->label(), 'check_in' => $r->check_in_at?->toIso8601String(), 'check_out' => $r->check_out_at?->toIso8601String(), 'late_minutes' => $r->late_minutes, 'early_minutes' => $r->early_minutes, 'work_minutes' => $r->work_minutes, 'overtime_minutes' => $r->overtime_minutes, 'corrected' => $r->is_corrected];
    }
}
