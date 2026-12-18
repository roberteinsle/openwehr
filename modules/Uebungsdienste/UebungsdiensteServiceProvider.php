<?php

namespace Modules\Uebungsdienste;

use App\Models\User;
use App\Services\AnnualReportRegistry;
use App\Services\DashboardRegistry;
use App\Services\ModuleRegistry;
use App\Services\MonitorRegistry;
use App\Services\RsvpRegistry;
use App\Services\ScheduleImportRegistry;
use App\Services\SearchRegistry;
use App\Support\ModuleNav;
use App\Support\Terms;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Modules\Uebungsdienste\src\Console\Commands\SendAnnouncements;
use Modules\Uebungsdienste\src\Console\Commands\SyncCalendar;
use Modules\Uebungsdienste\src\Livewire\Planner;
use Modules\Uebungsdienste\src\Livewire\Planners;
use Modules\Uebungsdienste\src\Livewire\ServiceForm;
use Modules\Uebungsdienste\src\Models\Service;
use Modules\Uebungsdienste\src\Services\Announcements;
use Modules\Uebungsdienste\src\Services\ServicePlan;
use Modules\Uebungsdienste\src\Support\ImportTarget;
use Modules\Uebungsdienste\src\Support\MonitorPanel;
use Modules\Uebungsdienste\src\Support\SearchSource as UebungsdiensteSearchSource;

/**
 * Übungsdienstplaner: who runs which Übungsdienst with which topic. Meant for the Vorstand and the
 * Übungsdienstplaner of the Abteilungen, so members don't just come to the "exciting" Dienste.
 */
class UebungsdiensteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ServicePlan::class);
        $this->app->singleton(Announcements::class);
    }

    public function boot(): void
    {
        app(SearchRegistry::class)->register('uebungsdienste.dienste', 'uebungsdienste', 'Übungsdienste', fn (string $term, User $user) => UebungsdiensteSearchSource::search($term, $user), 15);

        $base = __DIR__;

        $this->loadViewsFrom($base.'/resources/views', 'uebungsdienste');
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group($base.'/routes/web.php');
        }
        $this->loadMigrationsFrom($base.'/database/migrations');

        $this->commands([SyncCalendar::class, SendAnnouncements::class]);

        // Dienste not in the Kalender yet (e.g. the Kalender was switched on later), planned announcements
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $output = is_writable('/proc/1/fd/2') ? '/proc/1/fd/2' : storage_path('logs/schedule.log');

            $schedule->command(SyncCalendar::class)->hourly()->withoutOverlapping()->appendOutputTo($output);
            // Collected announcements planned for a time ("morgen 18 Uhr")
            $schedule->command(SendAnnouncements::class)->everyMinute()->withoutOverlapping()->appendOutputTo($output);
        });

        // Dienstplan import in the Kalender: rows like "Übungsdienst" become Dienste here, not yet announced
        app(ScheduleImportRegistry::class)->register('uebungsdienste', 'uebungsdienste', 'Übungsdienstplaner',
            fn (User $user) => ImportTarget::available($user),
            fn (Carbon $day, ?string $time) => ImportTarget::exists($day, $time),
            fn (User $by, array $row) => ImportTarget::create($by, $row),
            fn (User $by, int $id) => ImportTarget::remove($by, $id),
            fn (User $user) => $user->canUseModule('uebungsdienste') ? route('uebungsdienste.index') : null);

        app(MonitorRegistry::class)->register('uebungsdienste.abteilungen', 'uebungsdienste', 'Nächste Dienste je '.Terms::word('abteilung'),
            fn (array $options) => MonitorPanel::render($options),
            'Die kommenden Übungsdienste mit Thema, nebeneinander je '.Terms::word('abteilung').'.', 10, covers: ['uebungsdienste']);

        Livewire::component('uebungsdienste.planner', Planner::class);
        Livewire::component('uebungsdienste.service-form', ServiceForm::class);

        Livewire::component('uebungsdienste.planners', Planners::class);

        // Create, change, delete Dienste: admins and Übungsdienstplaner (within their Abteilungen, see ServicePlan)
        Gate::define('plan-uebungsdienste', fn (User $user) => ServicePlan::canPlan($user));

        app(ModuleRegistry::class)->register(
            'uebungsdienste',
            'Übungsdienstplaner',
            'Wer welchen Übungsdienst mit welchem Thema übernimmt – für Vorstand und Übungsdienstplaner der '.Terms::word('abteilungen').', mit Tausch und Fahrzeugbuchung',
            roles: [ServicePlan::ROLE],
            provider: self::class,
            route: 'uebungsdienste.index',
            // Vorstand incl. its sub-functions, and admins; anyone else only after a confirmation
            // Betreuer read the Dienste of their Abteilung, e.g. the Jugendfeuerwehr (planning only with ServicePlan::BETREUER_SETTING)
            audience: fn (User $user) => $user->isVorstand() || $user->hasModuleRole('uebungsdienste', ServicePlan::ROLE) || ServicePlan::isBetreuer($user),
            audienceLabel: 'Vorstand und Betreuer',
        );

        // Start page: the next Übungsdienst. The Vorstand (module access) sees topic and who is responsible,
        // every other Kamerad of the target group date, time and place – like the Kalender, never the topic
        app(DashboardRegistry::class)->register('uebungsdienste', 'next', function (User $user) {
            $planner = $user->canUseModule('uebungsdienste');
            $next = $planner ? app(ServicePlan::class)->next($user) : app(ServicePlan::class)->nextFor($user);

            // In several Abteilungen (or seeing the whole plan): for whom the Dienst is
            return $next ? view('uebungsdienste::cards.next', ['service' => $next, 'planner' => $planner,
                'withAudience' => $planner || $user->groups()->count() > 1,
                // The own Rückmeldung to the Dienst's Kalender Termin (from the Kalender, through the core registry)
                'rsvp' => app(RsvpRegistry::class)->status($next->event_id, $user)])->render() : null;
        }, everyone: true);

        // Jahresbericht: how many Übungsdienste were planned (the topics stay in the plan)
        app(AnnualReportRegistry::class)->register('uebungsdienste', 'Übungsdienste', function (int $year) {
            $count = Service::whereYear('date', $year)->count();

            return $count === 0 ? null : '<div class="ar-grid"><div class="ar-tile"><span>Übungsdienste geplant</span><strong>'.$count.'</strong></div>'
                .'<div class="ar-tile"><span>davon stattgefunden</span><strong>'.Service::whereYear('date', $year)->whereDate('date', '<', ServicePlan::today())->count().'</strong></div></div>';
        }, 35);

        // The Modulleiste: tabs and Verwaltung, each only for who may use it
        app(ModuleRegistry::class)->navigation('uebungsdienste', fn (User $u) => [
            'tabs' => [
                ModuleNav::tab('Übungsdienste', 'uebungsdienste.index', ['uebungsdienste.edit', 'uebungsdienste.create']),
                $u->can('plan-uebungsdienste') ? ModuleNav::tab('Orte & Kleidung', 'uebungsdienste.places') : null,
                $u->is_admin ? ModuleNav::tab('Planer & '.Terms::word('abteilungen'), 'uebungsdienste.planners') : null,
            ],
        ]);
    }
}
