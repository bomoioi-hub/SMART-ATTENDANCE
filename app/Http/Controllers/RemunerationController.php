<?php

namespace App\Http\Controllers;

use App\Models\RemunerationPeriod;
use App\Services\Metrics\RemunerationService;
use Illuminate\Http\Request;

class RemunerationController extends Controller
{
    public function __construct(private readonly RemunerationService $service) {}

    public function index()
    {
        return view('remuneration.index', ['rows' => RemunerationPeriod::withCount('results')->withSum('results', 'net')->with(['submitter', 'approver'])->orderByDesc('period')->paginate(12)]);
    }

    public function simulate(Request $request)
    {
        $p = $this->service->simulate($request->validate(['period' => 'required|date_format:Y-m|before_or_equal:'.now()->format('Y-m')])['period']);

        return redirect()->route('remuneration.show', $p)->with('success', 'Simulasi selesai. Periksa hasilnya sebelum diajukan.');
    }

    public function show(Request $request, RemunerationPeriod $period)
    {
        return view('remuneration.show', ['p' => $period->load(['submitter', 'approver']), 'rows' => $period->results()->with('employee.unit')->join('employees', 'employees.id', '=', 'remuneration_results.employee_id')->orderBy('employees.name')->select('remuneration_results.*')->paginate(25), 'sum' => $period->results()->selectRaw('SUM(total_allowance) a, SUM(total_deduction) d, SUM(net) n, COUNT(*) c')->toBase()->first()]);
    }

    public function submit(Request $request, RemunerationPeriod $period)
    {
        $this->service->submit($period, $request->user());

        return back()->with('success', 'Perhitungan diajukan untuk disetujui.');
    }

    public function decide(Request $request, RemunerationPeriod $period)
    {
        $d = $request->validate(['decision' => 'required|in:approve,return', 'notes' => 'nullable|required_if:decision,return|string|max:1000']);
        $this->service->decide($period, $request->user(), $d['decision'] === 'approve', $d['notes'] ?? null);

        return back()->with('success', $d['decision'] === 'approve' ? 'Remunerasi disetujui dan dikunci.' : 'Dikembalikan ke tahap simulasi.');
    }
}
