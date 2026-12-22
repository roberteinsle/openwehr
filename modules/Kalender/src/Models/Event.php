<?php

namespace Modules\Kalender\src\Models;

use App\Models\Group;
use App\Models\MemberFunction;
use App\Models\Place;
use App\Models\User;
use App\Services\SearchRegistry;
use App\Support\Audience as CoreAudience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Kalender\src\Support\Audience;

/**
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 */
class Event extends Model
{
    /** @return array<string, string> key => label of the Terminarten to choose from (an inactive one only when kept) */
    public static function types(?string $keep = null): array
    {
        return EventType::options($keep);
    }

    protected $table = 'kal_events';

    protected $attributes = ['type' => 'uebung', 'all_day' => false, 'rsvp' => false, 'is_public' => false];

    protected $fillable = [
        'title', 'type', 'starts_at', 'ends_at', 'all_day', 'location', 'partners', 'description', 'rsvp', 'rsvp_deadline',
        'min_participants', 'is_public', 'reminder_sent_at', 'series_id', 'source_id', 'external_uid', 'cancelled_at', 'created_by',
        'place_id', 'dress_code_ids', 'managed_by', 'organizer', 'attendance_closed_at', 'attendance_closed_by', 'attendance_changed_at', 'attendance_reminded_at', 'qualifications',
    ];

    /** Modules that keep events in sync, and where to change them */
    public const MANAGED_BY = ['uebungsdienste' => 'Übungsdienstplaner', 'schichtplan' => 'Schichtplan', 'fuehrerscheine' => 'Führerscheine'];

    protected function casts(): array
    {
        return [
            'dress_code_ids' => 'array',
            'qualifications' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'rsvp_deadline' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'attendance_closed_at' => 'datetime',
            'attendance_changed_at' => 'datetime',
            'attendance_reminded_at' => 'datetime',
            'all_day' => 'boolean',
            'rsvp' => 'boolean',
            'is_public' => 'boolean',
            'min_participants' => 'integer',
        ];
    }

