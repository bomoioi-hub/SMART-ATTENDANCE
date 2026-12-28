<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('geofence_polygons', function (Blueprint $t) {
            $t->boolean('is_multi_site')->default(false)->after('is_travel_area')->comment('didaftarkan Super Admin sebagai lokasi absen supervisor');
        });
    }

    public function down(): void
    {
        Schema::table('geofence_polygons', fn (Blueprint $t) => $t->dropColumn('is_multi_site'));
    }
};
