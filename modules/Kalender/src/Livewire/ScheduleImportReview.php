<?php

namespace Modules\Kalender\src\Livewire;

use App\Models\DressCode;
use App\Models\Group;
use App\Models\MemberFunction;
use App\Models\User;
use App\Services\ScheduleImportRegistry;
use App\Support\Terms;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\ScheduleImport;
use Modules\Kalender\src\Models\ScheduleImportRow;
use Modules\Kalender\src\Services\ScheduleImportService;

/**
 * Dienstplan import, step 2: every row with its status and what it becomes, the mappings per value
 * (Dienst → Übungsdienst or Terminart, Teilnehmer → Zielgruppe, Anzug → Kleidung), corrections per row,
 * then "Übernehmen" without any message to the Kameraden – or "Rückgängig" afterwards.
 */
class ScheduleImportReview extends Component
{
    #[Locked]
    public int $importId;

    public string $filter = 'all';

    public ?int $editing = null;

    /** @var array<string, ?string> */
    public array $edit = [];

    public ?string $flash = null;

    /** @var list<int> rows chosen for "Zielgruppe setzen" */
    public array $selected = [];

    /** @var list<string> Zielgruppe for the chosen rows: "g:<id>", "f:<id>" or "all" */
    public array $bulkAudience = [];

