<?php

namespace Modules\Anmeldungen;

use App\Models\User;
use App\Services\AnnualReportRegistry;
use App\Services\CalendarRegistry;
use App\Services\DashboardRegistry;
use App\Services\MailTemplateRegistry;
use App\Services\ModuleRegistry;
use App\Services\OccasionRegistry;
use App\Services\ParentRegistry;
use App\Support\ModuleNav;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Modules\Anmeldungen\src\Console\Commands\PurgeHealthData;
use Modules\Anmeldungen\src\Http\Middleware\EnsureParticipantAccess;
use Modules\Anmeldungen\src\Livewire\FormEditor;
use Modules\Anmeldungen\src\Livewire\FormList;
use Modules\Anmeldungen\src\Livewire\FormView;
use Modules\Anmeldungen\src\Livewire\ParentEvent;
use Modules\Anmeldungen\src\Livewire\ParentForm;
use Modules\Anmeldungen\src\Livewire\ParentForms;
use Modules\Anmeldungen\src\Livewire\ParentOpenForms;
use Modules\Anmeldungen\src\Livewire\RegistrationForm;
use Modules\Anmeldungen\src\Models\Form;
use Modules\Anmeldungen\src\Models\FormFile;
use Modules\Anmeldungen\src\Models\Registration;
use Modules\Anmeldungen\src\Notifications\GuardianFormNotification;
use Modules\Anmeldungen\src\Policies\FormFilePolicy;
use Modules\Anmeldungen\src\Policies\FormPolicy;
use Modules\Anmeldungen\src\Services\RegistrationService;

/**
 * Anmeldungen & Einverständnisse: forms for Fahrten, Zeltlager and Veranstaltungen with own fields, the
 * declarations to accept and a signature on screen – by the Kamerad, or by the Erziehungsberechtigten in
 * the Eltern-Bereich (ParentRegistry). Health answers are encrypted and wiped after the event. Betreuer of a
 * form see the Namensliste with the released fields and its files, and get the Teilnehmerliste as PDF.
 */
class AnmeldungenServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RegistrationService::class);
    }

    public function boot(): void
    {
        $base = __DIR__;

        GuardianFormNotification::registerTemplates(app(MailTemplateRegistry::class));

        $this->loadViewsFrom($base.'/resources/views', 'anmeldungen');
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group($base.'/routes/web.php');
        }
        $this->loadMigrationsFrom($base.'/database/migrations');

        $this->commands([PurgeHealthData::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $output = is_writable('/proc/1/fd/2') ? '/proc/1/fd/2' : storage_path('logs/schedule.log');

            $schedule->command(PurgeHealthData::class)->dailyAt('03:40')->timezone('Europe/Berlin')->withoutOverlapping()->appendOutputTo($output);
        });

        Gate::define('anmeldungen-manage', fn (User $user) => RegistrationService::canManage($user));
        Gate::policy(Form::class, FormPolicy::class);
        Gate::policy(FormFile::class, FormFilePolicy::class);

        foreach (['form-list' => FormList::class, 'form-view' => FormView::class, 'form-editor' => FormEditor::class,
            'registration-form' => RegistrationForm::class, 'parent-form' => ParentForm::class, 'parent-forms' => ParentForms::class, 'parent-event' => ParentEvent::class] as $name => $class) {
            Livewire::component('anmeldungen.'.$name, $class);
        }

        // Livewire updates of the list and form pages re-check the access of the route
        Livewire::addPersistentMiddleware([EnsureParticipantAccess::class]);

        // Kalender: the Anmeldungen with a date and the Kamerad's state; a tap opens the Anmeldung
        app(CalendarRegistry::class)->register('anmeldungen.forms', 'anmeldungen',
            fn (User $user, Carbon $from, Carbon $until) => app(RegistrationService::class)->calendarEntries($user, $from, $until));

        // Anlässe for other modules (Aufgaben: "fürs Zeltlager"): Anmeldungen with a date not over yet –
        // for organisers all (drafts too, tasks are often planned first), for everyone else the ones open to them
        $occasion = fn (Form $f) => ['id' => $f->id, 'title' => $f->title, 'starts_on' => $f->starts_on, 'url' => route('anmeldungen.show', $f)];
        app(OccasionRegistry::class)->provide('anmeldungen', 'Anmeldung',
            fn (User $user) => (RegistrationService::canManage($user)
                ? Form::whereNotNull('starts_on')->whereRaw('coalesce(ends_on, starts_on) >= ?', [now('Europe/Berlin')->toDateString()])->orderBy('starts_on')->limit(100)->get()
                : app(RegistrationService::class)->formsFor($user)->whereNotNull('starts_on'))->map($occasion),
            fn (int $id) => ($f = Form::find($id)) ? $occasion($f) : null);

        app(ModuleRegistry::class)->register(
            'anmeldungen',
            'Anmeldungen',
            'Anmeldungen und Einverständniserklärungen für Fahrten, Zeltlager und Veranstaltungen – eigene Felder, Unterschrift am Bildschirm, auch durch die Eltern',
            roles: [RegistrationService::ROLE],
            provider: self::class,
            route: 'anmeldungen.index',
        );

        // Eltern-Bereich, first: the Veranstaltung the child is registered for, from card_days before the start until the end
        app(ParentRegistry::class)->section('anmeldungen', 'Veranstaltung', 'anmeldungen.parent-event', order: 5,
            visible: fn (User $child) => app(RegistrationService::class)->currentFor($child, asHelper: false)->isNotEmpty());

        // Eltern-Bereich: Anmeldungen still to be made in "Zu erledigen", the others with their state until they are
        // over; each opens its own page, filled in and signed by the parent
        Livewire::component('anmeldungen.parent-open-forms', ParentOpenForms::class);
        app(ParentRegistry::class)->todo('anmeldungen', 'anmeldungen.parent-open-forms',
            fn (User $child) => app(RegistrationService::class)->awaitingFor($child)->count(), 'Anmeldung offen', 'Anmeldungen offen', order: 20);
        app(ParentRegistry::class)->section('anmeldungen', 'Anmeldungen', 'anmeldungen.parent-forms', order: 20, aside: true,
            visible: fn (User $child) => app(RegistrationService::class)->settledFor($child)->isNotEmpty());

        // Start page, on top: the Veranstaltung the Kamerad is registered for or looks after as Betreuer,
        // from card_days before the start until the end; a tap opens all details (Betreuer: with the list)
        app(DashboardRegistry::class)->register('anmeldungen', 'current', function (User $user) {
            $forms = app(RegistrationService::class)->currentFor($user);
            if ($forms->isEmpty()) {
                return null;
            }
            $helping = $forms->filter(fn (Form $f) => $f->hasHelper($user))->pluck('id')->all();

            return view('anmeldungen::cards.current', ['forms' => $forms, 'helping' => $helping])->render();
        }, DashboardRegistry::TOP);

        // Start page: open Anmeldungen the Kamerad hasn't answered yet (registered, withdrawn or "Kommt nicht"); organisers the numbers of the open ones
        app(DashboardRegistry::class)->register('anmeldungen', 'open', function (User $user) {
            $service = app(RegistrationService::class);
            $done = Registration::where('user_id', $user->id)->pluck('form_id')->all();
            $lines = $service->openFor($user)->filter(fn (Form $f) => $f->acceptsRegistrations() && ! in_array($f->id, $done, true) && $service->maySelfRegister($f, $user))
                ->map(fn (Form $f) => 'Anmeldung offen: '.$f->title.($f->deadline ? ' – bis '.$f->deadline->copy()->setTimezone('Europe/Berlin')->format('d.m.') : ''))->all();
            if (RegistrationService::canManage($user)) {
                foreach (Form::where('status', 'open')->withCount(['registrations as n' => fn ($q) => $q->where('status', 'registered')])->get() as $f) {
                    $lines[] = $f->title.': '.$f->n.' angemeldet';
                }
            }

            return $lines === [] ? null : view('anmeldungen::cards.open', ['lines' => array_values($lines)])->render();
        });

        // Jahresbericht: Fahrten and Veranstaltungen with Anmeldung and how many took part
        app(AnnualReportRegistry::class)->register('anmeldungen', 'Fahrten und Veranstaltungen mit Anmeldung', function (int $year) {
            $forms = Form::where('status', '!=', 'draft')->whereYear('starts_on', $year)->withCount(['registrations as n' => fn ($q) => $q->where('status', 'registered')])->orderBy('starts_on')->get();
            if ($forms->isEmpty()) {
                return null;
            }

            return '<ul>'.$forms->map(fn (Form $f) => '<li>'.e($f->title).' ('.e((string) $f->dateLabel()).'): '.$f->n.' Teilnehmer</li>')->implode('').'</ul>';
        }, order: 75);

        // The Modulleiste
        app(ModuleRegistry::class)->navigation('anmeldungen', fn (User $u) => [
            'tabs' => [
                ModuleNav::tab('Anmeldungen', 'anmeldungen.index', ['anmeldungen.show', 'anmeldungen.create', 'anmeldungen.edit']),
            ],
        ]);
    }
}
