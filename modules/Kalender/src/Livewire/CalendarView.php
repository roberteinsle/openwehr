<?php

namespace Modules\Kalender\src\Livewire;

use App\Models\Group;
use App\Models\MemberFunction;
use App\Services\CalendarRegistry;
use App\Services\SearchRegistry;
use App\Support\Terms;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\EventType;
use Modules\Kalender\src\Services\FeedService;
use Modules\Kalender\src\Support\Birthdays;

/**
 * Month, week and list view, filtered by type and by target audience (Abteilung, Funktion or the whole Wehr). The view a Kamerad starts with is the default
 * calendar view from the profile, the same setting the Fahrzeugbuchung uses. A search term replaces the period by the
 * list of all matching Termine, coming or past ones, whatever month they are in; the filters still apply.
 */
class CalendarView extends Component
{
    /** Profile setting (FullCalendar names) → view here */
    private const FROM_PROFILE = ['dayGridMonth' => 'monat', 'timeGridWeek' => 'woche', 'listWeek' => 'liste'];

    public const VIEWS = ['monat' => 'Monat', 'woche' => 'Woche', 'liste' => 'Liste'];

    /** Months the list can show at once */
    public const SPANS = [1, 3, 6, 12];

    #[Url(as: 'ansicht')]
    public string $view = '';

    /** Any day in the period shown, Y-m-d */
    #[Url(as: 'datum')]
    public string $date = '';

    /** Length of the list in months, one of SPANS; month and week view ignore it */
    #[Url(as: 'zeitraum', except: 1)]
    public int $span = 1;

    /** Older links: ?monat=2027-06 */
    #[Url(as: 'monat')]
    public string $month = '';

    #[Url(as: 'art')]
    public string $type = '';

    /** Target audience: "wehr" (no Abteilung, Funktion or invitees), "g<id>" Abteilung, "f<id>" Funktion with its sub-functions */
    #[Url(as: 'zielgruppe')]
    public string $audience = '';

    public const WHOLE_WEHR = 'wehr';

    /** Search over all months, from SearchRegistry::MIN_LENGTH characters on (Event::matching) */
    #[Url(as: 'suche')]
    public string $search = '';

    /** The search shows past Termine (latest first) instead of the coming ones */
    #[Url(as: 'vergangene')]
    public bool $past = false;

    /** Hits shown at once, as many as the Sammeländerung takes */
    public const SEARCH_LIMIT = BulkEdit::MAX;

    /** Termine ticked in the list for the Sammeländerung (Terminverwalter only) */
    public array $selected = [];

    public bool $showFeed = false;

    public ?string $feedUrl = null;

