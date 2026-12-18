<?php

namespace Modules\Warnungen;

use App\Models\User;
use App\Services\DashboardRegistry;
use App\Services\ModuleRegistry;
use App\Services\MonitorRegistry;
use App\Support\ModuleNav;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Warnungen\src\Console\Commands\ScanWarnings;
use Modules\Warnungen\src\Filament\Pages\SettingsPage;
use Modules\Warnungen\src\Models\Warning;
use Modules\Warnungen\src\Services\WarningService;

/**
 * Warnungen: official warnings for the Wehr's area – NINA (BBK) for the Landkreis, the DWD from
 * Unwetter (Stufe 3) on, and the BfS ODL value of one Messstelle over a threshold the Wehr sets.
 * Shown on the start page under the Mitteilungen and as a Wachen-Monitor field; bell and push for
 * every Kamerad by default, each can switch it off on /warnungen.
 */
class WarnungenServiceProvider extends ServiceProvider
{
    /** How many minutes between two scans */
    public const SCAN_MINUTES = 5;

    public function register(): void
    {
        $this->app->singleton(WarningService::class);
    }

    public function boot(): void
    {
        $base = __DIR__;

        $this->loadViewsFrom($base.'/resources/views', 'warnungen');
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group($base.'/routes/web.php');
        }
        $this->loadMigrationsFrom($base.'/database/migrations');

        $this->commands([ScanWarnings::class]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $output = is_writable('/proc/1/fd/2') ? '/proc/1/fd/2' : storage_path('logs/schedule.log');

            $schedule->command(ScanWarnings::class)->everyFiveMinutes()->withoutOverlapping(10)->appendOutputTo($output);
            $schedule->command('model:prune', ['--model' => [Warning::class]])->dailyAt('03:40')->timezone('Europe/Berlin')->appendOutputTo($output);
        });

        app(ModuleRegistry::class)->register(
            'warnungen',
            'Warnungen',
            'Amtliche Warnungen für euer Gebiet: NINA, Unwetter vom DWD ab Stufe 3 und Radioaktivitäts-Messwerte – auf der Startseite, am Monitor und als Push',
            provider: self::class,
            route: 'warnungen.index',
        );

        // Start page: right under the Mitteilungen, only while a warning is in force
        app(DashboardRegistry::class)->register('warnungen', 'current', function (User $user) {
            $warnings = WarningService::current();

            return $warnings->isEmpty() ? null : view('warnungen::cards.current', ['warnings' => $warnings])->render();
        }, DashboardRegistry::TOP);

        // Wachen-Monitor: a field the admin can choose
        app(MonitorRegistry::class)->register('warnungen.aktuell', 'warnungen', 'Warnungen',
            fn (array $options) => view('warnungen::monitor.current', ['warnings' => WarningService::current(), 'size' => $options['size']]),
            'Aktuelle amtliche Warnungen (NINA, DWD-Unwetter, Radioaktivität) – ohne Warnung ein kurzer Hinweis „Keine Warnungen“.', 35);

        app(ModuleRegistry::class)->navigation('warnungen', fn (User $u) => [
            'tabs' => [ModuleNav::tab('Aktuelle Warnungen', 'warnungen.index')],
            'manage' => WarningService::canManage($u) ? SettingsPage::getUrl(panel: 'admin') : null,
        ]);
    }
}
