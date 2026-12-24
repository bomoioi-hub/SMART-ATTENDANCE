<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\GeofencePolygon;
use App\Models\OrganizationalUnit;
use App\Services\AuditLogger;
use App\Services\Report\ReportCatalog;
use App\Services\Report\TableExporter;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private readonly ReportCatalog $catalog, private readonly TableExporter $exporter) {}

    public function index(Request $request)
    {
        return view('reports.index', ['groups' => $this->catalog->groupsFor($request->user())]);
    }

    public function show(Request $request, string $report)
    {
        [$def, $filters] = $this->prepare($request, $report);
        $data = $this->catalog->build($report, $filters, $request->user());

        return view('reports.show', [
            'report' => $report, 'def' => $def, 'filters' => $filters, 'columns' => $data['columns'], 'total' => count($data['rows']), 'rows' => array_slice($data['rows'], 0, 200),
            'units' => OrganizationalUnit::orderBy('name')->pluck('name', 'id'), 'positions' => EmployeePosition::orderBy('name')->pluck('name', 'id'), 'polygons' => GeofencePolygon::orderBy('name')->pluck('name', 'id'),
            'employee' => $filters['employee'] ? Employee::withTrashed()->find($filters['employee']) : null,
        ]);
    }

    public function export(Request $request, string $report, string $format)
    {
        [$def, $filters] = $this->prepare($request, $report);
        @set_time_limit(300);
        $data = $this->catalog->build($report, $filters, $request->user());
        AuditLogger::log('report.exported', null, [], ['report' => $report, 'format' => $format, 'from' => $filters['from']->toDateString(), 'until' => $filters['until']->toDateString(), 'rows' => count($data['rows'])]);

        return $this->respond($def['title'], $filters, $data, $format, $request);
    }

    /** Rekapitulasi pribadi: tersedia bagi setiap pegawai tanpa hak laporan. */
    public function personal(Request $request)
    {
        $e = $request->user()->employee ?? abort(404);
        $d = $request->validate(['month' => 'nullable|date_format:Y-m', 'format' => 'nullable|in:pdf,xlsx']);
        $from = Carbon::createFromFormat('Y-m-d', ($d['month'] ?? now()->format('Y-m')).'-01')->startOfDay();
        $filters = ['from' => $from, 'until' => $from->copy()->endOfMonth(), 'unit' => null, 'position' => null, 'polygon' => null, 'employee' => $e->id];
        $data = $this->catalog->build('employee', $filters, $request->user());
        AuditLogger::log('report.exported', $e, [], ['report' => 'personal', 'month' => $from->format('Y-m')]);

        return $this->respond('Rekapitulasi Kehadiran '.$e->fullName(), $filters, $data, $d['format'] ?? 'pdf', $request);
    }

    private function respond(string $title, array $filters, array $data, string $format, Request $request)
    {
        $name = str($title)->slug().'-'.$filters['from']->format('Ymd').'-'.$filters['until']->format('Ymd');
        $period = $filters['from']->translatedFormat('j F Y').' – '.$filters['until']->translatedFormat('j F Y');

        return match ($format) {
            'xlsx' => $this->exporter->xlsx($name, $data['columns'], $data['rows'], [institution()->name, $title, 'Periode '.$period]),
            'csv' => $this->exporter->csv($name, $data['columns'], $data['rows']),
            'pdf' => $this->exporter->pdf($name, $title, $period, $data, $request->user()),
            'print' => view('reports.print', $this->exporter->viewData($title, $period, $data, $request->user())),
        };
    }

    private function prepare(Request $request, string $report): array
    {
        $def = $this->catalog->definition($report) ?? abort(404);
        abort_if(isset($def['permission']) && ! $request->user()->can($def['permission']), 403);
        $f = $request->validate(['from' => 'nullable|date', 'until' => 'nullable|date|after_or_equal:from', 'unit' => 'nullable|integer', 'position' => 'nullable|integer', 'polygon' => 'nullable|integer', 'employee' => 'nullable|integer']);
        [$from, $until] = match ($def['span']) {
            'day' => [today(), today()], 'week' => [today()->startOfWeek(), today()->endOfWeek()], 'year' => [today()->startOfYear(), today()->endOfYear()], default => [today()->startOfMonth(), today()->endOfMonth()],
        };
        $from = isset($f['from']) ? Carbon::parse($f['from']) : $from;
        $until = isset($f['until']) ? Carbon::parse($f['until']) : (isset($f['from']) ? $from->copy()->max($until) : $until);
        abort_if($from->diffInDays($until) > 1100, 422, 'Rentang laporan maksimum tiga tahun.');

        return [$def, ['from' => $from->startOfDay(), 'until' => $until->endOfDay(), 'unit' => $f['unit'] ?? null, 'position' => $f['position'] ?? null, 'polygon' => $f['polygon'] ?? null, 'employee' => $f['employee'] ?? null]];
    }
}
