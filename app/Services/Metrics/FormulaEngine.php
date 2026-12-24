<?php

namespace App\Services\Metrics;

use InvalidArgumentException;
use Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Throwable;

/** Evaluasi rumus yang ditulis admin. Hanya aritmetika, perbandingan, dan fungsi di bawah; tidak menjalankan PHP. */
class FormulaEngine
{
    private ExpressionLanguage $lang;

    public function __construct()
    {
        $this->lang = new class extends ExpressionLanguage
        {
            protected function registerFunctions(): void
            {
                // Sengaja tidak memanggil parent agar constant() dan enum() tidak tersedia.
                foreach (['min', 'max', 'round', 'floor', 'ceil', 'abs'] as $fn) {
                    $this->addFunction(ExpressionFunction::fromPhp($fn));
                }
            }
        };
    }

    /** @param array<string,int|float> $variables */
    public function evaluate(string $formula, array $variables): float
    {
        try {
            $value = $this->lang->evaluate($formula, $variables);
        } catch (Throwable $e) {
            throw new InvalidArgumentException('Rumus tidak dapat dihitung: '.$e->getMessage());
        }
        if (is_bool($value)) {
            $value = (int) $value;
        }
        if (! is_numeric($value) || ! is_finite((float) $value)) {
            throw new InvalidArgumentException('Rumus harus menghasilkan angka.');
        }

        return (float) $value;
    }

    /** Memvalidasi rumus terhadap nilai contoh. Mengembalikan pesan galat atau null. */
    public function check(string $formula, array $parameters = []): ?string
    {
        try {
            $sample = [...array_map(fn () => 7, AttendanceMetrics::VARIABLES), ...array_map('floatval', $parameters)];
            $this->evaluate($formula, $sample);

            return null;
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }
    }
}
