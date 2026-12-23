<?php

namespace Modules\Kalender\src\Support;

use App\Models\User;
use App\Services\ParentAccess;
use App\Support\Audience;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Modules\Kalender\src\Models\Event;

/**
 * The coming Termine of a child as its parents see them in the Eltern-Bereich, and which of them still
 * wait for an answer of the parent using the app right now.
 */
final class ParentAgenda
{
    /** @return EloquentCollection<int, Event> */
    public static function events(User $child): EloquentCollection
    {
        return Event::visibleTo($child)->upcoming()->whereNull('source_id')->where('starts_at', '<', now()->addMonths(6))
            ->with(['place', 'responses' => fn ($q) => $q->where('user_id', $child->id)])->limit(40)->get();
    }

    /**
     * Termine for the parents of the child's Abteilungen (e.g. Elternabend), with the parent's own answer
     *
     * @return EloquentCollection<int, Event>
     */
    public static function parentEvents(User $child): EloquentCollection
    {
        $hash = Audience::parentHash((string) app(ParentAccess::class)->email());

        return Event::forParentsOf($child)->upcoming()->where('starts_at', '<', now()->addMonths(6))
            ->with(['place', 'parentGroups', 'parentResponses' => fn ($q) => $q->where('parent_hash', $hash)])->limit(20)->get();
    }

    /**
     * One card per Termin: a Termin for the child and for the parents ("Eltern der Abteilung") shows both
     * answers on the same card; Termine only for the parents (Elternabend) get a card of their own.
     *
     * @return Collection<int, array{event: Event, forChild: bool, parent: ?Event}> in order of time
     */
    public static function cards(User $child): Collection
    {
        $events = self::events($child)->toBase();
        $parentEvents = self::parentEvents($child)->toBase()->keyBy('id');

        return $events->map(fn (Event $event) => ['event' => $event, 'forChild' => true, 'parent' => $parentEvents->get($event->id)])
            ->concat($parentEvents->except($events->pluck('id')->all())->values()
                ->map(fn (Event $event) => ['event' => $event, 'forChild' => false, 'parent' => $event]))
            ->sortBy(fn (array $card) => $card['event']->starts_at)->values();
    }

    /**
     * The answers still missing for the next Rsvp::DAYS days: for the child (nobody answered yet) and of the
     * parents themselves; a Termin that asks both questions is there twice
     *
     * @return Collection<int, array{event: Event, forChild: bool}> in order of time
     */
    public static function open(User $child): Collection
    {
        if (! $child->canUseModule('kalender')) {
            return collect();
        }
        $rows = [];
        foreach (Rsvp::open(Rsvp::forUser($child)) as $row) {
            $rows[] = ['event' => $row['event'], 'forChild' => true];
        }
        foreach (self::parentEvents($child) as $event) {
            if ($event->acceptsResponses() && $event->starts_at->lt(now()->addDays(Rsvp::DAYS)) && $event->parentResponses->isEmpty()) {
                $rows[] = ['event' => $event, 'forChild' => false];
            }
        }

        return collect($rows)->sortBy(fn (array $row) => $row['event']->starts_at)->values();
    }
}
