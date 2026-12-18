<?php

namespace Modules\Kalender\src\Support;

use App\Models\User;
use App\Support\Audience as CoreAudience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Who an event or a Terminabfrage is for, resolved by the core App\Support\Audience for the Kalender:
 * members of its Abteilungen, Kameraden with one of its Funktionen and the ones invited by name; everyone with
 * access to the Kalender when none is set; Termine can ask for a Qualifikation (only its holders, App\Support\Audience). Events can also be for the parents of Abteilungen (parentGroups),
 * who are guardians and resolved by EventService::parentAudience().
 */
class Audience
{
    /** Termine of these types also reach the guests of an Abteilung (Jugendliche who join its Übungsdienste, User::guestGroups) */
    public const GUEST_TYPES = ['uebung'];

    /** The Kameraden with access to the Kalender; with an event type of GUEST_TYPES also the guests of its Abteilungen */
    public static function users(Collection $groupIds, Collection $functionIds, Collection $userIds, ?string $type = null, bool $parentsSet = false, ?array $qualifications = null): EloquentCollection
    {
        $guests = $type !== null && in_array($type, self::GUEST_TYPES, true);

        return CoreAudience::users('kalender', $groupIds, $functionIds, $userIds, $guests, $parentsSet, $qualifications);
    }

    /**
     * Restricts a query of events or polls to those meant for the Kamerad; $events: Übungen of guest Abteilungen too,
     * not the ones only for parents, and only with a Qualifikation they need (kal_events.qualifications)
     */
    public static function scope(Builder $query, User $user, bool $events = false): Builder
    {
        return CoreAudience::scope($query, $user, $events ? self::GUEST_TYPES : [], parents: $events, qualifications: $events);
    }
}
