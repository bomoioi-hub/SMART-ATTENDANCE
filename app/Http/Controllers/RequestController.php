<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\Approval\ApprovalEngine;
use App\Services\Approval\RequestTypes;
use App\Services\Attendance\ScheduleResolver;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RequestController extends Controller
{
    public function __construct(private readonly ApprovalEngine $engine) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $all = $u->can('requests.manage') && $request->query('scope') === 'all';
        $type = $request->query('type', 'leave');
        abort_unless(isset(RequestTypes::MODELS[$type]), 404);
        $q = RequestTypes::MODELS[$type]::with('employee.unit')->latest();
        $all ? $q->whereNot('status', 'draft') : $q->where('employee_id', $u->employee?->id ?? 0);
        if ($status = $request->query('status')) {
            $q->where('status', $status);
        }
        if ($all && $s = $request->query('q')) {
            $q->whereHas('employee', fn ($w) => $w->search($s));
        }

        return view('requests.index', ['rows' => $q->paginate(15)->withQueryString(), 'type' => $type, 'all' => $all]);
    }

    public function create(Request $request, string $type)
    {
        abort_unless(isset(RequestTypes::MODELS[$type]) && $request->user()->employee, 404);

        return view('requests.create', ['type' => $type, 'fields' => RequestTypes::fields($type), 'e' => $request->user()->employee->load('supervisor')]);
    }

    public function store(Request $request, string $type)
    {
        $e = $request->user()->employee;
        abort_unless(isset(RequestTypes::MODELS[$type]) && $e, 404);
        $fields = RequestTypes::fields($type);
        $d = $request->validate(array_map(fn ($f) => $f[2], $fields), [], array_map(fn ($f) => mb_strtolower($f[0]), $fields));
        $d['end_date'] ??= $d['start_date'];
        unset($d['document']);
        if ($type === 'correction') {
            $date = Carbon::parse($d['start_date']);
            $day = app(ScheduleResolver::class)->forDate($e, $date);
            $in = ! empty($d['in_time']) ? $date->copy()->setTimeFromTimeString($d['in_time']) : null;
            $out = ! empty($d['out_time']) ? $date->copy()->setTimeFromTimeString($d['out_time']) : null;
            if ($out && (($in && $out->lte($in)) || ($day->isWork() && ! $day->end->isSameDay($day->start) && $out->lt($day->start)))) {
                $out->addDay(); // shift yang berakhir keesokan harinya
            }
            if (($in && $in->isFuture()) || ($out && $out->isFuture())) {
                return back()->withInput()->withErrors(['out_time' => 'Jam koreksi tidak boleh di masa depan.']);
            }
            unset($d['in_time'], $d['out_time']);
            $d += ['requested_in' => $in, 'requested_out' => $out];
        }
        if ($file = $request->file('document')) {
            $d['document_path'] = $file->store('documents/'.now()->format('Y/m'), 'local');
            $d['document_name'] = Str::limit(preg_replace('/[^\pL\pN._ -]/u', '', $file->getClientOriginalName()), 120, '');
        }
        $row = RequestTypes::MODELS[$type]::create($d + ['employee_id' => $e->id, 'request_no' => RequestTypes::PREFIX[$type].'-'.now()->format('ymd').'-'.strtoupper(Str::random(6))]);
        if ($request->input('action') !== 'draft') {
            try {
                $this->engine->submit($row);
            } catch (ValidationException $x) {
                // Pengajuan disimpan sebagai draft tidak berguna bagi pegawai bila aturannya gagal; batalkan dan kembalikan isian.
                if ($row->document_path) {
                    Storage::disk('local')->delete($row->document_path);
                }
                $row->forceDelete();
                throw $x;
            }
        }

        return redirect()->route('requests.show', [$type, $row->id])->with('success', $row->status === 'draft' ? 'Draft disimpan.' : 'Pengajuan dikirim kepada penyetuju.');
    }

    public function show(Request $request, string $type, int $id)
    {
        $row = $this->find($request, $type, $id);
        $row->load(['employee.unit', 'employee.supervisor', 'tasks.approver', 'tasks.decider', 'approvals.user', 'approvals.onBehalfOf']);
        $task = $row->tasks->firstWhere('status', 'pending');

        return view('requests.show', ['row' => $row, 'type' => $type, 'task' => $task, 'mayDecide' => $task && $this->engine->authority($task, $request->user())[0]]);
    }

    public function submit(Request $request, string $type, int $id)
    {
        $row = $this->find($request, $type, $id);
        abort_unless($row->employee_id === $request->user()->employee?->id, 403);
        $this->engine->submit($row);

        return back()->with('success', 'Pengajuan dikirim kepada penyetuju.');
    }

    public function cancel(Request $request, string $type, int $id)
    {
        $notes = $request->validate(['notes' => 'nullable|string|max:500'])['notes'] ?? null;
        $this->engine->cancel($this->find($request, $type, $id), $request->user(), $notes);

        return back()->with('success', 'Pengajuan dibatalkan.');
    }

    public function document(Request $request, string $type, int $id)
    {
        $row = $this->find($request, $type, $id);
        abort_unless($row->document_path && Storage::disk('local')->exists($row->document_path), 404);

        return Storage::disk('local')->download($row->document_path, $row->document_name);
    }

    /** Pemilik, pengelola, orang yang dapat melihat pegawai itu, atau penyetuju pada salah satu langkah. */
    private function find(Request $request, string $type, int $id)
    {
        abort_unless(isset(RequestTypes::MODELS[$type]), 404);
        $row = RequestTypes::MODELS[$type]::findOrFail($id);
        $u = $request->user();
        $own = $u->employee?->id;
        $allowed = $row->employee_id === $own || $u->can('requests.manage')
            || ($row->status !== 'draft' && $u->can('team.view') && Employee::visibleTo($u)->whereKey($row->employee_id)->exists())
            || $row->tasks()->where(fn ($q) => $q->where('approver_employee_id', $own ?? 0)->orWhere('decided_by', $u->id))->exists()
            || $row->tasks()->where('status', 'pending')->get()->contains(fn ($t) => $this->engine->authority($t, $u)[0]);
        abort_unless($allowed, 403);

        return $row;
    }
}
