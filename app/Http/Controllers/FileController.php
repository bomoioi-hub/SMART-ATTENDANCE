<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class FileController extends Controller
{
    public function brand(string $kind)
    {
        $i = institution();
        $path = match ($kind) {
            'app' => $i->app_logo_path, 'institution' => $i->logo_path ?: $i->app_logo_path, 'favicon' => $i->favicon_path ?: $i->app_logo_path,
        };
        if ($path && Storage::disk('local')->exists($path)) {
            return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'public, max-age=86400']);
        }

        return response()->file(public_path('icons/icon.svg'), ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function manifest()
    {
        $i = institution();

        return response()->json([
            'name' => $i->app_name, 'short_name' => mb_substr($i->app_name, 0, 12), 'description' => 'Absensi pegawai '.$i->name, 'lang' => 'id',
            'start_url' => '/dashboard', 'scope' => '/', 'display' => 'standalone', 'background_color' => '#f4f6f4', 'theme_color' => $i->primary_color,
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => '/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [['name' => 'Absen masuk', 'url' => '/attendance/live?type=check_in'], ['name' => 'Absen pulang', 'url' => '/attendance/live?type=check_out']],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES);
    }

    public function photo(Request $request, Employee $employee)
    {
        abort_unless(Employee::visibleTo($request->user())->whereKey($employee->id)->exists() || $request->user()->employee?->supervisor_id === $employee->id, 403);
        $path = $employee->profile?->photo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path));
    }
}
