<?php

namespace Modules\Kalender\src\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\Response;
use Modules\Kalender\src\Services\EventService;

/**
 * The Rückmeldungen of a Kamerad for the start page (and of a child for its parents): the coming
 * Termine with Rückmeldung that are meant for them, open ones and the answer given so far.
 */
final class Rsvp
{
    /** How far ahead the start page looks */
    public const DAYS = 30;

    /** @return Collection<int, array{event: Event, response: ?Response}> in order of time */
    public static function forUser(User $user): Collection
    {
        $events = Event::visibleTo($user)->where('rsvp', true)->whereNull('cancelled_at')
            ->where('starts_at', '>', now())->where('starts_at', '<', now()->addDays(self::DAYS))
            ->with(['groups', 'functions', 'responses' => fn ($q) => $q->where('user_id', $user->id)])
            ->orderBy('starts_at')->get();
        $service = app(EventService::class);

        return $events
            ->filter(fn (Event $e) => $e->responses->isNotEmpty() || $e->created_by === $user->id || $service->audience($e)->contains('id', $user->id))
            ->map(fn (Event $e) => ['event' => $e, 'response' => $e->responses->first()])
            ->values();
    }

    /**
     * @param  Collection<int, array{event: Event, response: ?Response}>  $rows
     * @return Collection<int, array{event: Event, response: ?Response}>
     */
    public static function open(Collection $rows): Collection
    {
        return $rows->filter(fn ($row) => $row['response']?->status === null)->values();
    }

    /**
     * The own state for one Termin with Rückmeldung, as the start page cards show it; null without
     * Rückmeldung, when cancelled or when the Kamerad is not on it
     *
     * @return ?array{label: string, open: bool}
     */
    public static function status(int $eventId, User $user): ?array
    {
        $event = Event::find($eventId);
        if (! $event || ! $event->rsvp || $event->isCancelled() || ! app(EventService::class)->mayRespond($event, $user)) {
            return null;
        }
        $response = Response::where('event_id', $event->id)->where('user_id', $user->id)->first();

        return match (true) {
            $response?->status !== null => ['label' => 'Deine Rückmeldung: '.$response->label().($response->guardian_status ? ' (Eltern)' : ''), 'open' => false],
            $event->acceptsResponses() => ['label' => 'Bitte Rückmeldung geben', 'open' => true],
            default => ['label' => 'Rückmeldung geschlossen', 'open' => false],
        };
    }

    /**
     * Who answered what to one Termin with Rückmeldung (RsvpRegistry::responses); null without Rückmeldung or
     * when cancelled. Names in alphabetical order; open = the audience without an answer.
     *
     * @return ?array{yes: list<array{name: string, comment: ?string, parents: bool, own: ?string}>, maybe: list<array{name: string, comment: ?string, parents: bool, own: ?string}>, no: list<array{name: string, comment: ?string, parents: bool, own: ?string}>, open: list<string>}
     */
    public static function responses(int $eventId): ?array
    {
        $event = Event::find($eventId);
        if (! $event || ! $event->rsvp || $event->isCancelled()) {
            return null;
        }
        $summary = app(EventService::class)->summary($event);
        $name = fn (Response $r) => $r->user instanceof User ? $r->user->name : '';
        $rows = fn (Collection $responses) => $responses->sortBy($name)->map(fn (Response $r) => [
            'name' => $name($r),
            'comment' => $r->comment,
            'parents' => $r->guardian_status !== null,
            'own' => $r->mismatch() ? Response::labelOf($r->own_status) : null,
        ])->values()->all();

        return [
            'yes' => $rows($summary['yes']),
            'maybe' => $rows($summary['maybe']),
            'no' => $rows($summary['no']),
            'open' => $summary['open']->pluck('name')->sort()->values()->all(),
        ];
    }
}
