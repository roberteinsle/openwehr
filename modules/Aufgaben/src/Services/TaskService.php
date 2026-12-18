<?php

namespace Modules\Aufgaben\src\Services;

use App\Models\MemberFunction;
use App\Models\User;
use App\Services\OccasionRegistry;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Aufgaben\src\Models\Task;
use Modules\Aufgaben\src\Notifications\TaskAssignedNotification;
use Modules\Aufgaben\src\Notifications\TaskDoneNotification;
use Modules\Aufgaben\src\Notifications\TaskReminderNotification;
use Throwable;

/**
 * Aufgaben: Aufgabenverteiler (and admins) hand out tasks with a due date to one or more Kameraden,
 * optionally for an Anlass; the assigned Kameraden are told (bell, push, mail), reminded before the
 * due date and once when it has passed, and each reports "Erledigt" for their part with an optional note,
 * which tells the creator – and, once all are done, the Vorstand or the Jugendwarte. Every change goes through here.
 */
class TaskService
{
    public const MODULE = 'aufgaben';

    public const ROLE = 'aufgabenverteiler';

    /** The reminder goes out this many days before the due date */
    public const REMIND_DAYS = 2;

    public static function today(): Carbon
    {
        return Carbon::parse(now('Europe/Berlin')->toDateString());
    }

    public static function canDistribute(User $user): bool
    {
        return $user->is_active && $user->canUseModule(self::MODULE) && ($user->is_admin || $user->hasModuleRole(self::MODULE, self::ROLE));
    }

    /** Aufgabenverteiler see every task, everyone else the tasks assigned to them */
    public static function mayView(User $user, Task $task): bool
    {
        return $user->is_active && (self::canDistribute($user) || $task->isAssigned($user));
    }

    /**
     * Active Kameraden who can use the module, by name
     *
     * @return EloquentCollection<int, User>
     */
    public function assignable(): EloquentCollection
    {
        return User::active()->orderBy('name')->get()->filter(fn (User $u) => $u->canUseModule(self::MODULE))->values();
    }

    /**
     * The tasks where the Kamerad's part is open, the next due first
     *
     * @return EloquentCollection<int, Task>
     */
    public function openFor(User $user): EloquentCollection
    {
        return Task::openFor($user)->with('assignees')->orderBy('due_on')->orderBy('id')->get();
    }

    // ─── changes ─────────────────────────────────────────────────────────────

