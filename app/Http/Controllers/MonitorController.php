<?php

namespace App\Http\Controllers;

use App\Enums\DayStatus;
use App\Models\AttendanceEvent;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\GeofencePolygon;
use App\Models\OrganizationalUnit;
use App\Notifications\SystemNotice;
use App\Services\Attendance\AttendanceEngine;
use App\Services\AuditLogger;
use App\Services\Notify\Notifier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MonitorController extends Controller
{
    public function __construct(private readonly AttendanceEngine $engine) {}

    public function index(Request $request)
    {
        $f = $request->validate(['date' => 'nullable|date', 'unit' => 'nullable|integer', 'status' => ['nullable', Rule::in([...array_column(DayStatus::cases(), 'value'), 'belum'])], 'q' => 'nullable|string|max:100']);
        $date = Carbon::parse($f['date'] ?? today());
        $on = fn ($q) => $q->whereDate('work_date', $date);
        $q = Employee::active()->visibleTo($request->user())->with(['unit', 'subunit', 'position', 'attendance' => $on, 'attendance.events'])->search($f['q'] ?? null)->when($f['unit'] ?? null, fn ($w, $u) => $w->where('unit_id', $u));
        if ($s = $f['status'] ?? null) {
            $s === 'belum' ? $q->whereDoesntHave('attendance', $on) : $q->whereHas('attendance', fn ($w) => $w->tap($on)->where('status', $s));
        }
        $rows = $q->orderBy('name')->paginate(25)->withQueryString();

        return view('monitor.index', ['rows' => $rows, 'date' => $date, 'units' => OrganizationalUnit::orderBy('name')->pluck('name', 'id'), 'days' => $rows->mapWithKeys(fn ($e) => [$e->id => $this->engine->schedules->forDate($e, $date)])]);
    }

    public function map(Request $request)
    {
        $date = Carbon::parse($request->validate(['date' => 'nullable|date'])['date'] ?? today());
        $events = AttendanceEvent::with('employee.unit')->whereDate('occurred_at', $date)->whereNotNull('latitude')->whereIn('employee_id', Employee::visibleTo($request->user())->select('employees.id'))->latest('occurred_at')->limit(1000)->get();

        return view('monitor.map', [
            'date' => $date,
            'points' => $events->map(fn ($e) => ['lat' => $e->latitude, 'lng' => $e->longitude, 'name' => $e->employee->name, 'unit' => $e->employee->unit?->name, 'type' => $e->typeLabel(), 'time' => $e->occurred_at->format('H.i'), 'status' => $e->status, 'accuracy' => $e->accuracy])->values(),
            'areas' => GeofencePolygon::where('is_active', true)->get()->map(fn ($p) => ['name' => $p->name, 'color' => $p->color, 'geometry' => $p->geometry()])->values(),
        ]);
    }

    public function show(Request $request, AttendanceRecord $record)
    {
        abort_unless(Employee::visibleTo($request->user())->whereKey($record->employee_id)->exists(), 403);

        return view('monitor.show', ['record' => $record->load(['employee.unit', 'events.polygon', 'events.verification.challenge.result', 'events.device', 'events.reviewer'])]);
    }

    public function pending()
    {
        return view('monitor.pending', ['rows' => AttendanceEvent::with(['employee.unit', 'employee.profile', 'polygon', 'verification', 'record'])->where('status', 'pending')->oldest('occurred_at')->paginate(15)]);
    }

    public function review(Request $request, AttendanceEvent $event, Notifier $notifier)
    {
        $d = $request->validate(['decision' => 'required|in:accept,reject', 'review_notes' => 'nullable|required_if:decision,reject|string|max:250'], ['review_notes.required_if' => 'Tuliskan alasan penolakan.']);
        abort_unless($event->status === 'pending', 409, 'Absensi ini sudah diperiksa.');
        abort_if($event->employee_id === $request->user()->employee?->id, 403, 'Absensi sendiri harus diperiksa oleh orang lain.');
        $event->update(['status' => $d['decision'] === 'accept' ? 'accepted' : 'rejected', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_notes' => $d['review_notes'] ?? null]);
        $this->engine->syncDay($event->employee, $event->record->work_date);
        AuditLogger::log('attendance.reviewed', $event, ['status' => 'pending'], ['status' => $event->status], $d['review_notes'] ?? null);
        if ($event->employee->user) {
            $notifier->send($event->employee->user, new SystemNotice($event->status === 'accepted' ? 'Absensi diverifikasi' : 'Absensi ditolak', "{$event->typeLabel()} {$event->occurred_at->translatedFormat('j F Y H.i')}".($event->review_notes ? ". Catatan: {$event->review_notes}" : '.'), route('attendance.receipt', $event), 'attendance'));
        }

        return back()->with('success', $event->status === 'accepted' ? 'Absensi diterima.' : 'Absensi ditolak.');
    }

    /** Entri manual oleh admin, misalnya ketika seluruh sistem kamera terganggu. Alasan wajib dan diaudit. */
    public function manual(Request $request)
    {
        $d = $request->validate(['employee_id' => ['required', Rule::exists('employees', 'id')->withoutTrashed()], 'type' => 'required|in:check_in,check_out', 'at' => 'required|date|before_or_equal:now|after:-31 days', 'reason' => 'required|string|min:5|max:250']);
        abort_if((int) $d['employee_id'] === $request->user()->employee?->id, 403, 'Absensi sendiri harus dientri oleh orang lain.');
        $event = $this->engine->record(Employee::findOrFail($d['employee_id']), $d['type'], Carbon::parse($d['at']), ['method' => 'admin', 'reason' => $d['reason'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'ip_address' => $request->ip()]);
        AuditLogger::log('attendance.manual_entry', $event, [], ['type' => $d['type'], 'at' => $d['at']], $d['reason']);

        return back()->with('success', 'Entri manual disimpan.');
    }

    public function close(Request $request)
    {
        $date = Carbon::parse($request->validate(['date' => 'required|date|before_or_equal:today'])['date']);
        @set_time_limit(300);
        $n = $this->engine->closeDay($date);
        AuditLogger::log('attendance.day_closed', null, [], ['date' => $date->toDateString(), 'records' => $n]);

        return back()->with('success', "Rekap {$date->translatedFormat('j F Y')} dihitung ulang untuk $n pegawai.");
    }
}
