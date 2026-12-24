<?php

namespace App\Http\Controllers;

use App\Models\ApprovalDelegation;
use App\Models\ApprovalHistory;
use App\Models\ApprovalStep;
use App\Models\ApprovalTask;
use App\Models\ApprovalWorkflow;
use App\Services\Approval\ApprovalEngine;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class ApprovalController extends Controller
{
    public function index(Request $request, ApprovalEngine $engine)
    {
        return view('approvals.index', [
            'rows' => $engine->inbox($request->user())->with(['requestable.employee.unit'])->oldest()->paginate(15),
            'recent' => ApprovalHistory::with('requestable.employee')->where('user_id', $request->user()->id)->whereIn('action', ['approved', 'rejected'])->latest()->limit(8)->get(),
        ]);
    }

    public function decide(Request $request, ApprovalTask $task, ApprovalEngine $engine)
    {
        $d = $request->validate(['decision' => 'required|in:approve,reject', 'notes' => 'nullable|required_if:decision,reject|string|max:1000'], ['notes.required_if' => 'Tuliskan alasan penolakan.']);
        $engine->decide($task, $request->user(), $d['decision'] === 'approve', $d['notes'] ?? null);

        return redirect()->route('approvals.index')->with('success', $d['decision'] === 'approve' ? 'Pengajuan disetujui.' : 'Pengajuan ditolak.');
    }

    public function delegations(Request $request)
    {
        $all = $request->user()->can('workflows.manage');

        return view('approvals.delegations', [
            'all' => $all,
            'rows' => ApprovalDelegation::with('delegator', 'delegate')->when(! $all, fn ($q) => $q->where('delegator_id', $request->user()->employee?->id ?? 0))->latest('valid_from')->paginate(20),
        ]);
    }

    public function storeDelegation(Request $request)
    {
        $all = $request->user()->can('workflows.manage');
        $d = $request->validate([
            'delegator_id' => [$all ? 'required' : 'exclude', Rule::exists('employees', 'id')->withoutTrashed()], 'delegate_id' => ['required', Rule::exists('employees', 'id')->where('is_active', true)->withoutTrashed()],
            'valid_from' => 'required|date|after_or_equal:today', 'valid_until' => 'required|date|after_or_equal:valid_from|before:+1 year', 'reason' => 'nullable|string|max:255',
        ]);
        $d['delegator_id'] ??= $request->user()->employee?->id ?? abort(403);
        if ((int) $d['delegator_id'] === (int) $d['delegate_id']) {
            return back()->withInput()->withErrors(['delegate_id' => 'Delegasi harus kepada orang lain.']);
        }
        ApprovalDelegation::create($d);

        return back()->with('success', 'Delegasi disimpan.');
    }

    public function destroyDelegation(Request $request, ApprovalDelegation $delegation)
    {
        abort_unless($request->user()->can('workflows.manage') || $delegation->delegator_id === $request->user()->employee?->id, 403);
        $delegation->update(['is_active' => false]);

        return back()->with('success', 'Delegasi dihentikan.');
    }

    public function workflows()
    {
        return view('approvals.workflows', ['rows' => ApprovalWorkflow::with('steps.employee')->orderBy('id')->get(), 'types' => ApprovalStep::TYPES, 'roles' => Role::orderBy('id')->get()]);
    }

    public function updateWorkflow(Request $request, ApprovalWorkflow $workflow)
    {
        $d = $request->validate([
            'is_active' => 'boolean', 'steps' => 'required|array|min:1|max:6', 'steps.*.approver_type' => ['required', Rule::in(array_keys(ApprovalStep::TYPES))],
            'steps.*.role_name' => ['nullable', 'required_if:steps.*.approver_type,role', Rule::exists('roles', 'name')], 'steps.*.employee_id' => ['nullable', 'required_if:steps.*.approver_type,employee', Rule::exists('employees', 'id')->withoutTrashed()],
        ]);
        DB::transaction(function () use ($workflow, $d) {
            $before = $workflow->steps()->get(['sequence', 'approver_type', 'role_name', 'employee_id'])->toArray();
            $workflow->update(['is_active' => (bool) ($d['is_active'] ?? false)]);
            $workflow->steps()->delete();
            foreach (array_values($d['steps']) as $i => $s) {
                $workflow->steps()->create(['sequence' => $i + 1, 'approver_type' => $s['approver_type'], 'role_name' => $s['approver_type'] === 'role' ? $s['role_name'] : null, 'employee_id' => $s['approver_type'] === 'employee' ? $s['employee_id'] : null]);
            }
            AuditLogger::log('workflow.updated', $workflow, ['steps' => $before], ['steps' => array_values($d['steps'])]);
        });

        return back()->with('success', "Alur {$workflow->name} disimpan. Pengajuan yang sedang berjalan tetap memakai alur lama.");
    }
}
