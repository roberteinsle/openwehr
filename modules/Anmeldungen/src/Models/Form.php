<?php

namespace Modules\Anmeldungen\src\Models;

use App\Models\Place;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An Anmeldung for a Fahrt, Zeltlager or Veranstaltung: own fields (Allergien, Schwimmer, Notfallnummer,
 * Fotoerlaubnis …), declarations to accept and how it is signed. Betreuer (helpers) see a Namensliste
 * with the fields marked `helper` ("für Betreuer sichtbar").
 *
 * @property list<array{key: string, label: string, type: string, required: bool, health: bool, helper?: bool, options: list<string>, help: ?string}> $fields
 * @property list<array{key: string, text: string}> $consents
 * @property list<int> $group_ids
 * @property ?list<int> $function_ids Funktionen of the audience (with sub-functions)
 * @property ?list<int> $user_ids Kameraden picked by name
 * @property ?list<string> $qualifications only Kameraden holding one of these codes today (App\Support\Audience)
 * @property int $id
 * @property string $title
 * @property ?string $description
 * @property ?string $location
 * @property ?Carbon $starts_on
 * @property ?Carbon $ends_on
 * @property ?string $start_time "17:00:00", Berlin wall clock
 * @property ?string $end_time
 * @property int $card_days the start page tile shows from this many days before the start until the end
 * @property ?Carbon $deadline
 * @property bool $require_signature
 * @property bool $guardian_required
 * @property bool $member_signature
 * @property ?int $max_participants
 * @property int $purge_days
 * @property string $status
 * @property ?Carbon $opened_at
 * @property ?Carbon $health_purged_at
 * @property int|null $n count from withCount
 */
class Form extends Model
{
    protected $table = 'an_forms';

    public const TYPES = [
        'text' => 'Text (eine Zeile)',
        'textarea' => 'Text (mehrere Zeilen)',
        'phone' => 'Telefonnummer',
        'date' => 'Datum',
        'yesno' => 'Ja / Nein',
        'choice' => 'Auswahl',
    ];

    public const STATUSES = ['draft' => 'Entwurf', 'open' => 'Offen', 'closed' => 'Geschlossen'];

