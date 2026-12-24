<?php

namespace App\Providers;

use App\Services\Attendance\ScheduleResolver;
use App\Services\License\LicenseService;
use App\Services\Metrics\DisciplineScorer;
use App\Services\SettingStore;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach ([SettingStore::class, LicenseService::class, ScheduleResolver::class, DisciplineScorer::class] as $class) {
            $this->app->scoped($class);
        }
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        // Dibagikan lewat composer karena section anak dirender sebelum layout induknya.
        View::composer('*', fn ($view) => $view->with([
            'inst' => institution(),
            'v' => fn (string $f) => asset($f).'?v='.@filemtime(public_path($f)),
        ]));
        Carbon::setLocale('id');
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        // Super Admin memiliki seluruh hak, termasuk hak yang ditambahkan versi berikutnya.
        Gate::before(fn ($user, $ability) => $user->hasRole('super-admin') && in_array($ability, array_merge(...array_map('array_keys', array_values(config('attendance.permissions')))), true) ? true : null);
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