    /**
     * Who sent the Anwesenheit; null when it went out automatically
     *
     * @return BelongsTo<User, $this>
     */
    public function attendanceClosedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attendance_closed_by');
    }

    /** @return BelongsToMany<Group, $this> */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'kal_event_group', 'event_id', 'group_id');
    }

    /** @return BelongsTo<Place, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    /** @return BelongsToMany<MemberFunction, $this> */
    public function functions(): BelongsToMany
    {
        return $this->belongsToMany(MemberFunction::class, 'kal_event_function', 'event_id', 'function_id');
    }

    /**
     * "Eltern der Abteilung": the parents (guardians) of the children in these Abteilungen, answering for themselves
     *
     * @return BelongsToMany<Group, $this>
     */
    public function parentGroups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'kal_event_parent_group', 'event_id', 'group_id');
    }

    /** @return HasMany<ParentResponse, $this> */
    public function parentResponses(): HasMany
    {
        return $this->hasMany(ParentResponse::class, 'event_id');
    }

    /**
     * Kameraden invited individually
     *
     * @return BelongsToMany<User, $this>
     */
    public function invitees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'kal_event_user', 'event_id', 'user_id');
    }

    /** @return HasMany<Response, $this> */
    public function responses(): HasMany
    {
        return $this->hasMany(Response::class, 'event_id');
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class, 'source_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Terminverwalter see everything; everyone else the events for all (no target group set), for
     * their Abteilungen or Funktionen, and those they are invited to personally.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->canManageKalender() ? $query : Audience::scope($query, $user, events: true);
    }

    /** Without the Termine the Kamerad declined (the answer that counts, so the parents' for a child): Kalender-Abo */
    public function scopeNotDeclinedBy(Builder $query, User $user): Builder
    {
        return $query->whereDoesntHave('responses', fn ($r) => $r->where('user_id', $user->id)->where('status', 'no'));
    }

    /** Without the parent Termine this parent address declined for itself (parent Kalender-Abo) */
    public function scopeNotDeclinedByParent(Builder $query, string $parentHash): Builder
    {
        return $query->whereDoesntHave('parentResponses', fn ($r) => $r->where('parent_hash', $parentHash)->where('status', 'no'));
    }

    /** Termine for the parents of the child's Abteilungen (Eltern-Bereich, parent Kalender-Abo) */
    public function scopeForParentsOf(Builder $query, User $child): Builder
    {
        return $query->whereNull('source_id')->whereHas('parentGroups', fn ($g) => $g->whereIn('groups.id', $child->groups()->pluck('groups.id')));
    }

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true)->whereNull('cancelled_at');
    }

    /** Overlaps [from, until) */
    public function scopeBetween(Builder $query, $from, $until): Builder
    {
        return $query->where('starts_at', '<', $until)->where('ends_at', '>', $from);
    }

    /**
     * Full search: every word of the term has to appear somewhere in the Termin – title, place, description,
     * Ausführend, partners, Terminart or the target audience (Abteilung, Funktion, Eltern, Qualifikation such as "Anwärter").
     */
    public function scopeMatching(Builder $query, string $term): Builder
    {
        foreach (explode(' ', SearchRegistry::clean($term)) as $word) {
            $like = SearchRegistry::like($word);
            $types = array_keys(array_filter(EventType::labels(), fn (string $label) => mb_stripos($label, $word) !== false));

            $query->where(fn (Builder $q) => $q
                ->whereAny(['title', 'location', 'description', 'organizer', 'partners'], 'ilike', $like)
                ->orWhereIn('type', $types)
                ->orWhereHas('place', fn ($p) => $p->where('name', 'ilike', $like))
                ->orWhereHas('groups', fn ($g) => $g->where('name', 'ilike', $like))
                ->orWhereHas('parentGroups', fn ($g) => $g->where('name', 'ilike', $like))
                ->orWhereHas('functions', fn ($f) => $f->where('name', 'ilike', $like)->orWhereHas('parent', fn ($p) => $p->where('name', 'ilike', $like)))
                ->orWhereRaw('qualifications::text ILIKE ?', [$like]));
        }

        return $query;
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at')->where('ends_at', '>', now())->orderBy('starts_at');
    }

    public function hasStarted(): bool
    {
        return $this->starts_at->isPast();
    }

    public function typeLabel(): string
    {
        return EventType::labelOf($this->type);
    }

    /** "Jugendfeuerwehr" or "Einsatzabteilung, Jugendfeuerwehr" (Abteilungen, Funktionen, then "Eltern: …"); null when it is for everyone */
    public function audienceLabel(): ?string
    {
        $names = [...$this->groups->pluck('name')->all(), ...$this->functions->pluck('name')->all()];
        if ($this->parentGroups->isNotEmpty()) {
            $names[] = 'Eltern: '.$this->parentGroups->pluck('name')->implode(', ');
        }
        if ($only = CoreAudience::qualificationLabel($this->qualifications)) {
            $names[] = $only;
        }

        return $names === [] ? null : implode(', ', $names);
    }

    /**
     * The Kürzel of the target Abteilungen for calendar apps, which show no labels: "FF", "FF/JF", or "Alle" for the
     * whole Wehr. Null for Termine of external calendars, only for Funktionen, a Qualifikation or invited Kameraden.
     */
    public function audiencePrefix(): ?string
    {
        $groups = $this->groups->concat($this->parentGroups)->sortBy([['sort_order', 'asc'], ['id', 'asc']]);
        if ($groups->isNotEmpty()) {
            return $groups->map(fn (Group $group) => $group->shortName())->unique()->implode('/');
        }

        $everyone = ! $this->isExternal() && $this->functions->isEmpty() && $this->invitees->isEmpty() && ! $this->qualifications;

        return $everyone ? 'Alle' : null;
    }

    /** The title with that prefix ("JF · Übungsdienst"), unless the title already names it ("Übungsdienst JF") */
    public function prefixedTitle(): string
    {
        $prefix = $this->audiencePrefix();
        $named = $prefix === null || preg_match('/(?<![\p{L}\p{N}])'.preg_quote($prefix, '/').'(?![\p{L}\p{N}])/u', $this->title);

        return $named ? $this->title : $prefix.' · '.$this->title;
    }

    /** @return list<int> the Jugendabteilungen (groups.is_youth) among the target groups */
    public function youthGroupIds(): array
    {
        return $this->groups->where('is_youth', true)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Whether the viewer needs to see for which Abteilung a Termin is: in more than one Abteilung (e.g.
     * Einsatzabteilung and Jugendfeuerwehr, where both have an "Übungsdienst") or seeing every Termin.
     */
    public static function showAudienceTo(?User $user): bool
    {
        return $user !== null && ($user->canManageKalender() || $user->groups()->count() > 1);
    }

    /** Inline style of the type badge, in the colour the admin chose for the Terminart */
    public function colorStyle(): string
    {
        return EventType::styleOf($this->type);
    }

    public function isExternal(): bool
    {
        return $this->source_id !== null;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** Rückmeldung still possible */
    /**
     * Zusagen and Absagen can be changed until the Termin begins; the Frist (rsvp_deadline) is the time by
     * which an answer is asked for – later ones still count and are marked "nach der Frist".
     */
    public function acceptsResponses(): bool
    {
        return $this->rsvp && ! $this->isCancelled() && ! $this->starts_at->isPast();
    }

    public function pastDeadline(): bool
    {
        return $this->rsvp_deadline !== null && now()->gt($this->getAttribute('rsvp_deadline'));
    }

    /** "Di, 14.06.2027 · 19:00–21:30 Uhr" or "Sa, 12.06.2027 (ganztägig)" in Berlin time */
    public function timeLabel(): string
    {
        $days = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
        $start = $this->starts_at->copy()->setTimezone('Europe/Berlin');
        $end = $this->ends_at->copy()->setTimezone('Europe/Berlin');

        if ($this->all_day) {
            $last = $end->copy()->subSecond();

            return $days[$start->dayOfWeek].', '.$start->format('d.m.Y').($last->isSameDay($start) ? '' : ' – '.$days[$last->dayOfWeek].', '.$last->format('d.m.Y')).' (ganztägig)';
        }

        return $days[$start->dayOfWeek].', '.$start->format('d.m.Y').' · '.$start->format('H:i').'–'
            .($end->isSameDay($start) ? $end->format('H:i') : $days[$end->dayOfWeek].', '.$end->format('d.m.Y H:i')).' Uhr';
    }
}
