<?php

namespace App\Http\Controllers;

use App\Models\AttendanceEvent;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Notifications\SystemNotice;
use App\Services\Ai\AiClient;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\AttendanceException;
use App\Services\Attendance\VerificationFlow;
use App\Services\Geo\GeofenceService;
use App\Services\Notify\Notifier;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function __construct(private readonly VerificationFlow $flow, private readonly AttendanceEngine $engine) {}

    public function live(Request $request, GeofenceService $geo, AiClient $ai)
    {
        $e = $this->employee($request);
        $type = $request->query('type', 'check_in');
        abort_unless(isset(AttendanceEvent::TYPES[$type]), 404);
        if (! $request->user()->hasConsent('biometric') || ! $request->user()->hasConsent('location')) {
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('privacy.index')->with('warning', 'Baca dan setujui pemrosesan data biometrik serta lokasi sebelum absensi dengan kamera.');
        }
        $blocked = null;
        try {
            $day = $this->engine->resolve($e, $type, now());
            $this->engine->assertNotDuplicate($e, $type, $day);
        } catch (AttendanceException $x) {
            $blocked = $x->getMessage();
            $day ??= $this->engine->schedules->forDate($e, now());
        }
        [$mode, $travel] = $this->engine->locationMode($e, $day->date, $type);
        $areas = $mode === 'travel' ? collect([$travel->polygon])->filter() : $geo->allowedPolygons($e, now());

        return view('attendance.live', [
            'e' => $e, 'type' => $type, 'label' => AttendanceEvent::TYPES[$type], 'day' => $day, 'blocked' => $blocked, 'mode' => $mode,
            'enrolled' => $e->activeTemplate()->exists(), 'ai' => $ai->status(),
            'areas' => $areas->map(fn ($p) => ['name' => $p->name, 'color' => $p->color, 'geometry' => $p->geometry()])->values(),
        ]);
    }

    public function face(Request $request, AiClient $ai)
    {
        if (! $request->user()->hasConsent('biometric') || ! $request->user()->hasConsent('location')) {
            $request->session()->put('url.intended', route('face'));

            return redirect()->route('privacy.index')->with('warning', 'Baca dan setujui pemrosesan data biometrik sebelum mendaftarkan wajah.');
        }
        $e = $this->employee($request);

        return view('attendance.face', ['e' => $e, 'template' => $e->activeTemplate, 'ai' => $ai->status()]);
    }

    public function start(Request $request)
    {
        $purpose = $request->validate(['purpose' => 'required|in:enrollment,'.implode(',', array_keys(AttendanceEvent::TYPES))])['purpose'];

        return response()->json($this->flow->start($request->user(), $this->employee($request), $purpose, $request), 201);
    }

    public function frames(Request $request, string $uuid)
    {
        $d = $request->validate([
            'nonce' => 'required|string|size:48', 'batch' => 'required|integer|min:1|max:1000', 'frames' => 'required|array|min:1|max:8',
            'frames.*.t' => 'required|numeric|min:0|max:600000', 'frames.*.data' => ['required', 'string', 'max:540000', 'regex:/^[A-Za-z0-9+\/]+=*$/'],
        ]);
        $frames = array_map(fn ($f) => ['t' => (float) $f['t'], 'data' => $f['data']], $d['frames']);

        return response()->json($this->flow->frames($request->user(), $uuid, $d['nonce'], $d['batch'], $frames, $request));
    }

    public function complete(Request $request, string $uuid)
    {
        $d = $request->validate(['nonce' => 'required|string|size:48', 'enrollment' => 'boolean'] + self::gpsRules());
        if ($request->boolean('enrollment')) {
            $this->flow->completeEnrollment($request->user(), $uuid, $d['nonce'], $request);

            return response()->json(['message' => 'Wajah berhasil didaftarkan.', 'redirect' => route('dashboard')]);
        }
        $event = $this->flow->completeAttendance($request->user(), $uuid, $d['nonce'], self::gps($d), $request);

        return response()->json([
            'status' => $event->status, 'message' => $event->status === 'accepted' ? $event->typeLabel().' berhasil dicatat.' : $event->reason,
            'receipt_no' => $event->receipt_no, 'time' => $event->occurred_at->format('H:i:s'), 'redirect' => route('attendance.receipt', $event),
        ]);
    }

    /** Jalur alternatif tanpa biometrik: tercatat sebagai menunggu verifikasi dan diputuskan admin. */
    public function manual(Request $request, GeofenceService $geo, Notifier $notifier)
    {
        abort_unless(setting('attendance.manual_request_enabled'), 403, 'Verifikasi manual tidak diaktifkan institusi.');
        $d = $request->validate(['type' => 'required|in:'.implode(',', array_keys(AttendanceEvent::TYPES)), 'reason' => 'required|string|min:10|max:250'] + self::gpsRules());
        $e = $this->employee($request);
        $gps = self::gps($d);
        $now = now();
        $day = $this->engine->resolve($e, $d['type'], $now);
        [$mode, $travel] = $this->engine->locationMode($e, $day->date, $d['type']);
        $g = $geo->evaluate($e, $gps['latitude'], $gps['longitude'], $gps['accuracy'], $now, $mode, $travel);
        $event = $this->engine->record($e, $d['type'], $now, [
            'status' => 'pending', 'method' => 'manual_request', 'reason' => $d['reason'], 'latitude' => $gps['latitude'], 'longitude' => $gps['longitude'], 'accuracy' => $gps['accuracy'],
            'geofence_polygon_id' => $g['polygon']?->id, 'geofence_result' => $g['result'], 'distance_m' => $g['distance'], 'ip_address' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 490),
        ], $day);
        $notifier->toPermission('attendance.validate', new SystemNotice('Verifikasi manual diminta', "{$e->name}: {$event->typeLabel()} pukul {$now->format('H.i')}.", route('monitor.pending'), 'attendance'));

        return redirect()->route('attendance.receipt', $event)->with('success', 'Permintaan dicatat dengan waktu server dan menunggu pemeriksaan admin.');
    }

    public function receipt(Request $request, AttendanceEvent $event)
    {
        abort_unless(Employee::visibleTo($request->user())->whereKey($event->employee_id)->exists(), 403);
        $event->load(['employee.unit', 'employee.position', 'record', 'polygon', 'verification', 'device', 'reviewer']);

        return view('attendance.receipt', ['event' => $event, 'areas' => $event->polygon ? [['name' => $event->polygon->name, 'color' => $event->polygon->color, 'geometry' => $event->polygon->geometry()]] : []]);
    }

    public function history(Request $request)
    {
        $month = Carbon::createFromFormat('Y-m-d', ($request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m')).'-01');
        $e = $this->employee($request);
        $rows = AttendanceRecord::with('events')->where('employee_id', $e->id)->whereYear('work_date', $month->year)->whereMonth('work_date', $month->month)->orderByDesc('work_date')->get();

        return view('attendance.history', ['rows' => $rows, 'month' => $month]);
    }

    public static function gpsRules(): array
    {
        return ['latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude', 'accuracy' => 'nullable|numeric|min:0|max:1000000', 'timestamp' => 'nullable|integer|min:0|max:9999999999999'];
    }

    public static function gps(array $d): array
    {
        return ['latitude' => isset($d['latitude']) ? (float) $d['latitude'] : null, 'longitude' => isset($d['longitude']) ? (float) $d['longitude'] : null, 'accuracy' => isset($d['accuracy']) ? (float) $d['accuracy'] : null, 'timestamp' => isset($d['timestamp']) ? (int) $d['timestamp'] : null];
    }

    private function employee(Request $request): Employee
    {
        return $request->user()->employee ?? abort(403, 'Akun ini belum terhubung dengan data pegawai.');
    }
}
