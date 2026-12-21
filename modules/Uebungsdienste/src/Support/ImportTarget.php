<?php

namespace Modules\Uebungsdienste\src\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Uebungsdienste\src\Models\Service;
use Modules\Uebungsdienste\src\Services\ServicePlan;

/**
 * The Übungsdienstplaner as target of the Kalender's Dienstplan import (core ScheduleImportRegistry).
 * Imported Dienste are created without "informieren", so they stay "noch nicht angekündigt" until the
 * planner sends the collected announcement.
 */
class ImportTarget
{
    public static function available(User $user): bool
    {
        return ServicePlan::canPlan($user);
    }

    /** "Übungsdienst am Tag schon geplant (19:00)" when there is one that day */
    public static function exists(Carbon $day, ?string $time): ?string
    {
        $sameDay = Service::whereDate('date', $day->toDateString())->get(['id', 'starts_at']);
        $service = $sameDay->firstWhere('starts_at', $time) ?? $sameDay->first();
        if (! $service) {
            return null;
        }

        return 'Übungsdienst am Tag schon geplant'.($service->starts_at && $service->starts_at !== $time ? ' ('.$service->starts_at.' Uhr)' : '');
    }

    /**
     * @param  array{date: string, end_date?: ?string, start: ?string, end: ?string, details?: ?string, location: ?string, place_id: ?int, dress_code_ids: list<int>, group_ids: list<int>, function_ids: list<int>, organizer: ?string}  $row
     */
    public static function create(User $by, array $row): int
    {
        $options = ServicePlan::ownerOptions($by);
        // The Abteilung the Dienst belongs to: the only target Abteilung, else the whole Wehr, else the first
        // Abteilung of the planner's that is among the targets
        $groups = $row['group_ids'];
        $owner = match (true) {
            count($groups) === 1 && array_key_exists($groups[0], $options) => $groups[0],
            array_key_exists('', $options) => null,
            default => collect($groups)->first(fn (int $id) => array_key_exists($id, $options))
                ?? throw ValidationException::withMessages(['date' => 'Für diese Zielgruppe planst du keine Übungsdienste.']),
        };

        return app(ServicePlan::class)->add($by, $row['date'], $row['start'], $row['location'], [
            'ends_at' => $row['start'] ? $row['end'] : null,
            'place_id' => $row['place_id'],
            'dress_code_ids' => $row['dress_code_ids'],
            'group_ids' => $groups,
            'function_ids' => $row['function_ids'],
            'owner_group_id' => $owner,
            'organizer' => $row['organizer'],
            // Further lines of the plan's cell ("Ausarbeitung vom Jugendausschuss") as Hinweise für Teilnehmer
            ...(filled($row['details'] ?? null) ? ['hints' => $row['details']] : []),
            'notify' => false,
        ])->id;
    }

    /** Only Dienste nobody has planned further: still to come, no topic, nobody responsible */
    public static function remove(User $by, int $id): bool
    {
        $service = Service::find($id);
        if (! $service) {
            return true;
        }
        if ($service->date->lt(ServicePlan::today()) || filled($service->topic) || $service->responsible()->exists() || ! ServicePlan::mayEdit($by, $service)) {
            return false;
        }
        app(ServicePlan::class)->delete($by, $service);

        return true;
    }
}
