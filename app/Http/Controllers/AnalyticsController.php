<?php

namespace App\Http\Controllers;

use App\Models\AiModel;
use App\Models\AiPrediction;
use App\Models\Employee;
use App\Services\Ai\AiClient;
use App\Services\Ai\AnalyticsService;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class AnalyticsController extends Controller
{
    public function index(Request $request, AnalyticsService $service, AiClient $ai)
    {
        $date = AnalyticsService::parseDate($request->validate(['date' => 'nullable|date'])['date'] ?? null);
        $model = $service->activeModel();
        $visible = Employee::visibleTo($request->user())->select('employees.id');

        return view('analytics.index', [
            'ai' => $ai->status(), 'ready' => $service->readiness(), 'model' => $model, 'models' => AiModel::latest('id')->limit(8)->get(), 'monitoring' => $model ? $service->monitoring($model) : null, 'date' => $date,
            'predictions' => $model ? AiPrediction::with('employee.unit')->where('ai_model_id', $model->id)->whereDate('target_date', $date)->whereIn('employee_id', $visible)->orderByDesc('probability')->paginate(15)->withQueryString() : null,
            'clusters' => $request->user()->can('employees.view_all') ? session('clusters') : null,
        ]);
    }

    public function train(AnalyticsService $service)
    {
        @set_time_limit(300);
        $m = $service->train();
        AuditLogger::log('ai.model_trained', $m, [], ['version' => $m->version, 'metrics' => $m->metrics, 'beats_baseline' => $m->beats_baseline]);

        return back()->with($m->beats_baseline ? 'success' : 'warning', $m->beats_baseline
            ? "Model {$m->algorithm} lebih baik daripada baseline dan kini aktif." : "Model {$m->algorithm} belum mengalahkan baseline, jadi tidak diaktifkan. Metriknya tetap disimpan.");
    }

    public function predict(Request $request, AnalyticsService $service)
    {
        $date = AnalyticsService::parseDate($request->validate(['date' => 'required|date|after_or_equal:today|before:+15 days'])['date']);
        $n = $service->predict($date);

        return redirect()->route('analytics.index', ['date' => $date->toDateString()])->with('success', "Prediksi dibuat untuk $n pegawai.");
    }

    public function clusters(Request $request, AnalyticsService $service)
    {
        abort_unless($request->user()->can('employees.view_all'), 403);

        return back()->with('clusters', $service->clusters())->withFragment('kelompok');
    }
}
