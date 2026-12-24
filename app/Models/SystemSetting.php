<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas
}
