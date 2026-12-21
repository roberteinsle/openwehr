<?php

namespace Modules\Kalender\src\Services;

use App\Models\Guardian;
use App\Models\User;
use App\Services\MagicLinkService;
use App\Support\Audience as CoreAudience;
use App\Support\Csv;
use App\Support\Terms;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\ParentResponse;
use Modules\Kalender\src\Models\Response;
use Modules\Kalender\src\Notifications\EventCancelledNotification;
use Modules\Kalender\src\Notifications\EventChangedNotification;
use Modules\Kalender\src\Notifications\EventCreatedNotification;
use Modules\Kalender\src\Notifications\GuardianCopyNotification;
use Modules\Kalender\src\Notifications\ParentEventNotification;
use Modules\Kalender\src\Notifications\RsvpReminderNotification;
use Modules\Kalender\src\Support\Audience;
use Throwable;

/** Creating, changing and cancelling events, repetitions, audience and Rückmeldungen */
class EventService
{
    public const MAX_OCCURRENCES = 104;

    public const REPEATS = ['weekly' => 'Jede Woche', 'biweekly' => 'Alle 2 Wochen', 'monthly' => 'Jeden Monat'];

    /**
     * @param  array{title: string, type: string, starts_at: Carbon, ends_at: Carbon, all_day?: bool, location?: ?string, description?: ?string, rsvp?: bool, rsvp_deadline?: ?Carbon}  $data
     * @param  int[]  $groupIds  audience; empty = everyone
     * @param  array{freq: string, until: Carbon}|null  $repeat
     * @param  int[]  $userIds  Kameraden invited individually
     * @param  int[]  $functionIds  Funktionen of the target group
     * @param  int[]  $parentGroupIds  "Eltern der Abteilung": the parents of these Abteilungen
     * @return Collection<int, Event> the created events in order
     */
    public function create(array $data, array $groupIds, ?User $by, ?array $repeat = null, bool $notify = false, array $userIds = [], array $functionIds = [], array $parentGroupIds = []): Collection
    {
        $this->assertTimes($data['starts_at'], $data['ends_at']);
        $occurrences = $this->occurrences($data['starts_at'], $repeat);
        $seriesId = count($occurrences) > 1 ? (string) Str::uuid() : null;
        $duration = $data['starts_at']->diffInSeconds($data['ends_at']);
        $deadlineBefore = isset($data['rsvp_deadline']) ? $data['rsvp_deadline']->diffInSeconds($data['starts_at'], false) : null;

        $events = DB::transaction(function () use ($data, $groupIds, $userIds, $functionIds, $parentGroupIds, $by, $occurrences, $seriesId, $duration, $deadlineBefore) {
            return collect($occurrences)->map(function (Carbon $start) use ($data, $groupIds, $userIds, $functionIds, $parentGroupIds, $by, $seriesId, $duration, $deadlineBefore) {
                $event = Event::create([
                    ...$data,
                    'starts_at' => $start->copy()->utc(),
                    'ends_at' => $start->copy()->addSeconds($duration)->utc(),
                    // The deadline keeps its distance to the start in every repetition
                    'rsvp_deadline' => $deadlineBefore !== null ? $start->copy()->subSeconds($deadlineBefore)->utc() : null,
                    'series_id' => $seriesId,
                    'created_by' => $by?->id,
                ]);
                $event->groups()->sync($groupIds);
                $event->invitees()->sync($userIds);
                $event->functions()->sync($functionIds);
                $event->parentGroups()->sync($parentGroupIds);
                // Who puts the Termin in takes part: already zugesagt (can be changed like any answer)
                if (($data['rsvp'] ?? false) && $by) {
                    Response::create(['event_id' => $event->id, 'user_id' => $by->id, 'status' => 'yes', 'set_by' => $by->id]);
                }

                return $event;
            });
        });

        if ($notify) {
            $this->announce($events->first(), $by, $events->count());
        }

        return $events;
    }

    /** Mails the target group about a new event (or series), and the parents when it is for them */
    public function announce(Event $event, ?User $by, int $count = 1): void
    {
        $notification = new EventCreatedNotification($event, $count);
        $this->notify($this->audience($event)->reject(fn (User $u) => $by && $u->is($by)), $notification, $event);
        $this->notifyParents($this->parentAudience($event), $notification, $event);
    }

