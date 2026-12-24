<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasActors;
use Illuminate\Database\Eloquent\Model;

class Institution extends Model
{
    use Auditable, HasActors;

    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas
}
