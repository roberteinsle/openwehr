<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Entries of other modules in a Kamerad's Kalender that are no Termin of their own and depend on the
 * Kamerad – e.g. an Anmeldung with its state ("Von deinen Eltern angemeldet", "Noch nicht angemeldet").
 * The module keeps the data and decides who sees what; the Kalender only shows the entries on their
 * days and links to the module. Entries of switched-off modules are left out.
 */
class CalendarRegistry
{
    /** @var array<string, array{module: string, entries: callable}> */
    private array $sources = [];

    /**
     * $entries(User $user, Carbon $from, Carbon $until) returns rows with title, starts_on, ends_on (Carbon dates,
     * Europe/Berlin calendar days, ends_on inclusive or null for one day), time (?string "18:00"), url, status
     * (the Kamerad's state as text), label (?string, the kind, e.g. "Anmeldung") and open (the Kamerad still has something to do); $until is exclusive.
     *
     * @param  callable(User, Carbon, Carbon): iterable<array<string, mixed>>  $entries
     */
    public function register(string $key, string $module, callable $entries): void
    {
        $this->sources[$key] = compact('module', 'entries');
    }

    /**
     * The entries for the user in the period, by start; a failing source is reported and skipped.
     *
     * @return Collection<int, array{title: string, starts_on: Carbon, ends_on: Carbon, time: ?string, url: string, status: string, label: ?string, open: bool, module: string}>
     */
    public function between(User $user, Carbon $from, Carbon $until): Collection
    {
        $modules = app(ModuleRegistry::class);
        $rows = collect();
        foreach ($this->sources as $source) {
            if (! $modules->isActive($source['module'])) {
                continue;
            }
            try {
                foreach (($source['entries'])($user, $from, $until) as $row) {
                    $start = Carbon::parse($row['starts_on']->toDateString(), 'Europe/Berlin');
                    $end = Carbon::parse(($row['ends_on'] ?? $row['starts_on'])->toDateString(), 'Europe/Berlin');
                    if ($start->lt($until) && $end->gte($from->copy()->startOfDay())) {
                        $rows->push([...$row, 'starts_on' => $start, 'ends_on' => $end->max($start), 'time' => $row['time'] ?? null, 'label' => $row['label'] ?? null, 'module' => $source['module']]);
                    }
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $rows->sortBy(fn ($row) => [$row['starts_on']->toDateString(), $row['time'] ?? '', $row['title']])->values();
    }

    /**
     * The entries grouped by day (Y-m-d); an entry over several days is on each of them.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function byDay(User $user, Carbon $from, Carbon $until): array
    {
        $days = [];
        foreach ($this->between($user, $from, $until) as $row) {
            for ($day = $row['starts_on']->copy()->max($from->copy()->startOfDay()); $day->lte($row['ends_on']) && $day->lt($until); $day->addDay()) {
                $days[$day->toDateString()][] = $row;
            }
        }

        return $days;
    }
}
