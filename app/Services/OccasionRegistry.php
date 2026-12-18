<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Anlässe (occasions) that something else can refer to – e.g. an Aufgabe for the Zeltlager: a Kalender
 * Termin or an Anmeldung. The providing module keeps the data and decides what the user may pick; the
 * referring module stores only the reference ("kalender:12") and a title as it was, so it never reads
 * another module's tables. While the providing module is off, nothing is offered or found.
 */
class OccasionRegistry
{
    /** @var array<string, array{label: string, options: callable, find: callable}> */
    private array $providers = [];

    /**
     * $options(User $user) returns the upcoming Anlässe the user may pick, rows with id (int), title,
     * starts_on (?Carbon, Europe/Berlin day) and url (?string); $find(int $id) returns that row or null.
     *
     * @param  callable(User): iterable<array<string, mixed>>  $options
     * @param  callable(int): ?array<string, mixed>  $find
     */
    public function provide(string $module, string $label, callable $options, callable $find): void
    {
        $this->providers[$module] = compact('label', 'options', 'find');
    }

    /**
     * What the user may pick, by provider and start; a failing provider is reported and skipped.
     *
     * @return Collection<int, array{ref: string, title: string, label: string, kind: string, starts_on: ?Carbon, url: ?string}>
     */
    public function options(User $user): Collection
    {
        $modules = app(ModuleRegistry::class);
        $rows = collect();
        foreach ($this->providers as $module => $provider) {
            if (! $modules->isActive($module)) {
                continue;
            }
            try {
                foreach (($provider['options'])($user) as $row) {
                    $rows->push($this->row($module, $provider['label'], $row));
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $rows->sortBy(fn ($row) => [$row['starts_on']?->toDateString() ?? '9999', $row['title']])->values();
    }

    /**
     * The Anlass behind a reference, or null when it is gone, malformed or its module is off.
     *
     * @return ?array{ref: string, title: string, label: string, kind: string, starts_on: ?Carbon, url: ?string}
     */
    public function find(?string $ref): ?array
    {
        if (! $ref || ! preg_match('/^([a-z_]+):(\d{1,18})$/', $ref, $m) || ! isset($this->providers[$m[1]]) || ! app(ModuleRegistry::class)->isActive($m[1])) {
            return null;
        }
        try {
            $row = ($this->providers[$m[1]]['find'])((int) $m[2]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return $row ? $this->row($m[1], $this->providers[$m[1]]['label'], $row) : null;
    }

    /** @param  array<string, mixed>  $row */
    private function row(string $module, string $kind, array $row): array
    {
        $start = isset($row['starts_on']) && $row['starts_on'] ? Carbon::parse($row['starts_on']->toDateString(), 'Europe/Berlin') : null;
        $title = mb_substr((string) $row['title'], 0, 150);

        return [
            'ref' => $module.':'.(int) $row['id'],
            'title' => $title,
            // "Zeltlager (Anmeldung, 12.07.2027)" – what a select and a stored title show
            'label' => $title.' ('.$kind.($start ? ', '.$start->format('d.m.Y') : '').')',
            'kind' => $kind,
            'starts_on' => $start,
            'url' => $row['url'] ?? null,
        ];
    }
}
