<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Hanya data acuan. Data demo dipisahkan: php artisan attendance:demo */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReferenceSeeder::class);
    }
}