    /**
     * Saves changes to one event. With $following, title, type, place, description, Rückmeldung and
     * audience also go to the later events of the same repetition; times only change for this one.
     */
    public function update(Event $event, array $data, array $groupIds, bool $following = false, array $userIds = [], ?array $functionIds = null, ?User $by = null, bool $notify = false, ?array $parentGroupIds = null): void
    {
        $this->assertTimes($data['starts_at'], $data['ends_at']);
        // Callers that don't know Funktionen or parents keep the ones set
        $functionIds ??= $event->functions()->pluck('member_functions.id')->all();
        $parentGroupIds ??= $event->parentGroups()->pluck('groups.id')->all();
        [$oldTime, $oldLocation] = [$event->timeLabel(), (string) $event->location];

        DB::transaction(function () use ($event, $data, $groupIds, $userIds, $functionIds, $parentGroupIds, $following) {
            $event->update([...$data, 'starts_at' => $data['starts_at']->copy()->utc(), 'ends_at' => $data['ends_at']->copy()->utc()]);
            $event->groups()->sync($groupIds);
            $event->invitees()->sync($userIds);
            $event->functions()->sync($functionIds);
            $event->parentGroups()->sync($parentGroupIds);

            if ($following && $event->series_id) {
                $shared = collect($data)->only(['title', 'type', 'location', 'place_id', 'dress_code_ids', 'description', 'rsvp', 'min_participants', 'is_public', 'qualifications'])->all();
                Event::where('series_id', $event->series_id)->where('starts_at', '>', $event->starts_at)->get()
                    ->each(function (Event $later) use ($shared, $groupIds, $userIds, $functionIds, $parentGroupIds) {
                        $later->update($shared);
                        $later->groups()->sync($groupIds);
                        $later->invitees()->sync($userIds);
                        $later->functions()->sync($functionIds);
                        $later->parentGroups()->sync($parentGroupIds);
                    });
            }
        });

        $this->tellChange($event->refresh(), $oldTime, $oldLocation, $by, $notify);
    }

    /** The fields the Sammeländerung can set on many Termine at once */
    public const BULK_FIELDS = ['title', 'type', 'place', 'organizer', 'dress_code_ids', 'groups', 'functions', 'qualifications', 'rsvp', 'is_public'];

    /**
     * Sammeländerung: sets only the given fields on every event, everything else (times, other fields,
     * invitees, parents) stays as it is. "place" carries place_id and location together. Each event goes
     * through update(), so a new Ort is told to those who said yes, like a single change.
     *
     * @param  iterable<Event>  $events
     * @param  array<string, mixed>  $changes  keys of BULK_FIELDS
     * @return int the number of events changed
     */
    public function bulkUpdate(iterable $events, array $changes, ?User $by = null, bool $notify = false): int
    {
        $changes = array_intersect_key($changes, array_flip(self::BULK_FIELDS));
        if ($changes === []) {
            return 0;
        }

        $data = collect($changes)->except(['place', 'groups', 'functions'])->all();
        if (array_key_exists('place', $changes)) {
            $data['place_id'] = $changes['place']['place_id'];
            $data['location'] = $changes['place']['location'];
        }
        if (($changes['rsvp'] ?? null) === false) {
            $data['rsvp_deadline'] = null;
        }

        $count = 0;
        foreach ($events as $event) {
            if ($event->isExternal()) {
                continue;
            }
            $this->update($event, [...$data, 'starts_at' => $event->starts_at, 'ends_at' => $event->ends_at],
                $changes['groups'] ?? $event->groups()->pluck('groups.id')->all(), false,
                $event->invitees()->pluck('users.id')->all(), $changes['functions'] ?? null, $by, $notify);
            $count++;
        }

        return $count;
    }

    /**
     * A new time or place goes to everyone who said yes or maybe; with "per E-Mail informieren" every
     * change goes to the whole target group. Past and cancelled events stay quiet.
     */
    private function tellChange(Event $event, string $oldTime, string $oldLocation, ?User $by, bool $everyone): void
    {
        $moved = $oldTime !== $event->timeLabel() || $oldLocation !== (string) $event->location;
        if ($event->isCancelled() || $event->ends_at->isPast() || (! $moved && ! $everyone)) {
            return;
        }

        $people = $everyone ? $this->audience($event) : $this->committed($event);
        $notification = new EventChangedNotification($event, $oldTime, $oldLocation);
        $this->notify($people->reject(fn (User $u) => $by && $u->is($by)), $notification, $event);
        $this->notifyParents($everyone ? $this->parentAudience($event) : $this->committedParents($event), $notification, $event);
    }