    protected $fillable = ['title', 'description', 'location', 'starts_on', 'ends_on', 'deadline', 'fields', 'consents', 'group_ids', 'function_ids', 'user_ids', 'qualifications',
        'require_signature', 'guardian_required', 'member_signature', 'max_participants', 'purge_days', 'card_days', 'start_time', 'end_time', 'status', 'opened_at',
        'health_purged_at', 'created_by'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date', 'ends_on' => 'date', 'deadline' => 'datetime', 'opened_at' => 'datetime', 'health_purged_at' => 'datetime',
            'fields' => 'array', 'consents' => 'array', 'group_ids' => 'array', 'function_ids' => 'array', 'user_ids' => 'array', 'qualifications' => 'array',
            'require_signature' => 'boolean', 'guardian_required' => 'boolean', 'member_signature' => 'boolean',
            'card_days' => 'integer',
        ];
    }

    /** @return HasMany<Registration, $this> */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class, 'form_id');
    }

    /** @return BelongsToMany<User, $this> Betreuer of the Veranstaltung */
    public function helpers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'an_form_helpers', 'form_id', 'user_id')->withTimestamps();
    }

    /** @return HasMany<FormFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(FormFile::class, 'form_id');
    }

    /** @return HasMany<ListSend, $this> */
    public function listSends(): HasMany
    {
        return $this->hasMany(ListSend::class, 'form_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** Open and before the Anmeldeschluss */
    public function acceptsRegistrations(): bool
    {
        return $this->isOpen() && ($this->deadline === null || now()->lt($this->getAttribute('deadline')));
    }

    public function isFull(): bool
    {
        return $this->max_participants !== null && $this->registrations()->where('status', 'registered')->count() >= $this->max_participants;
    }

    /** @return list<array{key: string, label: string, type: string, required: bool, health: bool, options: list<string>, help: ?string}> */
    public function healthFields(): array
    {
        return array_values(array_filter($this->fields, fn (array $f) => (bool) $f['health']));
    }

    /**
     * The fields the organiser released for the Betreuer – health fields only when ticked explicitly too.
     *
     * @return list<array{key: string, label: string, type: string, required: bool, health: bool, helper?: bool, options: list<string>, help: ?string}>
     */
    public function helperFields(): array
    {
        return array_values(array_filter($this->fields, fn (array $f) => (bool) ($f['helper'] ?? false)));
    }

    public function hasHelper(User $user): bool
    {
        return $this->helpers()->whereKey($user->id)->exists();
    }

    /** When the health answers are wiped: some days after the end (or the Anmeldeschluss) */
    public function purgeDate(): ?Carbon
    {
        $base = $this->ends_on ?? $this->deadline?->copy()->setTimezone('Europe/Berlin')->startOfDay();

        return $base?->copy()->addDays($this->purge_days);
    }

    /** "Fr, 11.12. – So, 13.12.2027" */
    public function dateLabel(): ?string
    {
        if (! $this->starts_on) {
            return null;
        }
        $days = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
        $start = $days[$this->starts_on->dayOfWeek].', '.$this->starts_on->format('d.m.Y');
        if (! $this->ends_on || $this->ends_on->isSameDay($this->starts_on)) {
            return $start;
        }

        return $days[$this->starts_on->dayOfWeek].', '.$this->starts_on->format('d.m.').' – '.$days[$this->ends_on->dayOfWeek].', '.$this->ends_on->format('d.m.Y');
    }

    /** The start in Berlin: the first day at start_time, or at midnight without a time */
    public function startsAt(): ?Carbon
    {
        if (! $this->starts_on) {
            return null;
        }

        return Carbon::parse($this->starts_on->toDateString().' '.($this->start_time ?? '00:00'), 'Europe/Berlin');
    }

    /**
     * Whether the start page tile shows on $today (Berlin): from card_days before the first day until the
     * last day, for forms that are not drafts and have a start date.
     */
    public function showsCard(?Carbon $today = null): bool
    {
        if ($this->status === 'draft' || ! $this->starts_on) {
            return false;
        }
        $day = ($today ?? now('Europe/Berlin'))->copy()->setTimezone('Europe/Berlin')->toDateString();
        $from = $this->starts_on->copy()->subDays(max(0, $this->card_days))->toDateString();
        $until = ($this->ends_on ?? $this->starts_on)->toDateString();

        return $day >= $from && $day <= $until;
    }

    /** Started already (at start_time, or on the first day without one) */
    public function hasStarted(): bool
    {
        $start = $this->startsAt();

        return $start !== null && now()->gte($start);
    }

    /** "Fr, 11.12.2027, 17:00 Uhr – So, 13.12.2027, 14:00 Uhr": the dates with the times, where given */
    public function scheduleLabel(): ?string
    {
        if (! $this->starts_on) {
            return null;
        }
        $days = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
        $time = fn (?string $t) => $t ? ', '.substr($t, 0, 5).' Uhr' : '';
        $start = $days[$this->starts_on->dayOfWeek].', '.$this->starts_on->format('d.m.Y').$time($this->start_time);
        if (! $this->ends_on || $this->ends_on->isSameDay($this->starts_on)) {
            return $start.($this->end_time ? ' bis '.substr($this->end_time, 0, 5).' Uhr' : '');
        }

        return $start.' – '.$days[$this->ends_on->dayOfWeek].', '.$this->ends_on->format('d.m.Y').$time($this->end_time);
    }

    /** Route to the Ort: the address of a known place, else the free text */
    public function navigationUrl(): ?string
    {
        if (blank($this->location)) {
            return null;
        }

        return Place::forLocation($this->location)?->navigationUrl()
            ?? 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($this->location);
    }

    /** The address of a known place with the same name as the Ort, if it has one */
    public function placeAddress(): ?string
    {
        return Place::forLocation($this->location)?->address;
    }
}
