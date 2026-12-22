<?php

namespace Modules\Uebungsdienste\src\Models;

use App\Models\Group;
use App\Models\MemberFunction;
use App\Models\Place;
use App\Models\User;
use App\Support\Audience;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One Übungsdienst: date, start and end (Berlin time), place, Kleidung, target group, topic and who
 * is responsible. Without the topic it is also a Termin in the Kalender of the target group.
 *
 * @property int $id
 * @property Carbon $date
 * @property ?string $starts_at
 * @property ?string $ends_at
 * @property ?string $location
 * @property ?string $topic
 * @property ?string $organizer
 * @property ?string $hints Hinweise für Teilnehmer (Markdown), shown in the Kalender Termin, the mails and the Eltern-Bereich
 * @property bool $rsvp
 * @property ?int $rsvp_days
 * @property ?int $owner_group_id
 * @property ?array $group_ids
 * @property ?array $function_ids
 * @property ?array $user_ids Kameraden picked by name
 * @property ?list<string> $qualifications only Kameraden holding one of these codes today (App\Support\Audience)
 * @property ?array $dress_code_ids
 * @property ?Carbon $announced_at null = "noch nicht angekündigt"
 * @property ?Carbon $announce_at planned collected announcement
 * @property bool $announce_mail the planned announcement also goes by mail
 * @property-read ?Group $ownerGroup
 * @property-read ?Place $place
 */
class Service extends Model
{
    protected $table = 'ud_services';

    /** Length when no end is given */
    public const DEFAULT_MINUTES = 120;

    protected $fillable = ['date', 'starts_at', 'ends_at', 'location', 'place_id', 'dress_code_ids', 'group_ids', 'function_ids', 'user_ids', 'qualifications', 'topic', 'event_id', 'calendar_synced_at',
        'owner_group_id', 'organizer', 'rsvp', 'rsvp_days', 'hints'];

    protected function casts(): array
    {
        return ['date' => 'date', 'calendar_synced_at' => 'datetime', 'announced_at' => 'datetime', 'announce_at' => 'datetime', 'announce_mail' => 'boolean', 'rsvp' => 'boolean', 'rsvp_days' => 'integer', 'dress_code_ids' => 'array', 'group_ids' => 'array', 'function_ids' => 'array', 'user_ids' => 'array', 'qualifications' => 'array'];
    }

    /** @return BelongsTo<Place, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    /** The Abteilung the Dienst is planned for; null = the whole Wehr */
    /** @return BelongsTo<Group, $this> */
    public function ownerGroup(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'owner_group_id');
    }

    /** Filter value for the Dienste of no Abteilung (ServicePlan::groupOptions) */
    public const WHOLE_WEHR = 'wehr';

    /** @return list<int> the Abteilungen the Dienst concerns: the one planning it and those it is for */
    public function groupIds(): array
    {
        return array_values(array_unique(array_map('intval', array_filter([$this->owner_group_id, ...($this->group_ids ?? [])]))));
    }

    /** Of no Abteilung and without a narrower target group */
    public function isForEveryone(): bool
    {
        return $this->groupIds() === [] && ! $this->function_ids && ! $this->user_ids && ! $this->qualifications;
    }

    /** Whether the target group says more than the Abteilungen of groupIds(), which the plan shows as labels */
    public function showsAudience(): bool
    {
        return $this->function_ids || $this->user_ids || $this->qualifications || array_diff($this->groupIds(), $this->group_ids ?? []) !== [];
    }

    /** The filter of the plan: '' = all, "g<id>" = an Abteilung, WHOLE_WEHR = Dienste of no Abteilung; anything else matches nothing */
    public function matchesGroup(string $filter): bool
    {
        return match ($filter) {
            '' => true,
            self::WHOLE_WEHR => $this->groupIds() === [],
            default => in_array($filter, array_map(fn (int $id) => 'g'.$id, $this->groupIds()), true),
        };
    }

    /** Vehicles the Dienst needs, with their booking */
    /** @return HasMany<ServiceVehicle, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(ServiceVehicle::class, 'service_id');
    }

    /** Files for the participants, without their content */
    /** @return HasMany<ServiceFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(ServiceFile::class, 'service_id')->select(['id', 'service_id', 'filename', 'size', 'created_at'])->orderBy('id');
    }

    /** Swap requests waiting for an answer that involve this Dienst */
    public function pendingSwaps()
    {
        return Swap::with(['requester', 'targetUser', 'service', 'targetService'])->where('status', 'pending')
            ->where(fn ($q) => $q->where('service_id', $this->id)->orWhere('target_service_id', $this->id));
    }

    /** Start and end in Berlin time; null without a start time */
    public function period(): ?array
    {
        if (! $this->starts_at) {
            return null;
        }
        $start = Carbon::createFromFormat('Y-m-d H:i', $this->date->toDateString().' '.$this->starts_at, 'Europe/Berlin');
        $end = $this->ends_at ? Carbon::createFromFormat('Y-m-d H:i', $this->date->toDateString().' '.$this->ends_at, 'Europe/Berlin') : $start->copy()->addMinutes(self::DEFAULT_MINUTES);
        if ($end->lte($start)) {
            $end->addDay();   // until after midnight
        }

        return [$start, $end];
    }

    /** "19:00–21:00 Uhr" */
    public function timeLabel(): ?string
    {
        return $this->starts_at ? $this->starts_at.($this->ends_at ? '–'.$this->ends_at : '').' Uhr' : null;
    }

    /** "Jugendfeuerwehr, Maschinist, nur mit AGT" or null for everyone */
    public function audienceLabel(): ?string
    {
        $names = [
            ...Group::whereIn('id', $this->group_ids ?? [])->orderBy('name')->pluck('name')->all(),
            ...MemberFunction::whereIn('id', $this->function_ids ?? [])->orderBy('name')->pluck('name')->all(),
            ...User::whereIn('id', $this->user_ids ?? [])->orderBy('name')->pluck('name')->all(),
        ];
        if ($only = Audience::qualificationLabel($this->qualifications)) {
            $names[] = $only;
        }

        return $names === [] ? null : implode(', ', $names);
    }

    /** @return BelongsToMany<User, $this> */
    public function responsible(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ud_service_user', 'service_id', 'user_id')->orderBy('name');
    }

    /** A coming Dienst nobody was told about yet (Announcements) */
    public function isPending(): bool
    {
        return $this->announced_at === null;
    }

    /** "Di, 14.10.2026" */
    public function dateLabel(): string
    {
        return ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][$this->date->dayOfWeek].', '.$this->date->format('d.m.Y');
    }
}
