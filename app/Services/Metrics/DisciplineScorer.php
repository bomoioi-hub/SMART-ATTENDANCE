<?php

namespace App\Services\Metrics;

use App\Models\ScoringPolicy;

class DisciplineScorer
{
    private ?ScoringPolicy $policy = null;

    private bool $loaded = false;

    public function __construct(private readonly FormulaEngine $formula) {}

    public function policy(): ?ScoringPolicy
    {
        if (! $this->loaded) {
            $this->policy = ScoringPolicy::where('is_active', true)->first();
            $this->loaded = true;
        }

        return $this->policy;
    }

    /** Skor 0-100 menurut kebijakan aktif; null bila belum ada kebijakan atau belum ada hari kerja. */
    public function score(array $metrics): ?float
    {
        if (! $this->policy() || ($metrics['hari_kerja'] ?? 0) < 1) {
            return null;
        }

        return round(max(0, min(100, $this->formula->evaluate($this->policy->formula, [...$metrics, ...array_map('floatval', $this->policy->weights ?? [])]))), 2);
    }

    public static function grade(?float $score): string
    {
        return match (true) {
            $score === null => '–',
            $score >= 90 => 'Sangat baik',
            $score >= 75 => 'Baik',
            $score >= 60 => 'Cukup',
            default => 'Perlu pembinaan',
        };
    }
}
