<?php

namespace App\Services\Metrics;

use App\Models\Employee;
use App\Models\RemunerationPeriod;
use App\Models\RemunerationRule;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemunerationService
{
    public function __construct(private readonly AttendanceMetrics $metrics, private readonly FormulaEngine $formula) {}

    /** Menghitung ulang simulasi satu periode. Periode yang sudah diajukan atau disetujui tidak dapat disimulasikan ulang. */
    public function simulate(string $period): RemunerationPeriod
    {
        $from = Carbon::createFromFormat('Y-m-d', "$period-01")->startOfDay();
        $row = RemunerationPeriod::firstOrNew(['period' => $period]);
        if ($row->exists && $row->status !== 'simulated') {
            throw ValidationException::withMessages(['period' => 'Periode ini sudah diajukan atau disetujui dan tidak dapat dihitung ulang.']);
        }
        $rules = RemunerationRule::where('is_active', true)->orderBy('sequence')->orderBy('id')->get();
        if ($rules->isEmpty()) {
            throw ValidationException::withMessages(['period' => 'Belum ada aturan remunerasi yang aktif.']);
        }
        $all = $this->metrics->forPeriod($from, $from->copy()->endOfMonth());
        if ($all->isEmpty()) {
            throw ValidationException::withMessages(['period' => 'Belum ada data absensi pada periode ini.']);
        }

        return DB::transaction(function () use ($row, $rules, $all) {
            $row->fill(['status' => 'simulated', 'rules_snapshot' => $rules->map->only(['code', 'name', 'type', 'formula', 'parameters', 'employee_type_id'])->all()])->save();
            $row->results()->delete();
            foreach (Employee::whereIn('id', $all->keys())->get() as $e) {
                [$items, $plus, $minus] = [[], 0.0, 0.0];
                foreach ($rules as $rule) {
                    if ($rule->employee_type_id && $rule->employee_type_id !== $e->employee_type_id) {
                        continue;
                    }
                    $value = round(max(0, $this->formula->evaluate($rule->formula, [...$all[$e->id], ...array_map('floatval', $rule->parameters ?? [])])), 2);
                    $items[] = ['code' => $rule->code, 'name' => $rule->name, 'type' => $rule->type, 'amount' => $value];
                    $rule->type === 'allowance' ? $plus += $value : $minus += $value;
                }
                $row->results()->create(['employee_id' => $e->id, 'metrics' => $all[$e->id], 'items' => $items, 'total_allowance' => $plus, 'total_deduction' => $minus, 'net' => $plus - $minus]);
            }

            return $row->refresh();
        });
    }

    public function submit(RemunerationPeriod $p, User $user): void
    {
        $this->guard($p, 'simulated');
        $p->update(['status' => 'submitted', 'submitted_by' => $user->id]);
        AuditLogger::log('remuneration.submitted', $p, [], ['period' => $p->period, 'employees' => $p->results()->count()]);
    }

    public function decide(RemunerationPeriod $p, User $user, bool $approve, ?string $notes): void
    {
        $this->guard($p, 'submitted');
        if ($p->submitted_by === $user->id) {
            throw ValidationException::withMessages(['period' => 'Perhitungan harus disetujui oleh orang yang berbeda dari pengajunya.']);
        }
        $p->update($approve
            ? ['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now(), 'notes' => $notes]
            : ['status' => 'simulated', 'notes' => $notes]);
        AuditLogger::log($approve ? 'remuneration.approved' : 'remuneration.returned', $p, [], ['period' => $p->period, 'net' => (float) $p->results()->sum('net')], $notes);
    }

    private function guard(RemunerationPeriod $p, string $status): void
    {
        if ($p->status !== $status) {
            throw ValidationException::withMessages(['period' => 'Status periode sudah berubah. Muat ulang halaman.']);
        }
    }
}