    /** The parents of the target who said yes or maybe */
    private function committedParents(Event $event): Collection
    {
        $hashes = $event->parentResponses()->whereIn('status', ['yes', 'maybe'])->pluck('parent_hash')->all();

        return $this->parentAudience($event)->filter(fn (Guardian $g) => in_array(CoreAudience::parentHash((string) $g->email), $hashes, true))->values();
    }

    /** Who said yes or maybe and is still invited */
    private function committed(Event $event): Collection
    {
        $audience = $this->audience($event)->pluck('id');

        return $event->responses()->whereIn('status', ['yes', 'maybe'])->with('user')->get()
            ->pluck('user')->filter()->filter(fn (User $u) => $audience->contains($u->id))->values();
    }

    /** The event stays visible as "abgesagt"; everyone who said yes or maybe is told */
    public function cancel(Event $event, ?User $by): void
    {
        $event->update(['cancelled_at' => now()]);

        $affected = $event->responses()->whereIn('status', ['yes', 'maybe'])->with('user')->get()
            ->pluck('user')->filter()->reject(fn (User $u) => $by && $u->is($by));
        $notification = new EventCancelledNotification($event);
        $this->notify($affected, $notification, $event);
        $this->notifyParents($this->committedParents($event), $notification, $event);
    }

    /** Takes place after all: everyone who had said yes or maybe hears it */
    public function reinstate(Event $event, ?User $by = null): void
    {
        $event->update(['cancelled_at' => null]);

        if (! $event->ends_at->isPast()) {
            $notification = new EventChangedNotification($event, reinstated: true);
            $this->notify($this->committed($event)->reject(fn (User $u) => $by && $u->is($by)), $notification, $event);
            $this->notifyParents($this->committedParents($event), $notification, $event);
        }
    }

    /** Deletes the event, or with $following also the later ones of the repetition */
    public function delete(Event $event, bool $following = false): void
    {
        DB::transaction(function () use ($event, $following) {
            if ($following && $event->series_id) {
                Event::where('series_id', $event->series_id)->where('starts_at', '>', $event->starts_at)->delete();
            }

            $event->delete();
        });
    }

    public function respond(Event $event, User $user, string $status, ?string $comment = null): Response
    {
        if (! array_key_exists($status, Response::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'Ungültige Rückmeldung.']);
        }

        if (! $event->acceptsResponses()) {
            throw ValidationException::withMessages(['status' => 'Für diesen Termin ist keine Rückmeldung (mehr) möglich.']);
        }

        if (! $this->mayRespond($event, $user)) {
            throw ValidationException::withMessages(['status' => 'Dieser Termin ist nicht für dich.']);
        }

        // The child's own answer; once the Erziehungsberechtigten answered, theirs counts
        $existing = Response::where(['event_id' => $event->id, 'user_id' => $user->id])->first();

