<?php

namespace Modules\Mitteilungen\src\Models;

use App\Models\Group;
use App\Models\MemberFunction;
use App\Models\User;
use App\Support\Audience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A notice on the start page; important ones are highlighted and cannot be dismissed. Meant for Abteilungen
 * and/or Funktionen (empty = everyone), with attachments and, on request, a Lesebestätigung.
 *
 * @property int $id
 * @property string $title
 * @property string|null $body
 * @property bool $important
 * @property bool $needs_ack
 * @property Carbon|null $visible_from
 * @property Carbon|null $visible_until
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon|null $archived_at
 */
class Announcement extends Model
{
    protected $fillable = ['title', 'body', 'important', 'needs_ack', 'visible_from', 'visible_until', 'created_by', 'archived_at', 'on_monitor', 'qualifications'];

    protected function casts(): array
    {
        return ['important' => 'boolean', 'needs_ack' => 'boolean', 'on_monitor' => 'boolean', 'visible_from' => 'datetime', 'visible_until' => 'datetime', 'archived_at' => 'datetime', 'qualifications' => 'array'];
    }

    /** "29.10.2026 19:30 – 31.10.2026" in Berlin time; a time only where one was set (not 0:00 at the start, 23:59 at the end) */
    public function periodLabel(): string
    {
        $show = function (Carbon $at, string $wholeDay): string {
            $at = $at->copy()->setTimezone('Europe/Berlin');

            return $at->format('d.m.Y').($at->format('H:i') !== $wholeDay ? ' '.$at->format('H:i') : '');
        };

        // Without "ab" it counts from its creation: the date is enough there
        $start = $this->visible_from ? $show($this->visible_from, '00:00') : $this->created_at->copy()->setTimezone('Europe/Berlin')->format('d.m.Y');

        return $start.($this->visible_until ? ' – '.$show($this->visible_until, '23:59') : '');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Audience; empty means everyone
     *
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class);
    }

    /**
     * Audience by Funktion (a Funktion includes its sub-functions)
     *
     * @return BelongsToMany<MemberFunction, $this>
     */
    public function functions(): BelongsToMany
    {
        return $this->belongsToMany(MemberFunction::class, 'announcement_function');
    }

    /**
     * Kameraden picked by name
     *
     * @return BelongsToMany<User, $this>
     */
    public function invitees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_user');
    }

    /**
     * "Eltern der Abteilung": the Erziehungsberechtigten of the children in these Abteilungen (mail, Eltern-Bereich)
     *
     * @return BelongsToMany<Group, $this>
     */
    public function parentGroups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'announcement_parent_group');
    }

    /** Kameraden and parents the Mitteilung is for, e.g. "Einsatzabteilung, Maschinisten, Eltern Jugendfeuerwehr"; null = all Kameraden */
    public function audienceLabel(): ?string
    {
        $names = [...$this->groups->pluck('name')->all(), ...$this->functions->pluck('name')->all(), ...$this->invitees->pluck('name')->all(),
            ...$this->parentGroups->pluck('name')->map(fn ($name) => 'Eltern '.$name)->all()];
        if ($only = Audience::qualificationLabel($this->qualifications)) {
            $names[] = $only;
        }

        return $names === [] ? null : implode(', ', $names);
    }

    /** @return HasMany<AnnouncementFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(AnnouncementFile::class)->select(['id', 'announcement_id', 'filename', 'mime', 'size']);
    }

    /**
     * Who opened it, and who confirmed it (Lesebestätigung)
     *
     * @return BelongsToMany<User, $this>
     */
    public function reads(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_reads')->withPivot(['read_at', 'acknowledged_at']);
    }

    /** @return BelongsToMany<User, $this> */
    public function dismissedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_dismissals');
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('archived_at')
            ->where(fn ($q) => $q->whereNull('visible_from')->orWhere('visible_from', '<=', now()))
            ->where(fn ($q) => $q->whereNull('visible_until')->orWhere('visible_until', '>=', now()));
    }

    /** In the archive: archived by hand or its period is over */
    public function scopeArchived(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNotNull('archived_at')->orWhere('visible_until', '<', now()));
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null || (bool) $this->visible_until?->isPast();
    }

    /** Meant for this Kamerad (App\Support\Audience): no audience set, member of an Abteilung, holding a Funktion or picked by name; with Qualifikationen only their holders */
    public function scopeFor(Builder $query, User $user): Builder
    {
        return Audience::scope($query, $user, parents: true, qualifications: true);
    }

    /** For the parents of the child's Abteilungen (Eltern-Bereich) */
    public function scopeForParentsOf(Builder $query, User $child): Builder
    {
        return $query->whereHas('parentGroups', fn ($g) => $g->whereIn('groups.id', $child->groups()->pluck('groups.id')));
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->current()->for($user)
            ->where(fn ($q) => $q->where('important', true)
                ->orWhereDoesntHave('dismissedBy', fn ($d) => $d->where('users.id', $user->id)));
    }
}
