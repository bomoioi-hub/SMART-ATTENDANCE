<?php

namespace App\Http\Controllers;

use App\Models\AnomalyDetection;
use App\Models\Employee;
use App\Services\Ai\AnalyticsService;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnomalyController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(array_keys(AnomalyDetection::STATUSES))], 'risk' => 'nullable|in:low,medium,high', 'type' => ['nullable', Rule::in(array_keys(AnomalyDetection::TYPES))], 'q' => 'nullable|string|max:100']);
        $scope = AnomalyDetection::whereIn('employee_id', Employee::withTrashed()->visibleTo($request->user())->select('employees.id'));
        $rows = (clone $scope)->with(['employee.unit', 'reviewer'])->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->when($f['risk'] ?? null, fn ($q, $v) => $q->where('risk_level', $v))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))->when($f['q'] ?? null, fn ($q, $v) => $q->whereHas('employee', fn ($w) => $w->search($v)))->latest('occurred_at')->paginate(20)->withQueryString();

        return view('anomalies.index', ['rows' => $rows, 'counts' => (clone $scope)->groupBy('status')->selectRaw('status, count(*) n')->pluck('n', 'status')]);
    }

    public function show(Request $request, AnomalyDetection $anomaly)
    {
        $this->guard($request, $anomaly);
        $anomaly->load(['employee.unit', 'employee.supervisor', 'reviewer']);

        return view('anomalies.show', ['a' => $anomaly, 'others' => AnomalyDetection::where('employee_id', $anomaly->employee_id)->whereKeyNot($anomaly->id)->latest('occurred_at')->limit(8)->get()]);
    }

    public function review(Request $request, AnomalyDetection $anomaly)
    {
        $this->guard($request, $anomaly);
        abort_if($anomaly->employee_id === $request->user()->employee?->id, 403, 'Anomali atas diri sendiri harus diperiksa oleh orang lain.');
        $d = $request->validate(['status' => 'required|in:under_review,verified,false_positive', 'reviewer_notes' => 'required|string|min:5|max:2000', 'decision' => 'nullable|required_if:status,verified|string|max:255'], ['decision.required_if' => 'Tuliskan keputusan tindak lanjut.']);
        $before = $anomaly->only(['status', 'decision']);
        $anomaly->update($d + ['reviewer_id' => $request->user()->id, 'reviewed_at' => now()]);
        AuditLogger::log('anomaly.reviewed', $anomaly, $before, ['status' => $d['status'], 'decision' => $d['decision'] ?? null], $d['reviewer_notes']);

        return back()->with('success', 'Hasil pemeriksaan disimpan.');
    }

    public function detect(AnalyticsService $analytics)
    {
        $n = $analytics->detectAnomalies();

        return back()->with('success', $n ? "$n pola menyimpang baru ditandai untuk diperiksa." : 'Tidak ada pola menyimpang baru dalam 30 hari terakhir.');
    }

    private function guard(Request $request, AnomalyDetection $a): void
    {
        abort_unless(Employee::withTrashed()->visibleTo($request->user())->whereKey($a->employee_id)->exists(), 403);
    }
}
