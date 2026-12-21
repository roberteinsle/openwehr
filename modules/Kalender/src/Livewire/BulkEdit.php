<?php

namespace Modules\Kalender\src\Livewire;

use App\Models\DressCode;
use App\Models\Group;
use App\Models\MemberFunction;
use App\Models\Place;
use App\Services\BadgeRegistry;
use App\Support\Audience;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\EventType;
use Modules\Kalender\src\Services\EventService;

/**
 * Sammeländerung: the Termine ticked in the list get the same value in the fields the Terminverwalter
 * switches on. A field the Termine share starts with that value; where they differ, the field says so
 * and the overview shows each Termin's value. Times stay per Termin.
 */
class BulkEdit extends Component
{
    /** Field key => label, in the order of the form */
    public const FIELDS = [
        'title' => 'Titel',
        'type' => 'Terminart',
        'place' => 'Ort',
        'organizer' => 'Ausführend',
        'dress_code_ids' => 'Kleidung',
        'groups' => 'Abteilungen',
        'functions' => 'Funktionen',
        'qualifications' => 'Qualifikation',
        'rsvp' => 'Rückmeldung',
        'is_public' => 'Öffentlich',
    ];

    /** At most this many Termine at once (a month of the list) */
    public const MAX = 100;

    /** @var list<int> */
    #[Locked]
    public array $eventIds = [];

    /** @var array<string, bool> field key => change it */
    public array $change = [];

    public string $title = '';

    public string $type = '';

    public string $placeId = '';

    public string $location = '';

    public string $organizer = '';

    /** @var list<string> */
    public array $dressCodeIds = [];

    /** @var list<string> */
    public array $groupIds = [];

    /** @var list<string> */
    public array $functionIds = [];

    /** @var list<string> "nur mit Qualifikation": codes of the BadgeRegistry (App\Support\Audience) */
    public array $qualifications = [];

    public bool $rsvp = true;

    public bool $isPublic = false;

    public bool $notify = false;

    /** Where to go back to: the list the Termine came from */
    #[Locked]
    public string $back = '';

    public ?string $done = null;

    public function mount(): void
    {
        $this->authorize('manage', Event::class);

        $ids = collect(explode(',', (string) request()->query('termine', '')))
            ->filter(fn ($id) => ctype_digit($id))->map(fn ($id) => (int) $id)->unique()->take(self::MAX)->values()->all();
        $this->eventIds = Event::visibleTo(auth()->user())->whereIn('id', $ids)->whereNull('source_id')->pluck('id')->all();
        $back = (string) request()->query('zurueck', '');
        $this->back = str_starts_with($back, '/kalender') && ! str_contains($back, '//') && ! str_contains($back, '\\') ? $back : route('kalender.index', [], false);
        $this->change = array_fill_keys(array_keys(self::FIELDS), false);

        // Shared values start in the form
        $values = $this->values($this->events());
        $shared = fn (string $key) => count(array_unique(array_map('serialize', $values[$key]))) === 1 ? reset($values[$key]) : null;
        $this->title = (string) ($shared('title') ?? '');
        $this->type = (string) ($shared('type') ?? '');
        if ($place = $shared('place')) {
            [$this->placeId, $this->location] = [(string) ($place['place_id'] ?? ''), (string) ($place['location'] ?? '')];
        }
        $this->organizer = (string) ($shared('organizer') ?? '');
        $this->dressCodeIds = array_map('strval', $shared('dress_code_ids') ?? []);
        $this->groupIds = array_map('strval', $shared('groups') ?? []);
        $this->functionIds = array_map('strval', $shared('functions') ?? []);
        $this->qualifications = $shared('qualifications') ?? [];
        $this->rsvp = (bool) ($shared('rsvp') ?? true);
        $this->isPublic = (bool) ($shared('is_public') ?? false);
    }