    public function mount(): void
    {
        if (! array_key_exists($this->view, self::VIEWS)) {
            $this->view = self::FROM_PROFILE[auth()->user()->calendarView()] ?? 'monat';
        }

        $this->setSpan($this->span);

        if (preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->date = $this->month.'-01';
            $this->month = '';
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date)) {
            $this->date = now('Europe/Berlin')->toDateString();
        }
    }

    /** One month, one week or (in the list) the chosen number of months back or forth */
    public function shift(int $steps): void
    {
        $day = Carbon::createFromFormat('!Y-m-d', $this->date, 'Europe/Berlin');
        $months = $this->view === 'liste' ? $steps * $this->span : $steps;
        $this->date = ($this->view === 'woche' ? $day->addWeeks($steps) : $day->startOfMonth()->addMonthsNoOverflow($months))->toDateString();
    }

    public function today(): void
    {
        $this->date = now('Europe/Berlin')->toDateString();
    }

    public function setView(string $view): void
    {
        if (array_key_exists($view, self::VIEWS)) {
            $this->view = $view;
        }
    }

    /** Months shown in the list, from the month of $date on; an unknown length falls back to one month */
    public function setSpan(int $months): void
    {
        $this->span = in_array($months, self::SPANS, true) ? $months : 1;
    }

    /** The property can be set from the browser, too */
    public function updatedSpan(): void
    {
        $this->setSpan($this->span);
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->past = false;
    }

    /** Opens the Sammeländerung for the ticked Termine, with the way back to this view */
    public function bulkEdit()
    {
        $this->authorize('manage', Event::class);
        $ids = collect($this->selected)->filter(fn ($id) => ctype_digit((string) $id))->map(fn ($id) => (int) $id)->unique()->take(BulkEdit::MAX)->values();
        if ($ids->isEmpty()) {
            return null;
        }

        $back = route('kalender.index', array_filter(['ansicht' => $this->view, 'datum' => $this->date, 'zeitraum' => $this->span > 1 ? $this->span : null, 'art' => $this->type, 'zielgruppe' => $this->audience,
            'suche' => $this->search, 'vergangene' => $this->past ? '1' : null]), false);

        return redirect()->route('kalender.bulk', ['termine' => $ids->implode(','), 'zurueck' => $back]);
    }

    public function toggleFeed(FeedService $feeds): void
    {
        $this->showFeed = ! $this->showFeed;
        $this->feedUrl = $this->showFeed ? $feeds->url(auth()->user()) : null;
    }

    public function regenerateFeed(FeedService $feeds): void
    {
        $feeds->regenerate(auth()->user());
        $this->feedUrl = $feeds->url(auth()->user());
    }

    /**
     * The choices of the audience filter, grouped for the select: the whole Wehr, the Abteilungen, the Funktionen
     *
     * @return array<string, array<string, string>>
     */
    public static function audiences(): array
    {
        $groups = Group::orderBy('sort_order')->orderBy('name')->pluck('name', 'id')
            ->mapWithKeys(fn ($name, $id) => ['g'.$id => $name])->all();
        $functions = MemberFunction::with('parent')->get()
            ->sortBy(fn (MemberFunction $f) => mb_strtolower($f->fullLabel()))
            ->mapWithKeys(fn (MemberFunction $f) => ['f'.$f->id => $f->fullLabel()])->all();

        return array_filter([
            'Allgemein' => [self::WHOLE_WEHR => 'Ganze Wehr (ohne Zielgruppe)'],
            Terms::word('abteilungen') => $groups,
            'Funktionen' => $functions,
        ]);
    }

    /**
     * @param  array<string, array<string, string>>  $audiences
     * @return array{0: string, 1: int}|null the filter from the URL, null for none or an unknown value
     */
    private function audienceFilter(array $audiences): ?array
    {
        foreach ($audiences as $options) {
            if (array_key_exists($this->audience, $options)) {
                return $this->audience === self::WHOLE_WEHR ? [self::WHOLE_WEHR, 0] : [$this->audience[0], (int) substr($this->audience, 1)];
            }
        }

        return null;
    }

    /**
     * @param  Builder<Event>  $query
     * @param  array{0: string, 1: int}  $audience
     * @return Builder<Event>
     */
    private static function applyAudience(Builder $query, array $audience): Builder
    {
        [$kind, $id] = $audience;

        return match ($kind) {
            'g' => $query->whereHas('groups', fn ($q) => $q->whereKey($id)),
            // A Funktion stands for its sub-functions too, like in the audience itself
            'f' => $query->whereHas('functions', fn ($q) => $q->whereIn('kal_event_function.function_id', MemberFunction::idsWithChildren([$id]))),
            default => $query->whereDoesntHave('groups')->whereDoesntHave('functions')->whereDoesntHave('invitees'),
        };
    }

    public function render()
    {
        $user = auth()->user();
        $anchor = Carbon::createFromFormat('!Y-m-d', $this->date, 'Europe/Berlin');

        // The period shown: whole weeks around the month, one week, or one or more months as a list
        // $until is the midnight after the last day (exclusive)
        [$from, $until] = match ($this->view) {
            'woche' => [$from = $anchor->copy()->startOfWeek(Carbon::MONDAY), $from->copy()->addWeek()],
            'liste' => [$anchor->copy()->startOfMonth(), $anchor->copy()->startOfMonth()->addMonthsNoOverflow($this->span)],
            default => [$anchor->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY), $anchor->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY)->startOfDay()->addDay()],
        };

        $audiences = self::audiences();
        $audience = $this->audienceFilter($audiences);
        $base = fn () => Event::visibleTo($user)->when(array_key_exists($this->type, EventType::labels()), fn ($q) => $q->where('type', $this->type))
            ->when($audience !== null, fn ($q) => self::applyAudience($q, $audience));

        $term = SearchRegistry::clean($this->search);
        if (mb_strlen($term) >= SearchRegistry::MIN_LENGTH) {
            return $this->renderSearch($term, $base, $audiences);
        }

        $filtered = $this->type !== '' || $audience !== null;
        $events = $base()->between($from->copy()->utc(), $until->copy()->utc())->orderBy('starts_at')
            ->with(['groups', 'functions', 'parentGroups', 'responses' => fn ($q) => $q->where('user_id', $user->id)])->get();

        // Birthdays only without a filter, they are no Termin of a type or audience
        $birthdays = ! $filtered ? Birthdays::between($from, $until) : collect();
        // Entries of other modules with the Kamerad's state (Anmeldungen …), also only without a filter
        $entries = ! $filtered ? app(CalendarRegistry::class)->byDay($user, $from, $until) : [];

        // Every day of the period with the events touching it (multi-day events appear on each day).
        // Sorted into the days once, a list over 12 months would otherwise compare every day with every event.
        $eventsByDay = [];
        foreach ($events as $event) {
            $ends = $event->ends_at;
            for ($day = $event->starts_at->copy()->setTimezone('Europe/Berlin')->startOfDay()->max($from)->copy(); $day->lt($ends) && $day->lt($until); $day->addDay()) {
                $eventsByDay[$day->toDateString()][] = $event;
            }
        }

        $days = [];
        for ($day = $from->copy(); $day->lt($until); $day->addDay()) {
            $dayStart = $day->copy();
            $days[] = [
                'date' => $dayStart,
                'inMonth' => $dayStart->month === $anchor->month,
                'isToday' => $dayStart->isSameDay(now('Europe/Berlin')),
                'events' => collect($eventsByDay[$dayStart->toDateString()] ?? []),
                'birthdays' => $birthdays->get($dayStart->toDateString(), []),
                'entries' => $entries[$dayStart->toDateString()] ?? [],
            ];
        }

        $upcoming = $this->view === 'liste' ? collect() : $base()->where('ends_at', '>', now())->where('starts_at', '<', now()->addDays(60))
            ->orderBy('starts_at')->limit(30)->with(['groups', 'functions', 'parentGroups', 'responses' => fn ($q) => $q->where('user_id', $user->id)])
            ->withCount(['responses as yes_count' => fn ($q) => $q->where('status', 'yes')])->get();

        return view('kalender::livewire.calendar-view', [
            'searching' => false,
            'anchor' => $anchor,
            'from' => $from,
            'until' => $until->copy()->subSecond(),
            'days' => $days,
            'upcoming' => $upcoming,
            'types' => Event::types(),
            'audiences' => $audiences,
            'views' => self::VIEWS,
            'spans' => self::SPANS,
            'manager' => $user->canManageKalender(),
            // What "Alle auswählen" ticks in the list: the period's own Termine, not external ones
            'selectable' => $this->view === 'liste' ? $events->whereNull('source_id')->pluck('id')->map(fn ($id) => (string) $id)->values()->all() : [],
        ]);
    }

    /**
     * @param  callable(): Builder<Event>  $base  the visible Termine with the filters applied
     * @param  array<string, array<string, string>>  $audiences
     */
    private function renderSearch(string $term, callable $base, array $audiences): View
    {
        $user = auth()->user();
        $matches = fn (bool $past) => $base()->matching($term)->where('ends_at', $past ? '<=' : '>', now());
        $hits = $matches($this->past)->orderBy('starts_at', $this->past ? 'desc' : 'asc')->orderBy('id')->limit(self::SEARCH_LIMIT)
            ->with(['groups', 'functions', 'parentGroups', 'responses' => fn ($q) => $q->where('user_id', $user->id)])->get();

        return view('kalender::livewire.calendar-view', [
            'searching' => true,
            'term' => $term,
            'hits' => $hits,
            'counts' => ['coming' => $matches(false)->count(), 'past' => $matches(true)->count()],
            'types' => Event::types(),
            'audiences' => $audiences,
            'manager' => $user->canManageKalender(),
            'selectable' => $hits->whereNull('source_id')->pluck('id')->map(fn ($id) => (string) $id)->values()->all(),
        ]);
    }
}
