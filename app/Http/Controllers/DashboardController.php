<?php

namespace App\Http\Controllers;

use App\Models\AnomalyDetection;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Services\Approval\ApprovalEngine;
use App\Services\Approval\RequestTypes;
use App\Services\Attendance\ScheduleResolver;
use App\Services\Geo\GeofenceService;
use App\Services\Metrics\AttendanceMetrics;
use App\Services\Metrics\DashboardStats;
use App\Services\Metrics\DisciplineScorer;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardStats $stats)
    {
        $user = $request->user();
        if ($user->can('attendance.monitor')) {
            return view('dashboard.admin', $stats->overview($user) + ['charts' => $stats->charts($user), 'scope' => 'Seluruh institusi']);
        }
        if ($user->can('team.view')) {
            return view('dashboard.team', $stats->overview($user, true) + [
                'charts' => $stats->charts($user, true), 'inbox' => app(ApprovalEngine::class)->inbox($user)->with('requestable.employee')->latest()->limit(6)->get(),
                'anomalies' => AnomalyDetection::with('employee')->whereIn('employee_id', $stats->scope($user, true)->select('employees.id'))->whereIn('status', ['open', 'under_review'])->latest('occurred_at')->limit(5)->get(),
            ]);
        }
        if ($user->employee) {
            return $this->personal($user->employee);
        }

        return view('dashboard.empty');
    }

    /** Angka ringkas untuk pembaruan berkala tanpa memuat ulang halaman. */
    public function live(Request $request, DashboardStats $stats)
    {
        abort_unless($request->user()->can('attendance.monitor') || $request->user()->can('team.view'), 403);

        return response()->json(['time' => now()->format('H.i.s'), 'today' => $stats->today($request->user(), ! $request->user()->can('attendance.monitor'))]);
    }

    private function personal(Employee $e)
    {
        $e->load(['position', 'unit', 'supervisor', 'profile']);
        $now = now();
        $schedules = app(ScheduleResolver::class);
        $day = $schedules->forDate($e, $now);
        $record = AttendanceRecord::where('employee_id', $e->id)->whereDate('work_date', $now)->first();
        // Shift malam yang masih berjalan sejak kemarin tetap ditampilkan.
        $open = AttendanceRecord::where('employee_id', $e->id)->whereDate('work_date', $now->copy()->subDay())->whereNotNull('check_in_at')->whereNull('check_out_at')->first();
        if ($open && ($y = $schedules->forDate($e, $now->copy()->subDay()))->isWork() && $now->lte($y->checkOutCloses()) && ! $record) {
            [$day, $record] = [$y, $open];
        }
        $metrics = app(AttendanceMetrics::class)->forPeriod($now->copy()->startOfMonth(), $now, Employee::whereKey($e->id))->get($e->id) ?? AttendanceMetrics::empty();
        $requests = collect(RequestTypes::MODELS)->flatMap(fn ($m) => $m::where('employee_id', $e->id)->latest()->limit(3)->get())->sortByDesc('created_at')->take(4);

        return view('dashboard.employee', [
            'e' => $e, 'day' => $day, 'record' => $record, 'metrics' => $metrics, 'score' => app(DisciplineScorer::class)->score($metrics), 'requests' => $requests,
            'areas' => app(GeofenceService::class)->allowedPolygons($e, $now),
            'history' => AttendanceRecord::where('employee_id', $e->id)->whereDate('work_date', '<=', $now)->orderByDesc('work_date')->limit(7)->get(),
            'balances' => LeaveType::where('is_active', true)->whereNotNull('annual_quota')->get()->map(fn ($t) => ['name' => $t->name, 'left' => ApprovalEngine::balance($e, $t, $now->year)->remaining(), 'quota' => ApprovalEngine::balance($e, $t, $now->year)->quota]),
            'enrolled' => $e->activeTemplate()->exists(),
        ]);
    }
}
