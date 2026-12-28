<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasActors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeePosition extends Model
{
    use Auditable, HasActors, SoftDeletes;

    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** Nama atau kode sama dengan, atau diawali, salah satu jabatan di pengaturan: "Supervisor", "Supervisor Gudang", "SPV-01". */
    public function isMultiSite(): bool
    {
        $key = fn (?string $s) => trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', str_replace('.', '', mb_strtolower((string) $s))));
        foreach (array_filter(array_map($key, explode(',', (string) setting('attendance.multi_site_positions')))) as $allowed) {
            if (str_starts_with($key($this->name).' ', $allowed.' ') || str_starts_with($key($this->code).' ', $allowed.' ')) {
                return true;
            }
        }

        return false;
    }
}
