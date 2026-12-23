<?php

use App\Models\Contact;
use App\Models\Group;
use App\Models\Guardian;
use App\Models\User;
use App\Services\ModuleRegistry;
use App\Services\OrganizationSettings;
use App\Support\DisplayToken;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Modules\Kalender\src\Http\Controllers\FeedController;
use Modules\Kalender\src\Http\Controllers\PublicCalendarController;
use Modules\Kalender\src\Livewire\ParentCalendar;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\EventType;
use Modules\Kalender\src\Models\Poll;
use Modules\Kalender\src\Models\ScheduleImport;
use Modules\Kalender\src\Services\EventService;
use Modules\Kalender\src\Support\Roster;

// Subscription feed for phone calendars; the token in the URL replaces the login
Route::get('/kalender/abo/{token}.ics', FeedController::class)
    ->middleware('throttle:60,1')
    ->where('token', '[A-Za-z0-9]{48}')
    ->name('kalender.feed');

// Erziehungsberechtigte answer for the child from the signed link in their mail (no login). GET only
// shows the page, the POST answers – mail scanners open links, they don't send forms
Route::match(['get', 'post'], '/kalender/rueckmeldung/{event}/{guardian}', function (Event $event, Guardian $guardian, EventService $events) {
    abort_unless(app(ModuleRegistry::class)->isActive('kalender') && $guardian->user?->is_active, 404);
    $child = $guardian->user;
    $error = null;
    if (request()->isMethod('post')) {
        try {
            $events->respondAsGuardian($event, $guardian, (string) request('status'), request('comment'));
            session()->flash('kalender-guardian', 'Danke! Die Rückmeldung für '.$child->name.' ist gespeichert.');

            return redirect()->to(request()->fullUrl());
        } catch (ValidationException $e) {
            $error = collect($e->errors())->flatten()->first();
        }
    }

    return view('kalender::pages.guardian', [
        'event' => $event, 'guardian' => $guardian, 'child' => $child, 'error' => $error,
        'response' => $event->responses()->where('user_id', $child->id)->first(),
    ]);
})->middleware(['signed', 'throttle:30,1'])->whereNumber(['event', 'guardian'])->name('kalender.guardian');

// "Eltern der Abteilung": a parent answers for themselves (e.g. Elternabend) from the signed link in the mail.
// GET only shows the page, the POST answers
Route::match(['get', 'post'], '/kalender/eltern-rueckmeldung/{event}/{guardian}', function (Event $event, Guardian $guardian, EventService $events) {
    abort_unless(app(ModuleRegistry::class)->isActive('kalender') && $events->mayRespondAsParent($event, $guardian), 404);
    $error = null;
    if (request()->isMethod('post')) {
        try {
            $events->respondAsParent($event, $guardian, (string) request('status'), request('comment'));
            session()->flash('kalender-parent', 'Danke! Deine Rückmeldung ist gespeichert.');

            return redirect()->to(request()->fullUrl());
        } catch (ValidationException $e) {
            $error = collect($e->errors())->flatten()->first();
        }
    }

    return view('kalender::pages.parent-response', [
        'event' => $event, 'guardian' => $guardian, 'error' => $error, 'response' => $events->parentResponseOf($event, $guardian),
    ]);
})->middleware(['signed', 'throttle:30,1'])->whereNumber(['event', 'guardian'])->name('kalender.parent-response');

// Eltern-Bereich: all coming Termine of the child, with the Kalender-Abo
Route::get('/eltern/{child}/termine', ParentCalendar::class)->middleware('parent')->whereNumber('child')->name('kalender.parent-events');

// Public events for the Wehr's website (iframe and iCal), no login
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/kalender/oeffentlich', [PublicCalendarController::class, 'page'])->name('kalender.public');
    Route::get('/kalender/oeffentlich.ics', [PublicCalendarController::class, 'ics'])->name('kalender.public.ics');
});

// Termin monitor for the screen at the station, like the Fahrzeug-Monitor: read-only, no user. Admins or
// the secret DISPLAY_TOKEN; everyone else gets a 404 so the page doesn't reveal that it exists.
Route::get('/kalender/monitor/{key?}', function (?string $key = null) {
    abort_unless(app(ModuleRegistry::class)->isActive('kalender'), 404);
    abort_unless(DisplayToken::allows($key), 404);

    return response()->view('kalender::pages.monitor')->header('Referrer-Policy', 'no-referrer');
})->middleware('throttle:30,1')->name('kalender.monitor');