        return Response::updateOrCreate(['event_id' => $event->id, 'user_id' => $user->id], [
            'own_status' => $status,
            'status' => $existing !== null && $existing->guardian_status !== null ? $existing->guardian_status : $status,
            'comment' => filled($comment) ? trim($comment) : null,
        ]);
    }

    /** The target group, who created the Termin and who is already on it (e.g. responsible for an Übungsdienst) answer */
    public function mayRespond(Event $event, User $user): bool
    {
        return $event->created_by === $user->id || $event->responses()->where('user_id', $user->id)->exists()
            || $this->audience($event)->contains('id', $user->id);
    }

    /** A Terminverwalter answers for someone (e.g. after a phone call), also after the deadline; null clears it */
    public function respondFor(Event $event, User $user, ?string $status, User $by): void
    {
        if ($status !== null && ! array_key_exists($status, Response::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'Ungültige Rückmeldung.']);
        }

        Response::updateOrCreate(['event_id' => $event->id, 'user_id' => $user->id], ['status' => $status, 'set_by' => $by->id]);
    }

    /** Who was actually there; also for Kameraden outside the audience who came along */
    public function setAttendance(Event $event, User $user, ?bool $attended, User $by): void
    {
        if (! $event->hasStarted()) {
            throw ValidationException::withMessages(['attended' => 'Die Anwesenheit lässt sich erst ab Beginn des Termins erfassen.']);
        }

        Response::updateOrCreate(['event_id' => $event->id, 'user_id' => $user->id], ['attended' => $attended, 'set_by' => $by->id]);

        // After "Anwesenheit abschließen" a change can be sent as Korrektur
        if ($event->attendance_closed_at) {
            $event->update(['attendance_changed_at' => now()]);
        }
    }

    /**
     * Active Kameraden with access to the module: the members of the event's Abteilungen, those
     * with one of its Funktionen and the individually invited ones; everyone if none is set. With Qualifikationen
     * only their holders today (the invited ones always).
     */
    public function audience(Event $event): EloquentCollection
    {
        return Audience::users($event->groups()->pluck('groups.id'), $event->functions()->pluck('member_functions.id'), $event->invitees()->pluck('users.id'), $event->type,
            parentsSet: $event->parentGroups()->exists(), qualifications: $event->qualifications);
    }

    /**
     * "Eltern der Abteilung": one guardian row per parent address of the active children (with Kalender access)
     * in the event's parent groups. They are no Kameraden and never count in the Kameraden figures.
     *
     * @return Collection<int, Guardian>
     */
    public function parentAudience(Event $event): Collection
    {
        return CoreAudience::parents($event->parentGroups()->pluck('groups.id'), 'kalender');
    }

    /** Whether the guardian (any row of the address) is one of the parents the event is for */
    public function mayRespondAsParent(Event $event, Guardian $guardian): bool
    {
        return CoreAudience::isParentIn($guardian, $event->parentGroups()->pluck('groups.id'), 'kalender');
    }

    /**
     * A parent answers for themselves (e.g. Elternabend), apart from any answer for the child. One answer per
     * address; same rules as for Kameraden: until the start.
     */
    public function respondAsParent(Event $event, Guardian $guardian, string $status, ?string $comment = null): ParentResponse
    {
        if (! array_key_exists($status, Response::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'Ungültige Rückmeldung.']);
        }
        if (! $event->acceptsResponses()) {
            throw ValidationException::withMessages(['status' => 'Für diesen Termin ist keine Rückmeldung (mehr) möglich.']);
        }
        if (! $this->mayRespondAsParent($event, $guardian)) {
            throw ValidationException::withMessages(['status' => 'Dieser Termin ist nicht für dich.']);
        }

        return ParentResponse::updateOrCreate(['event_id' => $event->id, 'parent_hash' => CoreAudience::parentHash((string) $guardian->email)], [
            'guardian_id' => $guardian->id,
            'name' => $guardian->name,
            'status' => $status,
            'comment' => filled($comment) ? mb_substr(trim((string) $comment), 0, 500) : null,
        ]);
    }

    /** The answer of the parent behind this guardian row (any row of the address) */
    public function parentResponseOf(Event $event, Guardian $guardian): ?ParentResponse
    {
        return $event->parentResponses()->where('parent_hash', CoreAudience::parentHash((string) $guardian->email))->first();
    }

    /**
     * The parents' own Rückmeldungen grouped, and who of them has not answered; null when the event is not for parents
     *
     * @return array{yes: Collection<int, ParentResponse>, maybe: Collection<int, ParentResponse>, no: Collection<int, ParentResponse>, open: Collection<int, Guardian>}|null
     */
    public function parentSummary(Event $event): ?array
    {
        if (! $event->parentGroups()->exists()) {
            return null;
        }
        $responses = $event->parentResponses()->orderBy('name')->get();
        $answered = $responses->pluck('parent_hash')->all();

        return [
            'yes' => $responses->where('status', 'yes')->values(),
            'maybe' => $responses->where('status', 'maybe')->values(),
            'no' => $responses->where('status', 'no')->values(),
            'open' => $this->parentAudience($event)->reject(fn (Guardian $g) => in_array(CoreAudience::parentHash((string) $g->email), $answered, true))->values(),
        ];
    }

    /** Rückmeldungen grouped, who of the audience has not answered yet, attendance and whether there are enough */
    public function summary(Event $event): array
    {
        $responses = $event->responses()->with('user')->get();
        $answered = $responses->whereNotNull('status')->pluck('user_id')->all();
        $yes = $responses->where('status', 'yes')->values();

        return [
            'yes' => $yes,
            'maybe' => $responses->where('status', 'maybe')->values(),
            'no' => $responses->where('status', 'no')->values(),
            'open' => $this->audience($event)->reject(fn (User $u) => in_array($u->id, $answered, true))->values(),
            'attended' => $responses->where('attended', true)->values(),
            'missing' => $event->min_participants ? max(0, $event->min_participants - $yes->count()) : 0,
        ];
    }

    /**
     * Reminds everyone who has not answered: two days before the deadline, or three days before the
     * start if there is none. Each event is claimed with an atomic update, so it happens once.
     */
    public function remindPending(): int
    {
        $sent = 0;

        $candidates = Event::where('rsvp', true)->whereNull('cancelled_at')->whereNull('reminder_sent_at')->whereNull('source_id')
            ->where('starts_at', '>', now())
            ->where(fn ($q) => $q
                ->where(fn ($d) => $d->whereNotNull('rsvp_deadline')->where('rsvp_deadline', '>', now())->where('rsvp_deadline', '<=', now()->addDays(2)))
                ->orWhere(fn ($d) => $d->whereNull('rsvp_deadline')->where('starts_at', '<=', now()->addDays(3))))
            ->pluck('id');

        foreach ($candidates as $id) {
            if (DB::table('kal_events')->where('id', $id)->whereNull('reminder_sent_at')->update(['reminder_sent_at' => now()]) !== 1) {
                continue;
            }

            $event = Event::find($id);
            $open = $this->summary($event)['open'];
            $notification = new RsvpReminderNotification($event);
            $this->notify($open, $notification, $event);
            $sent += $open->count();
            $openParents = $this->parentSummary($event)['open'] ?? collect();
            $this->notifyParents($openParents, $notification, $event);
            $sent += $openParents->count();
        }

        return $sent;
    }

    /** Place of an answer in participant lists: Zugesagt on top, then Vielleicht, offen (null), Abgesagt at the bottom */
    public static function listRank(?string $status): int
    {
        return match ($status) {
            'yes' => 0,
            'maybe' => 1,
            'no' => 3,
            default => 2,
        };
    }

    /**
     * Everyone of the target group and everyone who answered, for CSV and print: by answer
     * (listRank, the answer that counts, so the parents' one for children), then by name.
     *
     * @return Collection<int, array{user: User, groups: string, status: string, comment: string, own: string, guardian: string, mismatch: bool, attended: string}>
     */
    public function participantRows(Event $event): Collection
    {
        $responses = $event->responses()->get()->keyBy('user_id');
        /** @var Collection<int, User> $people */
        $people = $this->audience($event)->toBase()->concat(User::whereIn('id', $responses->keys())->get())->unique('id')->sortBy('name')->values();

        $rank = fn (User $user) => self::listRank($responses->get($user->id)?->status);
        $people = $people->sort(fn (User $a, User $b) => [$rank($a), mb_strtolower($a->name)] <=> [$rank($b), mb_strtolower($b->name)])->values();

        return $people->map(function (User $user) use ($responses) {
            $response = $responses->get($user->id);

            return [
                'user' => $user,
                'groups' => $user->groups()->pluck('name')->implode(', '),
                'status' => $response?->status ? $response->label() : 'offen',
                'comment' => $response?->comment ?? '',
                'own' => $response?->own_status ? Response::labelOf($response->own_status) : '',
                'guardian' => $response?->guardian_status ? Response::labelOf($response->guardian_status).' ('.$response->guardian_name.')'.($response->guardian_comment ? ' – '.$response->guardian_comment : '') : '',
                'mismatch' => (bool) $response?->mismatch(),
                'attended' => match ($response?->attended) {
                    true => 'ja', false => 'nein', default => ''
                },
            ];
        });
    }

    /**
     * The parents of the target and everyone of them who answered, for CSV and print. They stay a block
     * of their own after the Kameraden (they answer for themselves, not for a child), sorted like them.
     *
     * @return Collection<int, array{name: string, groups: string, status: string, comment: string}>
     */
    public function parentRows(Event $event): Collection
    {
        if (! $event->parentGroups()->exists()) {
            return collect();
        }
        $responses = $event->parentResponses()->get()->keyBy('parent_hash');
        $rows = $this->parentAudience($event)->map(function (Guardian $g) use ($responses) {
            $response = $responses->pull(CoreAudience::parentHash((string) $g->email));
            $children = Guardian::whereRaw('lower(email) = ?', [MagicLinkService::normalize((string) $g->email)])->with('user')->get()->pluck('user.name')->filter()->implode(', ');

            return ['name' => $g->name, 'groups' => 'Eltern ('.$children.')', 'status' => $response?->label() ?? 'offen', 'comment' => $response->comment ?? ''];
        });
        // Answers of parents who are no longer in the target (e.g. the child left the Abteilung)
        $rows = $rows->concat($responses->map(fn (ParentResponse $r) => ['name' => $r->name, 'groups' => 'Eltern', 'status' => $r->label(), 'comment' => (string) $r->comment]));

        $rank = fn (array $row) => self::listRank(array_search($row['status'], Response::STATUSES, true) ?: null);

        return $rows->sort(fn (array $a, array $b) => [$rank($a), mb_strtolower($a['name'])] <=> [$rank($b), mb_strtolower($b['name'])])->values();
    }

    /** Participant list for the Terminverwalter, as CSV for Excel */
    public function participantsCsv(Event $event): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        Csv::put($out, ['Name', Terms::word('abteilungen'), 'Rückmeldung', 'Kommentar', 'Eigene Rückmeldung', 'Rückmeldung Erziehungsberechtigte', 'Passt nicht zusammen', 'Anwesend'], ';');
        foreach ($this->participantRows($event) as $row) {
            Csv::put($out, [$row['user']->name, $row['groups'], $row['status'], $row['comment'], $row['own'], $row['guardian'], $row['mismatch'] ? 'ja' : '', $row['attended']], ';');
        }
        // "Eltern der Abteilung": the parents with their own answer, marked as Eltern
        foreach ($this->parentRows($event) as $row) {
            Csv::put($out, [$row['name'], $row['groups'], $row['status'], $row['comment'], '', '', '', ''], ';');
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /** @return Carbon[] start times of all occurrences (Berlin wall clock, so 19:00 stays 19:00 across DST) */
    public function occurrences(Carbon $start, ?array $repeat): array
    {
        $first = $start->copy()->setTimezone('Europe/Berlin');

        if (! $repeat || empty($repeat['freq'])) {
            return [$first];
        }

        $until = $repeat['until']->copy()->setTimezone('Europe/Berlin')->endOfDay();
        $result = [];

        for ($i = 0; $i < self::MAX_OCCURRENCES; $i++) {
            $next = match ($repeat['freq']) {
                'weekly' => $first->copy()->addWeeks($i),
                'biweekly' => $first->copy()->addWeeks(2 * $i),
                'monthly' => $first->copy()->addMonthsNoOverflow($i),
                default => throw ValidationException::withMessages(['repeat' => 'Unbekannte Wiederholung.']),
            };

            if ($next->gt($until)) {
                break;
            }

            $result[] = $next;
        }

        return $result;
    }

    private function assertTimes(Carbon $start, Carbon $end): void
    {
        if ($end->lte($start)) {
            throw ValidationException::withMessages(['ends_at' => 'Das Ende muss nach dem Beginn liegen.']);
        }
    }

    /** To each Kamerad, and a copy to their Erziehungsberechtigte (they answer for the child by link) */
    private function notify(Collection $users, Notification $notification, ?Event $event = null): void
    {
        $users->each(function (User $user) use ($notification, $event) {
            try {
                $user->notify($notification);
            } catch (Throwable $e) {
                report($e);
            }
            if ($event) {
                $user->guardians->each(function (Guardian $guardian) use ($notification, $user, $event) {
                    try {
                        $guardian->notify(new GuardianCopyNotification($notification, $user, $event));
                    } catch (Throwable $e) {
                        report($e);
                    }
                });
            }
        });
    }

    /** To each parent ("Eltern der Abteilung"), with a signed link to answer for themselves */
    private function notifyParents(Collection $guardians, Notification $notification, Event $event): void
    {
        $guardians->each(function (Guardian $guardian) use ($notification, $event) {
            try {
                $guardian->notify(new ParentEventNotification($notification, $event));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * An Erziehungsberechtigte(r) answers for the child. Kept apart from the child's own answer and counts
     * (status); the Terminverwaltung sees both and a mismatch. Same rules as the child: until the start.
     */
    public function respondAsGuardian(Event $event, Guardian $guardian, string $status, ?string $comment = null): Response
    {
        if (! array_key_exists($status, Response::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'Ungültige Rückmeldung.']);
        }
        if (! $event->acceptsResponses()) {
            throw ValidationException::withMessages(['status' => 'Für diesen Termin ist keine Rückmeldung (mehr) möglich.']);
        }
        $child = $guardian->user;
        if (! $child || ! $child->is_active || ! $this->mayRespond($event, $child)) {
            throw ValidationException::withMessages(['status' => 'Dieser Termin ist nicht für '.($child->name ?? 'das Kind').'.']);
        }

        return Response::updateOrCreate(['event_id' => $event->id, 'user_id' => $child->id], [
            'status' => $status,
            'guardian_status' => $status,
            'guardian_comment' => filled($comment) ? mb_substr(trim((string) $comment), 0, 500) : null,
            'guardian_id' => $guardian->id,
            'guardian_name' => $guardian->name,
            'guardian_at' => now(),
        ]);
    }
}
