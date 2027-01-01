<?php

namespace App\Providers;

use App\Http\Middleware\EnsureModuleAccess;
use App\Http\Middleware\EnsureParent;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Contact;
use App\Models\Guardian;
use App\Models\User;
use App\Notifications\InvitationNotification;
use App\Services\ActivityRecorder;
use App\Services\AlarmRegistry;
use App\Services\AnnualReportRegistry;
use App\Services\BadgeRegistry;
use App\Services\CalendarRegistry;
use App\Services\CredentialRegistry;
use App\Services\DashboardRegistry;
use App\Services\DriverRegistry;
use App\Services\HoursRegistry;
use App\Services\InventoryRegistry;
use App\Services\MailTemplateRegistry;
use App\Services\ModuleRegistry;
use App\Services\MonitorRegistry;
use App\Services\OccasionRegistry;
use App\Services\OrganizationSettings;
use App\Services\ParentAccess;
use App\Services\ParentRegistry;
use App\Services\PersonnelFileRegistry;
use App\Services\PushService;
use App\Services\RsvpRegistry;
use App\Services\ScanRegistry;
use App\Services\ScheduleImportRegistry;
use App\Services\SearchRegistry;
use App\Services\SystemStatus;
use App\Services\VehicleBlockRegistry;
use App\Services\VehicleBookingRegistry;
use App\Support\Demo;
use App\Support\FlashMessages;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Passkeys;
use Livewire\Livewire;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class);
        $this->app->singleton(OrganizationSettings::class);
        $this->app->singleton(ScanRegistry::class);
        $this->app->singleton(InventoryRegistry::class);
        $this->app->singleton(DashboardRegistry::class);
        $this->app->singleton(AnnualReportRegistry::class);
        $this->app->singleton(ActivityRecorder::class);
        $this->app->singleton(PersonnelFileRegistry::class);
        $this->app->singleton(VehicleBlockRegistry::class);
        $this->app->singleton(VehicleBookingRegistry::class);
        $this->app->singleton(PushService::class);
        $this->app->singleton(CredentialRegistry::class);
        $this->app->singleton(HoursRegistry::class);
        $this->app->singleton(DriverRegistry::class);
        $this->app->singleton(BadgeRegistry::class);
        $this->app->singleton(ParentRegistry::class);
        $this->app->singleton(MonitorRegistry::class);
        $this->app->singleton(SearchRegistry::class);
        $this->app->singleton(AlarmRegistry::class);
        $this->app->singleton(RsvpRegistry::class);
        $this->app->singleton(CalendarRegistry::class);
        $this->app->singleton(OccasionRegistry::class);
        $this->app->singleton(ScheduleImportRegistry::class);
        $this->app->singleton(MailTemplateRegistry::class);

        // Passkeys: no package routes (English, JSON); App\Services\PasskeyService works through Livewire
        Passkeys::ignoreRoutes();
    }

    public function boot(): void
    {
        // @term('abteilung'): a core word as this Wehr calls it (App\Support\Terms, admin page Begriffe)
        Blade::directive('term', fn (string $expression) => "<?php echo e(\\App\\Support\\Terms::word({$expression})); ?>");

        // Confirmations in the admin panel: the button says what happens instead of "Bestätigen", and deleting
        // says that it is final. An action with its own modalSubmitActionLabel/modalDescription keeps it.
        Action::configureUsing(fn (Action $action) => $action->modalSubmitActionLabel(
            fn (Action $action) => $action->isConfirmationRequired() ? $action->getLabel() : null
        ));
        DeleteAction::configureUsing(fn (DeleteAction $action) => $action->modalDescription('Das lässt sich nicht rückgängig machen.'));
        DeleteBulkAction::configureUsing(fn (DeleteBulkAction $action) => $action->modalDescription('Das lässt sich nicht rückgängig machen.'));

        // Public demo instance: no mail, no push, no outgoing requests, small uploads (App\Support\Demo)
        if (Demo::enabled()) {
            Demo::apply();
        }

        // Zugangsblatt pages: generous per IP, because at an Elternabend everyone shares one WLAN; the mails
        // are limited per code and address (App\Services\YouthAccess)
        RateLimiter::for('youth-access', fn (Request $request) => Limit::perMinute(120)->by('youth-access|'.$request->ip()));

        // DIVERA alarm webhook: per address (a real alarm burst) and per sender IP (wrong keys tried out)
        // CSP reports: a page can produce a burst of them, a script many more
        RateLimiter::for('csp', fn (Request $request) => Limit::perMinute(30)->by('csp|'.$request->ip()));

        RateLimiter::for('alarm', fn (Request $request) => [Limit::perMinute(30)->by('alarm|'.$request->route('key')), Limit::perMinute(60)->by('alarm-ip|'.$request->ip())]);

        // The header search finds Ansprechpartner (core, everyone sees /ansprechpartner)
        app(SearchRegistry::class)->register('kern.ansprechpartner', null, 'Ansprechpartner', fn (string $term, User $user) => Contact::query()
            ->where(fn ($q) => $q->where('name', 'ilike', SearchRegistry::like($term))->orWhere('role', 'ilike', SearchRegistry::like($term)))
            ->orderBy('sort_order')->orderBy('name')->get()
            ->filter(fn (Contact $c) => ($ids = Contact::groupIdsFor($user)) === null || $c->visibleFor($ids))->take(SearchRegistry::LIMIT)
            ->map(fn (Contact $c) => ['title' => $c->name, 'detail' => collect([$c->role, $c->phone])->filter()->implode(' · '), 'url' => route('contacts')]), 80);

        InvitationNotification::registerTemplate(app(MailTemplateRegistry::class));

        // Webhooks without session and CSRF (backup reports for the admin "Analyse")
        if (! $this->app->routesAreCached()) {
            Route::group([], base_path('routes/webhooks.php'));
        }

        // Links in mails (magic links, Einladungen) take their host from APP_URL, never from a
        // forwarded Host header – otherwise a spoofed X-Forwarded-Host could send a login link elsewhere
        if (filled($url = config('app.url'))) {
            URL::forceRootUrl($url);
            if (str_starts_with($url, 'https://')) {
                URL::forceScheme('https');
            }
        }

        // Livewire actions (/livewire/update) run the same checks as the page: still active, module
        // still on and still allowed – a Kamerad who left can't keep acting from an open tab
        Livewire::addPersistentMiddleware([EnsureUserIsActive::class, EnsureModuleAccess::class, EnsureParent::class]);

        FlashMessages::register();

        // Every change of a record goes to the admin "Logs"
        foreach (['created', 'updated', 'deleted'] as $event) {
            Event::listen("eloquent.{$event}: *", fn (string $name, array $payload) => app(ActivityRecorder::class)->handle($name, $payload));
        }

        // The Eltern-Login belongs to the address it was made with
        Event::listen(Login::class, function (Login $event) {
            if ($event->guard === 'guardian' && $event->user instanceof Guardian) {
                ParentAccess::rememberAddress($event->user);
            }
        });

        // Every entry under the bell also goes as push to the Kamerad's devices
        // Admin "Analyse": last run and failures of every scheduled command
        Event::listen(ScheduledTaskStarting::class, fn ($e) => app(SystemStatus::class)->scheduleStarting($e));
        Event::listen(ScheduledTaskFinished::class, fn ($e) => app(SystemStatus::class)->scheduleFinished($e));
        Event::listen(ScheduledTaskFailed::class, fn ($e) => app(SystemStatus::class)->scheduleFailed($e));

        Event::listen(NotificationSent::class, function (NotificationSent $event) {
            if ($event->channel === 'database' && $event->notifiable instanceof User && $event->response instanceof DatabaseNotification) {
                try {
                    $data = $event->response->data;
                    app(PushService::class)->toUser($event->notifiable, (string) ($data['title'] ?? config('app.name')), (string) ($data['body'] ?? ''), $data['url'] ?? null);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });

        FilamentView::registerRenderHook(PanelsRenderHook::STYLES_AFTER, fn () => view('filament.brand-buttons'));
        // A Kamerad's module panels (e.g. Kleiderwart) also show the way back for an admin viewing as them
        FilamentView::registerRenderHook(PanelsRenderHook::BODY_START, fn () => view('partials.impersonation-banner'));

        // Share org settings with every view under the app layout
        View::composer(['components.layouts.app', 'filament.*'], function ($view) {
            $org = app(OrganizationSettings::class);
            $view->with('orgName', $org->shortName());
        });
    }
}