Route::prefix('kalender')->name('kalender.')
    ->middleware(['auth', 'active', 'module:kalender'])
    ->group(function () {
        Route::get('/', fn () => view('kalender::pages.index'))->name('index');

        // Zusagen/Absagen right from the start page card (plain form, back to where it came from)
        Route::post('/termine/{event}/antwort', function (Event $event, EventService $events) {
            $status = (string) request()->input('status');
            $user = auth()->user();
            abort_unless($user instanceof User && in_array($status, ['yes', 'no', 'maybe'], true), 422);
            try {
                $events->respond($event, $user, $status);
            } catch (ValidationException $e) {
                return back()->with('kalender.rsvp_error', collect($e->errors())->flatten()->first());
            }

            return back();
        })->whereNumber('event')->middleware('throttle:30,1')->name('respond');

        // Admins: the Terminarten (checked in the component)
        Route::get('/terminarten', fn () => view('kalender::pages.types'))->name('types');
        Route::get('/anwesenheit', fn () => view('kalender::pages.attendance'))->name('attendance');

        // The Dienstplan of a year or half-year to print or save as PDF (what the Kamerad may see)
        Route::get('/dienstplan', function () {
            $request = request();
            $year = $request->integer('jahr') ?: (int) now('Europe/Berlin')->year;
            $period = array_key_exists((string) $request->query('zeitraum'), Roster::PERIODS) ? (string) $request->query('zeitraum') : 'jahr';
            $groups = Group::orderBy('sort_order')->orderBy('name')->pluck('name', 'id');
            $groupId = $groups->has($request->integer('abteilung')) ? $request->integer('abteilung') : null;
            $types = array_values(array_intersect((array) $request->query('arten', []), array_keys(EventType::labels()))) ?: array_keys(Event::types());
            $text = fn (string $key, string $default, int $max) => mb_substr(trim((string) ($request->query($key) ?? $default)), 0, $max);

            return view('kalender::pages.roster', [
                'year' => $year, 'period' => $period, 'groupId' => $groupId, 'groups' => $groups, 'selectedTypes' => $types,
                'years' => range((int) now('Europe/Berlin')->year - 1, (int) now('Europe/Berlin')->year + 1),
                'rows' => Roster::rows(auth()->user(), $year, $period, $groupId, $types),
                'heading' => $text('titel', app(OrganizationSettings::class)->name().' – Dienstplan '.$year.($period === 'jahr' ? '' : ' ('.Roster::PERIODS[$period].')'), 120),
                'subheading' => $text('unterzeile', $groupId ? $groups[$groupId] : 'Alle Mitglieder', 120),
                'hint' => $text('hinweis', '', 600),
                'showContacts' => $request->boolean('kontakte'),
                'contacts' => Contact::forRoster(),
                'logo' => app(OrganizationSettings::class)->logoUrl(),
            ]);
        })->name('roster');

        Route::get('/termine/neu', fn () => view('kalender::pages.form', ['event' => null]))
            ->middleware('can:manage,'.Event::class)->name('create');

        Route::get('/termine/sammelaenderung', fn () => view('kalender::pages.bulk'))
            ->middleware('can:manage,'.Event::class)->name('bulk');

        Route::get('/termine/{event}', fn (Event $event) => view('kalender::pages.show', compact('event')))
            ->whereNumber('event')->middleware('can:view,event')->name('show');

        Route::get('/termine/{event}/bearbeiten', fn (Event $event) => view('kalender::pages.form', compact('event')))
            ->whereNumber('event')->middleware('can:manage,event')->name('edit');

        Route::get('/termine/{event}/teilnehmer.csv', fn (Event $event, EventService $events) => response($events->participantsCsv($event), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="teilnehmer-'.$event->starts_at->copy()->setTimezone('Europe/Berlin')->format('Y-m-d').'.csv"',
        ]))->whereNumber('event')->middleware('can:manage,event')->name('participants');

        // The parents' own answers are listed only for a Termin without Kameraden (Elternabend); otherwise their
        // answer for the child stands in the child's row and the list stays the one of the Abteilung
        Route::get('/termine/{event}/teilnehmer/druck', function (Event $event, EventService $events) {
            $people = $events->participantRows($event);

            return view('kalender::pages.participants-print', [
                'event' => $event, 'people' => $people, 'summary' => $events->summary($event), 'parents' => $people->isEmpty() ? $events->parentRows($event) : collect(),
            ]);
        })->whereNumber('event')->middleware('can:manage,event')->name('participants.print');

        // Terminabfragen (like Doodle): everyone with access sees the ones meant for them
        Route::get('/abfragen', fn () => view('kalender::pages.polls'))->name('polls');
        Route::get('/abfragen/neu', fn () => view('kalender::pages.poll-create'))->middleware('can:manage,'.Event::class)->name('polls.create');
        Route::get('/abfragen/{poll}', fn (Poll $poll) => view('kalender::pages.poll', compact('poll')))->whereNumber('poll')->name('polls.show');

        // Orte & Kleidung: the lists all modules share, kept here by the Terminverwalter
        Route::get('/orte-kleidung', fn () => view('kalender::pages.places'))
            ->middleware('can:manage,'.Event::class)->name('places');

        // Dienstplan import: upload, check, then take over without telling anyone (ScheduleImportService)
        Route::get('/import', fn () => view('kalender::pages.import'))
            ->middleware('can:manage,'.Event::class)->name('import');
        Route::get('/import/{import}', fn (ScheduleImport $import) => view('kalender::pages.import-review', compact('import')))
            ->whereNumber('import')->middleware('can:manage,'.Event::class)->name('import.show');

        Route::get('/externe-kalender', fn () => view('kalender::pages.sources'))
            ->middleware('can:manage,'.Event::class)->name('sources');
    });