    /** @return Collection<int, Event> */
    private function events(): Collection
    {
        return Event::whereIn('id', $this->eventIds)->with(['groups', 'functions'])->orderBy('starts_at')->get();
    }

    /**
     * Each field's value per Termin, comparable (sorted id lists)
     *
     * @param  Collection<int, Event>  $events
     * @return array<string, array<int, mixed>> field => [event id => value]
     */
    private function values(Collection $events): array
    {
        $sorted = function (array $ids): array {
            $ids = array_map('intval', $ids);
            sort($ids);

            return $ids;
        };
        $out = array_fill_keys(array_keys(self::FIELDS), []);
        foreach ($events as $e) {
            $out['title'][$e->id] = $e->title;
            $out['type'][$e->id] = $e->type;
            $out['place'][$e->id] = ['place_id' => $e->place_id, 'location' => $e->location];
            $out['organizer'][$e->id] = $e->getAttribute('organizer');
            $out['dress_code_ids'][$e->id] = $sorted($e->dress_code_ids ?? []);
            $out['groups'][$e->id] = $sorted($e->groups->pluck('id')->all());
            $out['functions'][$e->id] = $sorted($e->functions->pluck('id')->all());
            $out['qualifications'][$e->id] = collect(Audience::qualifications($e->qualifications))->sort()->values()->all();
            $out['rsvp'][$e->id] = (bool) $e->rsvp;
            $out['is_public'][$e->id] = (bool) $e->is_public;
        }

        return $out;
    }

    /**
     * Readable values per field and Termin, for the overview and the "unterschiedlich" hints
     *
     * @return array<string, array<int, string>>
     */
    private function labels(array $values): array
    {
        $groups = Group::pluck('name', 'id');
        $functions = MemberFunction::with('parent')->get()->mapWithKeys(fn (MemberFunction $f) => [$f->id => $f->fullLabel()]);
        $places = Place::pluck('name', 'id');
        $types = EventType::labels();
        $names = fn (array $ids, $list) => collect($ids)->map(fn ($id) => $list[$id] ?? null)->filter()->implode(', ') ?: '–';

        $out = [];
        foreach ($values as $key => $perEvent) {
            foreach ($perEvent as $id => $value) {
                $out[$key][$id] = match ($key) {
                    'type' => $types[$value] ?? (string) $value,
                    'place' => $value['place_id'] ? ($places[$value['place_id']] ?? '–').($value['location'] && $value['location'] !== ($places[$value['place_id']] ?? null) ? ' ('.$value['location'].')' : '') : ($value['location'] ?: '–'),
                    'dress_code_ids' => implode(', ', DressCode::names($value)) ?: '–',
                    'groups' => $names($value, $groups),
                    'functions' => $names($value, $functions),
                    'qualifications' => Audience::qualificationLabel($value) ?? '–',
                    'rsvp', 'is_public' => $value ? 'ja' : 'nein',
                    default => filled($value) ? (string) $value : '–',
                };
            }
        }

        return $out;
    }

    public function updatedPlaceId(string $value): void
    {
        if (filled($value) && ($name = Place::whereKey((int) $value)->value('name'))) {
            $this->location = $name;
        }
    }

