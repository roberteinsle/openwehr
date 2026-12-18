<?php

namespace Modules\Aufgaben\src\Models;

use App\Models\User;
use App\Services\OccasionRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Aufgaben\src\Services\TaskService;

/**
 * An Aufgabe: what, until when, for whom, optionally for an Anlass. Each assigned Kamerad reports their part
 * done (pivot done_at/done_note); the task itself is done once all have, or an Aufgabenverteiler closes it.
 *
 * @property int $id
 * @property string $title
 * @property ?string $description
 * @property Carbon $due_on
 * @property ?string $occasion
 * @property ?string $occasion_title
 * @property ?int $created_by
 * @property ?Carbon $done_at
 * @property ?int $done_by
 * @property ?string $done_note
 */
class Task extends Model
{
    protected $table = 'au_tasks';

    protected $fillable = ['title', 'description', 'due_on', 'occasion', 'occasion_title', 'created_by'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime', 'reminded_before_at' => 'datetime', 'reminded_overdue_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // A new due date asks again: the reminders follow it
        static::updating(function (Task $task) {
            if ($task->isDirty('due_on')) {
                $task->forceFill(['reminded_before_at' => null, 'reminded_overdue_at' => null]);
            }
        });
    }

    /** @return BelongsToMany<User, $this, TaskAssignee, 'pivot'> */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'au_task_user')->using(TaskAssignee::class)->withPivot(['done_at', 'done_note'])->withTimestamps()->orderBy('name');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    /** @param  Builder<Task>  $query */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('done_at');
    }

    /**
     * Tasks where this Kamerad's own part is still open
     *
     * @param  Builder<Task>  $query
     */
    public function scopeOpenFor(Builder $query, User $user): Builder
    {
        return $query->whereNull('done_at')->whereHas('assignees', fn ($q) => $q->where('users.id', $user->id)->whereNull('au_task_user.done_at'));
    }

    /** @param  Builder<Task>  $query */
    public function scopeAssignedTo(Builder $query, User $user): Builder
    {
        return $query->whereHas('assignees', fn ($q) => $q->where('users.id', $user->id));
    }

    public function isDone(): bool
    {
        return $this->done_at !== null;
    }

    public function isOverdue(): bool
    {
        return ! $this->isDone() && $this->due_on->lt(TaskService::today());
    }

    /** Due today or within the next two days, not done */
    public function isDueSoon(): bool
    {
        return ! $this->isDone() && ! $this->isOverdue() && $this->due_on->lte(TaskService::today()->addDays(TaskService::REMIND_DAYS));
    }

    /** "Offen", "Überfällig", "Erledigt" */
    public function stateLabel(): string
    {
        return match (true) {
            $this->isDone() => 'Erledigt',
            $this->isOverdue() => 'Überfällig',
            default => 'Offen',
        };
    }

    /**
     * The Anlass with a link while its module can still name it, else the title it had when picked.
     *
     * @return ?array{label: string, url: ?string}
     */
    public function occasionInfo(): ?array
    {
        if (! $this->occasion) {
            return null;
        }
        $found = app(OccasionRegistry::class)->find($this->occasion);

        return $found ? ['label' => $found['label'], 'url' => $found['url']] : ['label' => (string) $this->occasion_title, 'url' => null];
    }

    public function isAssigned(User $user): bool
    {
        return $this->assignees->contains('id', $user->id);
    }

    /** This Kamerad's part is done (or the whole task) */
    public function isDoneBy(User $user): bool
    {
        return $this->isDone() || self::part($this->assignees->firstWhere('id', $user->id))?->done_at !== null;
    }

    /** The assignment row of a Kamerad loaded through assignees() */
    public static function part(?User $user): ?TaskAssignee
    {
        $pivot = $user?->getRelationValue('pivot');

        return $pivot instanceof TaskAssignee ? $pivot : null;
    }

    /** The assignees whose part is still open (none once the task is done) */
    public function openAssignees(): Collection
    {
        return $this->isDone() ? collect() : $this->assignees->filter(fn (User $u) => self::part($u)?->done_at === null)->values();
    }

    /** "2 von 3 erledigt" while more than one is assigned */
    public function progressLabel(): ?string
    {
        $total = $this->assignees->count();

        return $total > 1 ? ($total - $this->openAssignees()->count()).' von '.$total.' erledigt' : null;
    }
}