    public function boot(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && ScheduleImportService::mayImport($user), 403);
    }

    public function mount(ScheduleImport $import): void
    {
        $this->importId = $import->id;
    }

    private function import(): ScheduleImport
    {
        return ScheduleImport::findOrFail($this->importId);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    /** Runs a service call and shows its ValidationException as an error */
    private function attempt(callable $call): void
    {
        $this->resetErrorBag();
        try {
            $call(app(ScheduleImportService::class));
        } catch (ValidationException $e) {
            $this->addError('import', collect($e->errors())->flatten()->first());
        }
    }

    public function toggle(int $rowId, bool $include): void
    {
        $this->attempt(fn (ScheduleImportService $s) => $s->setInclude($this->user(), $this->import(), $rowId, $include));
    }

    public function setTitleTarget(string $value, string $target): void
    {
        $this->attempt(fn (ScheduleImportService $s) => $s->setMapping($this->user(), $this->import(), 'title', $value, $target));
    }

    public function toggleAudience(string $value, string $option): void
    {
        $current = array_diff($this->import()->mappings['audience'][ScheduleImportService::norm($value)] ?? [], [ScheduleImportService::ALL]);
        $next = match (true) {
            // "Alle Kameraden" stands alone: on clears the rest, off leaves nothing chosen
            $option === ScheduleImportService::ALL => in_array($option, $this->import()->mappings['audience'][ScheduleImportService::norm($value)] ?? [], true) ? [] : [$option],
            in_array($option, $current, true) => array_diff($current, [$option]),
            default => [...$current, $option],
        };
        $this->attempt(fn (ScheduleImportService $s) => $s->setMapping($this->user(), $this->import(), 'audience', $value, array_values($next)));
    }

    public function toggleDress(string $value, int $id): void
    {
        $current = array_map('intval', $this->import()->mappings['dress'][ScheduleImportService::norm($value)] ?? []);
        $next = in_array($id, $current, true) ? array_diff($current, [$id]) : [...$current, $id];
        $this->attempt(fn (ScheduleImportService $s) => $s->setMapping($this->user(), $this->import(), 'dress', $value, array_values($next)));
    }

    public function setRowTarget(int $rowId, string $target): void
    {
        $row = $this->import()->rows()->findOrFail($rowId);
        $this->attempt(fn (ScheduleImportService $s) => $s->updateRow($this->user(), $this->import(), $rowId, [
            'date' => $row->date?->toDateString(), 'start' => $row->start, 'end' => $row->end, 'title' => $row->title, 'location' => $row->location, 'target' => $target,
        ]));
    }

    public function startEdit(int $rowId): void
    {
        $row = $this->import()->rows()->findOrFail($rowId);
        $this->editing = $row->id;
        $this->edit = ['date' => $row->date?->toDateString(), 'end_date' => $row->end_date?->toDateString(), 'start' => $row->start, 'end' => $row->end, 'title' => $row->title, 'location' => $row->location, 'target' => $row->target];
    }

    public function saveEdit(): void
    {
        if ($this->editing === null) {
            return;
        }
        $this->resetErrorBag();
        try {
            app(ScheduleImportService::class)->updateRow($this->user(), $this->import(), $this->editing, $this->edit);
            $this->editing = null;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError('edit.'.$field, $messages[0]);
            }
        }
    }

    public function cancelEdit(): void
    {
        $this->editing = null;
        $this->resetErrorBag();
    }

    public function apply(): void
    {
        $this->attempt(function (ScheduleImportService $s) {
            $result = $s->apply($this->user(), $this->import());
            $this->flash = $result['created'].' übernommen'.($result['failed'] ? ', '.$result['failed'].' nicht übernommen (siehe Liste)' : '').'. Es wurde niemand benachrichtigt.';
        });
    }

    public function undo(): void
    {
        $this->attempt(function (ScheduleImportService $s) {
            $result = $s->undo($this->user(), $this->import());
            $this->flash = $result['removed'].' entfernt'.($result['kept'] ? ', '.$result['kept'].' behalten (schon begonnen, bearbeitet oder mit Rückmeldungen)' : '').'.';
        });
    }

    /** Chooses every row of the current view (after "Übernehmen" only those that became Kalender Termine) */
    public function selectVisible(): void
    {
        $this->selected = $this->visibleRows()->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->bulkAudience = [];
    }

    public function setAudience(bool $reset = false): void
    {
        $this->attempt(function (ScheduleImportService $s) use ($reset) {
            $audience = $reset ? [] : array_map(fn ($v) => (string) $v, $this->bulkAudience);
            $count = $s->setRowsAudience($this->user(), $this->import(), array_map('intval', $this->selected), $audience);
            $this->flash = $this->import()->isDraft()
                ? 'Zielgruppe für '.$count.' Zeilen '.($reset ? 'wieder nach der Spalte „Teilnehmer“.' : 'gesetzt.')
                : $count.' Termine haben jetzt diese Zielgruppe. Es wurde niemand benachrichtigt.';
            $this->clearSelection();
        });
    }

    /** @return Collection<int, ScheduleImportRow> */
    private function visibleRows(): Collection
    {
        $service = app(ScheduleImportService::class);
        $import = $this->import();
        $rows = $import->rows()->orderBy('date')->orderBy('start')->orderBy('id')->get();
        $events = $service->eventIds($import);
        $open = $import->isDraft() ? [] : $service->withoutAudience($import)->pluck('id')->all();

        $rows = match ($this->filter) {
            'include' => $rows->where('include', true),
            'problems' => $rows->whereNotIn('status', ['new', 'created']),
            'audience' => $import->isDraft()
                ? $rows->filter(fn (ScheduleImportRow $r) => $service->audienceOf($import, $r) === [])
                : $rows->filter(fn (ScheduleImportRow $r) => in_array($events[$r->id] ?? 0, $open, true)),
            default => $rows,
        };

        return $import->isDraft() ? $rows->values() : $rows->filter(fn (ScheduleImportRow $r) => isset($events[$r->id]))->values();
    }

    public function discard(): void
    {
        $this->attempt(function (ScheduleImportService $s) {
            $s->discard($this->user(), $this->import());
            $this->redirectRoute('kalender.import');
        });
    }

    /**
     * What each row's Zielgruppe is: in a draft the chosen one, after "Übernehmen" the Termin's own
     *
     * @param  Collection<int, ScheduleImportRow>  $rows
     * @return array<int, array{text: string, own: bool}|null> row id => label, null = none (shown red)
     */
    private function audienceLabels(ScheduleImport $import, Collection $rows): array
    {
        $service = app(ScheduleImportService::class);
        $names = Group::pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ['g:'.$id => $n])
            ->merge(MemberFunction::pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ['f:'.$id => $n]));
        $labels = [];
        if ($import->isDraft()) {
            foreach ($rows as $row) {
                $chosen = $service->audienceOf($import, $row);
                $labels[$row->id] = $chosen === [] ? null : ['own' => $row->audience_ids !== null,
                    'text' => $chosen === [ScheduleImportService::ALL] ? 'Alle Kameraden' : $names->only($chosen)->implode(', ')];
            }

            return $labels;
        }
        $eventIds = $service->eventIds($import);
        $events = Event::with(['groups:id,name', 'functions:id,name'])->withCount(['invitees', 'parentGroups'])->whereIn('id', $eventIds)->get()->keyBy('id');
        foreach ($eventIds as $rowId => $eventId) {
            $event = $events->get($eventId);
            if (! $event) {
                continue;
            }
            $text = $event->groups->pluck('name')->merge($event->functions->pluck('name'))->implode(', ');
            $labels[$rowId] = $text !== '' ? ['text' => $text, 'own' => false]
                : ($event->managed_by !== null || $event->invitees_count || $event->parent_groups_count ? ['text' => 'eigene Auswahl', 'own' => false] : null);
        }

        return $labels;
    }

    public function render()
    {
        $service = app(ScheduleImportService::class);
        $import = $this->import();
        $user = $this->user();
        $rows = $import->rows()->orderBy('date')->orderBy('start')->orderBy('id')->get();
        $options = $service->targetOptions($user);
        $mappings = $import->mappings ?? [];
        $titles = collect($mappings['title'] ?? [])->sortKeys();
        $label = function (string $norm, string $field) use ($rows): string {
            $row = $rows->first(fn (ScheduleImportRow $r) => ScheduleImportService::norm($r->{$field}) === $norm);

            return $row ? (string) $row->{$field} : $norm;
        };
        $registry = app(ScheduleImportRegistry::class);

        return view('kalender::livewire.schedule-import-review', [
            'import' => $import,
            'rows' => $this->filter === 'all' && ! $import->isDraft() ? $rows : $this->visibleRows(),
            'audienceLabel' => $this->audienceLabels($import, $rows),
            'counts' => $rows->countBy('status'),
            'included' => $rows->where('include', true)->whereNotIn('status', ['error', 'duplicate'])->count(),
            'targets' => $options,
            'targetOf' => fn (ScheduleImportRow $row) => $service->targetOf($import, $row),
            // Only values that still occur (a corrected title leaves its old mapping behind)
            'titleMap' => $titles->filter(fn ($t, $norm) => $rows->contains(fn ($r) => ScheduleImportService::norm($r->title) === $norm))
                ->map(fn ($target, $norm) => ['label' => $label($norm, 'title'), 'target' => $target, 'count' => $rows->filter(fn ($r) => ScheduleImportService::norm($r->title) === $norm)->count()]),
            'audienceMap' => collect($mappings['audience'] ?? [])->sortKeys()->map(fn ($chosen, $norm) => ['label' => $label($norm, 'audience'), 'chosen' => $chosen]),
            'dressMap' => collect($mappings['dress'] ?? [])->sortKeys()->map(fn ($chosen, $norm) => ['label' => $label($norm, 'dress'), 'chosen' => array_map('intval', $chosen)]),
            'audienceOptions' => [
                Terms::word('abteilungen') => Group::orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => ['g:'.$id => $name])->all(),
                'Funktionen' => MemberFunction::orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => ['f:'.$id => $name])->all(),
            ],
            'dressOptions' => DressCode::options(),
            'withoutAudience' => $import->status === 'applied' ? $service->withoutAudience($import)->count() : 0,
            'links' => collect(array_keys($registry->targets($user)))->mapWithKeys(fn ($key) => [$key => $registry->url($key, $user)])->filter()
                ->filter(fn ($url, $key) => $rows->contains(fn ($r) => $r->status === 'created' && str_starts_with((string) $r->result_ref, $key.':'))),
        ]);
    }
}
