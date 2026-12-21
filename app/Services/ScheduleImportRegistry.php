<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Where a row of an imported Dienstplan can go besides a Kalender Termin – e.g. the Übungsdienstplaner.
 * The Kalender import (Kalender\…\ScheduleImportService) only knows these targets by key; the module
 * behind a target creates, finds and removes its own records, so the Kalender never reads its tables.
 * While the module is off, its target is neither offered nor used.
 */
class ScheduleImportRegistry
{
    /** @var array<string, array{module: string, label: string, available: callable, exists: callable, create: callable, remove: callable, url: ?callable}> */
    private array $targets = [];

    /**
     * $available(User) says whether the user may import into the target; $exists(Carbon $day, ?string $time)
     * returns a short note when something is already planned that day (null otherwise); $create(User $by,
     * array $row: date, end_date, start, end, title, details, location, place_id, dress_code_ids, group_ids,
     * function_ids, organizer) creates the record without telling anyone and returns its id (a ValidationException
     * explains a refusal); $remove(User $by, int $id) takes back an imported record and returns false when
     * it was kept because someone has worked on it. $url(User) points to where the records are announced.
     *
     * @param  callable(User): bool  $available
     * @param  callable(Carbon, ?string): ?string  $exists
     * @param  callable(User, array<string, mixed>): int  $create
     * @param  callable(User, int): bool  $remove
     * @param  (callable(User): ?string)|null  $url
     */
    public function register(string $key, string $module, string $label, callable $available, callable $exists, callable $create, callable $remove, ?callable $url = null): void
    {
        $this->targets[$key] = compact('module', 'label', 'available', 'exists', 'create', 'remove', 'url');
    }

    /** @return array<string, string> key => label of the targets the user may import into now */
    public function targets(User $user): array
    {
        $out = [];
        foreach ($this->targets as $key => $target) {
            if ($this->usable($key)) {
                try {
                    if (($target['available'])($user)) {
                        $out[$key] = $target['label'];
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return $out;
    }

    public function has(string $key): bool
    {
        return isset($this->targets[$key]);
    }

    public function label(string $key): ?string
    {
        return $this->targets[$key]['label'] ?? null;
    }

    public function exists(string $key, Carbon $day, ?string $time): ?string
    {
        return $this->usable($key) ? ($this->targets[$key]['exists'])($day, $time) : null;
    }

    /** @param  array<string, mixed>  $row */
    public function create(string $key, User $by, array $row): int
    {
        abort_unless($this->usable($key), 404);

        return (int) ($this->targets[$key]['create'])($by, $row);
    }

    public function remove(string $key, User $by, int $id): bool
    {
        return $this->usable($key) && ($this->targets[$key]['remove'])($by, $id);
    }

    public function url(string $key, User $user): ?string
    {
        return $this->usable($key) && $this->targets[$key]['url'] ? ($this->targets[$key]['url'])($user) : null;
    }

    private function usable(string $key): bool
    {
        return isset($this->targets[$key]) && app(ModuleRegistry::class)->isActive($this->targets[$key]['module']);
    }
}
