<?php

namespace Modules\Kalender\src\Livewire;

use App\Services\ParentAccess;
use App\Support\Audience;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Services\EventService;
use Modules\Kalender\src\Services\FeedService;

/**
 * Eltern-Bereich: the coming Termine of a child with the Rückmeldung of the parent (kept apart from the
 * child's own, and counting), plus the parent's Kalender-Abo with the Termine of all their children.
 */
class ParentEvents extends Component
{
    #[Locked]
    public int $childId;

    /** @var array<int|string, string> comment per event (key p<id>: the parent's own answer) */
    public array $comments = [];

    public ?string $flash = null;

    public bool $showFeed = false;

    /** On the first render and on every update: only a child of the signed-in parent */
    public function mount(): void
    {
        abort_unless(app(ParentAccess::class)->child($this->childId) !== null, 404);
    }

    public function hydrate(): void
    {
        $this->mount();
    }

    public function respond(int $eventId, string $status, EventService $events): void
    {
        $this->resetErrorBag();
        $parents = app(ParentAccess::class);
        $guardian = $parents->guardianFor($this->childId);
        $event = $this->events()->firstWhere('id', $eventId);
        abort_unless($guardian && $event, 404);

        try {
            $events->respondAsGuardian($event, $guardian, $status, $this->comments[$eventId] ?? null);
        } catch (ValidationException $e) {
            $this->addError('e'.$eventId, collect($e->errors())->flatten()->first());

            return;
        }
        $this->flash = 'Rückmeldung für „'.$event->title.'“ gespeichert.';
    }

    /** "Eltern der Abteilung": the parent answers for themselves */
    public function respondAsParent(int $eventId, string $status, EventService $events): void
    {
        $this->resetErrorBag();
        $guardian = app(ParentAccess::class)->guardianFor($this->childId);
        $event = $this->parentEvents()->firstWhere('id', $eventId);
        abort_unless($guardian && $event, 404);

        try {
            $events->respondAsParent($event, $guardian, $status, $this->comments['p'.$eventId] ?? null);
        } catch (ValidationException $e) {
            $this->addError('p'.$eventId, collect($e->errors())->flatten()->first());

            return;
        }
        $this->flash = 'Deine Rückmeldung für „'.$event->title.'“ ist gespeichert.';
    }

    public function newFeed(FeedService $feeds): void
    {
        $feeds->regenerateParent((string) app(ParentAccess::class)->email());
        $this->showFeed = true;
        $this->flash = 'Neue Abo-Adresse erzeugt – die alte funktioniert nicht mehr.';
    }

    private function events()
    {
        $child = app(ParentAccess::class)->child($this->childId);

        return Event::visibleTo($child)->upcoming()->whereNull('source_id')->where('starts_at', '<', now()->addMonths(6))
            ->with(['place', 'responses' => fn ($q) => $q->where('user_id', $this->childId)])->limit(40)->get();
    }

    /** Termine for the parents of the child's Abteilungen (e.g. Elternabend), with the parent's own answer */
    private function parentEvents()
    {
        $child = app(ParentAccess::class)->child($this->childId);
        $hash = Audience::parentHash((string) app(ParentAccess::class)->email());

        return Event::forParentsOf($child)->upcoming()->where('starts_at', '<', now()->addMonths(6))
            ->with(['place', 'parentGroups', 'parentResponses' => fn ($q) => $q->where('parent_hash', $hash)])->limit(20)->get();
    }

    public function render(FeedService $feeds)
    {
        $parents = app(ParentAccess::class);

        $events = $this->events();
        $parentEvents = $this->parentEvents()->keyBy('id');

        // One card per Termin: a Termin for the child and for the parents ("Eltern der Abteilung") shows both
        // answers on the same card; Termine only for the parents (Elternabend) get a card of their own.
        $cards = $events->map(fn (Event $event) => ['event' => $event, 'forChild' => true, 'parent' => $parentEvents->get($event->id)])
            ->concat($parentEvents->except($events->pluck('id')->all())->values()
                ->map(fn (Event $event) => ['event' => $event, 'forChild' => false, 'parent' => $event]))
            ->sortBy(fn (array $card) => $card['event']->starts_at)->values();

        return view('kalender::livewire.parent-events', [
            'child' => $parents->child($this->childId),
            'cards' => $cards,
            'feedUrl' => $this->showFeed ? $feeds->parentUrl((string) $parents->email()) : null,
        ]);
    }
}