    public function save(EventService $events): void
    {
        $this->authorize('manage', Event::class);
        $on = fn (string $key) => (bool) ($this->change[$key] ?? false);

        $this->validate([
            'title' => [$on('title') ? 'required' : 'nullable', 'string', 'max:150'],
            'type' => [$on('type') ? 'required' : 'nullable', Rule::in(array_keys(EventType::labels()))],
            'placeId' => ['nullable', 'exists:places,id'],
            'location' => ['nullable', 'string', 'max:150'],
            'organizer' => ['nullable', 'string', 'max:100'],
            'dressCodeIds' => ['array'],
            'dressCodeIds.*' => ['exists:dress_codes,id'],
            'groupIds' => ['array'],
            'groupIds.*' => ['exists:groups,id'],
            'functionIds' => ['array'],
            'functionIds.*' => ['exists:member_functions,id'],
            'qualifications' => ['array', 'max:'.Audience::QUALIFICATIONS_LIMIT],
            'qualifications.*' => ['string', 'max:'.Audience::QUALIFICATION_MAX],
        ], ['title.required' => 'Bitte gib einen Titel an.', 'type.required' => 'Bitte eine Terminart wählen.']);

        $changes = array_filter([
            'title' => $on('title') ? trim($this->title) : null,
            'type' => $on('type') ? $this->type : null,
            'place' => $on('place') ? ['place_id' => filled($this->placeId) ? (int) $this->placeId : null, 'location' => trim($this->location) ?: null] : null,
            'organizer' => $on('organizer') ? [trim($this->organizer) ?: null] : null,
            'dress_code_ids' => $on('dress_code_ids') ? [array_map('intval', $this->dressCodeIds) ?: null] : null,
            'groups' => $on('groups') ? array_map('intval', $this->groupIds) : null,
            'functions' => $on('functions') ? array_map('intval', $this->functionIds) : null,
            'qualifications' => $on('qualifications') ? [Audience::qualifications($this->qualifications) ?: null] : null,
            'rsvp' => $on('rsvp') ? [$this->rsvp] : null,
            'is_public' => $on('is_public') ? [$this->isPublic] : null,
        ], fn ($v) => $v !== null);
        // Single values were wrapped so that null and false survive array_filter
        foreach (['organizer', 'dress_code_ids', 'qualifications', 'rsvp', 'is_public'] as $key) {
            if (array_key_exists($key, $changes)) {
                $changes[$key] = $changes[$key][0];
            }
        }

        if ($changes === []) {
            $this->addError('change', 'Bitte mindestens ein Feld zum Ändern anhaken.');

            return;
        }

        $count = $events->bulkUpdate($this->events(), $changes, auth()->user(), $this->notify);
        $this->change = array_fill_keys(array_keys(self::FIELDS), false);
        $this->done = $count === 1 ? '1 Termin geändert.' : $count.' Termine geändert.';
    }

    public function cancelAll(EventService $events): void
    {
        $this->authorize('manage', Event::class);
        $count = 0;
        foreach ($this->events()->whereNull('cancelled_at') as $event) {
            $events->cancel($event, auth()->user());
            $count++;
        }
        $this->done = $count === 1 ? '1 Termin abgesagt.' : $count.' Termine abgesagt.';
    }

    public function deleteAll(EventService $events)
    {
        $this->authorize('manage', Event::class);
        foreach ($this->events() as $event) {
            $events->delete($event);
        }
        session()->flash('kalender.bulk', count($this->eventIds) === 1 ? '1 Termin gelöscht.' : count($this->eventIds).' Termine gelöscht.');

        return redirect($this->back);
    }

    public function render()
    {
        $events = $this->events();
        $values = $this->values($events);
        // Fields whose value is not the same in every Termin
        $differs = collect($values)->filter(fn (array $perEvent) => count(array_unique(array_map('serialize', $perEvent))) > 1)->keys()->all();

        return view('kalender::livewire.bulk-edit', [
            'events' => $events,
            'fields' => self::FIELDS,
            'differs' => $differs,
            'labels' => $this->labels($values),
            'types' => Event::types(),
            'groups' => Group::orderBy('sort_order')->orderBy('name')->pluck('name', 'id'),
            'functions' => MemberFunction::with('parent')->orderBy('sort_order')->orderBy('name')->get()->mapWithKeys(fn (MemberFunction $f) => [$f->id => $f->fullLabel()])->sort(),
            // Held today, plus the ones already set on the Termine
            'qualificationCodes' => app(BadgeRegistry::class)->codes(array_merge($this->qualifications, ...array_values($values['qualifications']))),
            'places' => Place::options(),
            'dressCodes' => DressCode::options(),
        ]);
    }
}