    /**
     * Creates or changes a task; newly assigned Kameraden are told. $data: title, description, due_on (Y-m-d),
     * user_ids (list), occasion (a reference from OccasionRegistry::options for $by, or '' for none).
     */
    public function save(User $by, ?Task $task, array $data): Task
    {
        $this->assertDistributor($by);
        $errors = [];
        $fail = function (string $field, string $message) use (&$errors) {
            $errors[$field] = $message;
        };

        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 150) {
            $fail('title', 'Bitte beschreiben, was zu tun ist (höchstens 150 Zeichen).');
        }
        $description = trim((string) ($data['description'] ?? ''));
        if (mb_strlen($description) > 2000) {
            $fail('description', 'Die Beschreibung darf höchstens 2000 Zeichen haben.');
        }
        $due = is_string($data['due_on'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['due_on'])
            ? rescue(fn () => Carbon::createFromFormat('!Y-m-d', $data['due_on']), null, false) : null;
        if (! $due || ($due->lt(self::today()) && (! $task || ! $due->isSameDay($task->due_on)))) {
            $fail('due_on', 'Bitte ein Fälligkeitsdatum ab heute wählen.');
        }

        $assignable = $this->assignable()->keyBy('id');
        $userIds = collect($data['user_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        if ($userIds->isEmpty() || $userIds->contains(fn ($id) => ! $assignable->has($id))) {
            $fail('user_ids', 'Bitte mindestens einen aktiven Kameraden zuweisen.');
        }

        $occasion = (string) ($data['occasion'] ?? '');
        $occasionTitle = null;
        if ($occasion !== '' && $occasion !== $task?->occasion) {
            $picked = app(OccasionRegistry::class)->options($by)->firstWhere('ref', $occasion);
            if (! $picked) {
                $fail('occasion', 'Diesen Anlass gibt es nicht (mehr).');
            }
            $occasionTitle = $picked['label'] ?? null;
        } elseif ($occasion !== '') {
            $occasionTitle = app(OccasionRegistry::class)->find($occasion)['label'] ?? $task->occasion_title;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $isNew = ! $task;
        [$task, $added] = DB::transaction(function () use ($task, $by, $title, $description, $due, $occasion, $occasionTitle, $userIds) {
            $task ??= new Task(['created_by' => $by->id]);
            $task->fill(['title' => $title, 'description' => $description !== '' ? $description : null, 'due_on' => $due,
                'occasion' => $occasion !== '' ? $occasion : null, 'occasion_title' => $occasion !== '' ? mb_substr((string) $occasionTitle, 0, 200) : null])->save();
            $before = $task->assignees()->pluck('users.id');
            $task->assignees()->sync($userIds->all());

            return [$task, $userIds->diff($before)->values()];
        });

        // The assignment mail already says when it is due: no second mail right after
        if ($isNew && $task->due_on->lte(self::today()->addDays(self::REMIND_DAYS))) {
            $task->forceFill(['reminded_before_at' => now()])->save();
        }

        $task->load('assignees');
        $this->notify($task->assignees->whereIn('id', $added)->where('id', '!=', $by->id), new TaskAssignedNotification($task, $by));

        return $task;
    }

    /**
     * "Erledigt": an assigned Kamerad reports their own part (the task is done once all parts are), an
     * Aufgabenverteiler who is not assigned – or passes $all – closes the whole task. The creator hears of every
     * part; once the task is done, also the Vorstand, or for tasks of the Jugendfeuerwehr its Jugendwarte.
     */
    public function complete(User $by, Task $task, ?string $note = null, bool $all = false): Task
    {
        if (! self::mayView($by, $task)) {
            throw ValidationException::withMessages(['task' => 'Diese Aufgabe ist dir nicht zugewiesen.']);
        }
        $note = trim((string) $note);
        if (mb_strlen($note) > 500) {
            throw ValidationException::withMessages(['note' => 'Die Notiz darf höchstens 500 Zeichen haben.']);
        }
        $note = $note !== '' ? $note : null;
        $own = $task->isAssigned($by) && ! $all;
        if (! $own && ! self::canDistribute($by)) {
            throw ValidationException::withMessages(['task' => 'Nur Aufgabenverteiler schließen eine Aufgabe für alle.']);
        }

        // Each step is claimed atomically: of two taps at once only the first counts and tells anyone
        $finished = DB::transaction(function () use ($task, $by, $note, $own) {
            if ($own) {
                $claimed = DB::table('au_task_user')->where('task_id', $task->id)->where('user_id', $by->id)->whereNull('done_at')
                    ->whereExists(fn ($q) => $q->from('au_tasks')->whereColumn('au_tasks.id', 'au_task_user.task_id')->whereNull('au_tasks.done_at'))
                    ->update(['done_at' => now(), 'done_note' => $note, 'updated_at' => now()]);
                if (! $claimed) {
                    throw ValidationException::withMessages(['task' => 'Du hast deinen Teil schon als erledigt gemeldet.']);
                }
                $finished = Task::whereKey($task->id)->whereNull('done_at')
                    ->whereNotExists(fn ($q) => $q->from('au_task_user')->whereColumn('au_task_user.task_id', 'au_tasks.id')->whereNull('au_task_user.done_at'))
                    ->update(['done_at' => now(), 'done_by' => $by->id, 'done_note' => $note, 'updated_at' => now()]);

                return (bool) $finished;
            }
            if (! Task::whereKey($task->id)->whereNull('done_at')->update(['done_at' => now(), 'done_by' => $by->id, 'done_note' => $note, 'updated_at' => now()])) {
                throw ValidationException::withMessages(['task' => 'Die Aufgabe ist schon erledigt.']);
            }

            return true;
        });

        $task = Task::with(['assignees.groups', 'creator', 'doneBy'])->findOrFail($task->id);
        $recipients = collect([$task->creator])->filter(fn (?User $u) => $u && $u->is_active);
        if ($finished) {
            $recipients = $recipients->concat($this->overseers($task));
        }
        $this->notify($recipients->unique('id')->where('id', '!=', $by->id), new TaskDoneNotification($task, $by, $note, $finished));

        return $task;
    }

    /**
     * Who hears that a task is done besides its creator: for a task with assignees in a Jugendabteilung the
     * Jugendwarte of that Abteilung, otherwise (or without such Jugendwarte) the Vorstand.
     *
     * @return EloquentCollection<int, User>
     */
    public function overseers(Task $task): EloquentCollection
    {
        $youth = $task->assignees->flatMap(fn (User $u) => $u->groups->where('is_youth', true)->pluck('id'))->unique()->values();
        if ($youth->isNotEmpty() && ($ids = MemberFunction::idsNamedLike(MemberFunction::JUGENDWART_PATTERNS)) !== []) {
            $wardens = User::active()->whereHas('functions', fn ($q) => $q->whereIn('member_functions.id', $ids))
                ->whereHas('groups', fn ($q) => $q->whereIn('groups.id', $youth))->get();
            if ($wardens->isNotEmpty()) {
                return $wardens;
            }
        }
        $ids = MemberFunction::vorstandIds();

        return $ids === [] ? new EloquentCollection : User::active()->whereHas('functions', fn ($q) => $q->whereIn('member_functions.id', $ids))->get();
    }

    /** Back to open for everyone, e.g. when "Erledigt" was tapped too early */
    public function reopen(User $by, Task $task): Task
    {
        $this->assertDistributor($by);
        DB::transaction(function () use ($task) {
            $task->forceFill(['done_at' => null, 'done_by' => null, 'done_note' => null])->save();
            DB::table('au_task_user')->where('task_id', $task->id)->update(['done_at' => null, 'done_note' => null, 'updated_at' => now()]);
        });

        return $task;
    }

    public function delete(User $by, Task $task): void
    {
        $this->assertDistributor($by);
        $task->delete();
    }

    // ─── reminders ───────────────────────────────────────────────────────────

    /**
     * Reminds the assigned Kameraden whose part of an open task is still open: once REMIND_DAYS before the due date and once the day after
     * it has passed. Each reminder is claimed with an atomic update first, so a second run sends nothing.
     */
    public function remind(): int
    {
        $today = self::today();
        $sent = 0;

        $overdue = Task::open()->whereNull('reminded_overdue_at')->where('due_on', '<', $today->toDateString())->pluck('id');
        foreach ($overdue as $id) {
            if (Task::whereKey($id)->whereNull('done_at')->whereNull('reminded_overdue_at')->update(['reminded_overdue_at' => now(), 'reminded_before_at' => DB::raw('coalesce(reminded_before_at, now())')])) {
                $task = Task::with('assignees')->find($id);
                $this->notify($task->openAssignees()->where('is_active', true), new TaskReminderNotification($task, overdue: true));
                $sent++;
            }
        }

        $soon = Task::open()->whereNull('reminded_before_at')->whereBetween('due_on', [$today->toDateString(), $today->copy()->addDays(self::REMIND_DAYS)->toDateString()])->pluck('id');
        foreach ($soon as $id) {
            if (Task::whereKey($id)->whereNull('done_at')->whereNull('reminded_before_at')->update(['reminded_before_at' => now()])) {
                $task = Task::with('assignees')->find($id);
                $this->notify($task->openAssignees()->where('is_active', true), new TaskReminderNotification($task, overdue: false));
                $sent++;
            }
        }

        return $sent;
    }

    // ─── helpers ─────────────────────────────────────────────────────────────

    private function assertDistributor(User $user): void
    {
        if (! self::canDistribute($user)) {
            throw ValidationException::withMessages(['task' => 'Nur Aufgabenverteiler dürfen Aufgaben anlegen und ändern.']);
        }
    }

    /** Mail failures are reported, never thrown: the task stays as it is */
    private function notify(Collection $users, Notification $notification): void
    {
        foreach ($users as $user) {
            try {
                $user->notify($notification);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
