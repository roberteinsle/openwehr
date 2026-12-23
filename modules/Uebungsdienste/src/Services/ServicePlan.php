<?php

namespace Modules\Uebungsdienste\src\Services;

use App\Models\DressCode;
use App\Models\Group;
use App\Models\MemberFunction;
use App\Models\Place;
use App\Models\Setting;
use App\Models\User;
use App\Services\BadgeRegistry;
use App\Services\VehicleBookingRegistry;
use App\Support\Audience;
use App\Support\FileResponse;
use App\Support\Terms;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Uebungsdienste\src\Models\Service;
use Modules\Uebungsdienste\src\Models\ServiceFile;
use Modules\Uebungsdienste\src\Models\ServiceVehicle;
use Modules\Uebungsdienste\src\Models\Swap;
use Modules\Uebungsdienste\src\Notifications\ResponsibleNotification;
use Modules\Uebungsdienste\src\Notifications\ServiceExchangedNotification;
use Modules\Uebungsdienste\src\Notifications\SwapAnsweredNotification;
use Modules\Uebungsdienste\src\Notifications\SwapRequestedNotification;
use Throwable;

/**
 * Changes to the Übungsdienstplan. Admins and the Vorstand (everything) and Übungsdienstplaner (role; the
 * Abteilungen in ud_scopes, otherwise their own – e.g. the Jugendwart for the Jugendfeuerwehr) create, change and
 * delete Dienste, set topic and responsible people and book the vehicles a Dienst needs. Betreuer only read the
 * Dienste of their Jugendabteilungen (not of the Einsatzabteilung they may belong to as well), unless an admin lets
 * them plan these (BETREUER_SETTING). Everyone else with access swaps
 * Dienste: the other responsible Kamerad is asked and agrees or declines.
 */
class ServicePlan
{
    public const MODULE = 'uebungsdienste';

    public const ROLE = 'übungsdienstplaner';

    public const MAX_SERIES = 60;

    /** Setting: Betreuer plan the Dienste of their own Jugendabteilungen ('1') or only read them (default) */
    public const BETREUER_SETTING = 'uebungsdienste.betreuer_plan';

    /** Hinweise für Teilnehmer: at most this many characters (the Kalender description holds 5000) */
    public const HINTS_MAX = 4000;

    /** Vehicles are booked this long before the start and after the end */
    public const VEHICLE_BUFFER_MINUTES = 30;

    /** @var list<string> what went wrong with the vehicle bookings of the last change */
    private array $warnings = [];

    // ─── who may do what ─────────────────────────────────────────────────────

    /**
     * Who plans: admins, the Vorstand (whole plan) and Übungsdienstplaner (role). Betreuer – holders of a Funktion
     * named like "Betreuer" (incl. sub-functions) who belong to a Jugendabteilung – only while betreuerMayPlan() is on.
     */
    public static function canPlan(User $user): bool
    {
        if (! $user->is_active) {
            return false;
        }
        if ($user->is_admin) {
            return true;
        }
        if (! $user->canUseModule(self::MODULE)) {
            return false;
        }

        return $user->hasModuleRole(self::MODULE, self::ROLE) || $user->isVorstand() || (self::plansAsBetreuer($user) && self::betreuerGroups($user) !== []);
    }

    /** Whether Betreuer plan the Dienste of their own Jugendabteilungen (off by default: the Jugendwart plans, Betreuer read) */
    public static function betreuerMayPlan(): bool
    {
        return Setting::get(self::BETREUER_SETTING, '0') === '1';
    }

    public function setBetreuerMayPlan(User $by, bool $on): void
    {
        if (! $by->is_admin) {
            throw ValidationException::withMessages(['scope' => 'Das dürfen nur Admins.']);
        }
        Setting::set(self::BETREUER_SETTING, $on ? '1' : '0');
    }

    private static function plansAsBetreuer(User $user): bool
    {
        return self::betreuerMayPlan() && self::isBetreuer($user);
    }

    /** Funktionen whose holders read (or, with BETREUER_SETTING, plan) the Dienste of their own Jugendabteilungen */
    public const BETREUER_PATTERNS = MemberFunction::BETREUER_PATTERNS;

    public static function isBetreuer(User $user): bool
    {
        return $user->isBetreuer();
    }

    /** @return list<int> */
    private static function ownGroups(User $user): array
    {
        return $user->groups()->pluck('groups.id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> the Jugendabteilungen a Betreuer belongs to: a Betreuer function counts only there */
    public static function betreuerGroups(User $user): array
    {
        return $user->groups()->where('groups.is_youth', true)->pluck('groups.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Whom the plan offers as responsible while it is filtered by $filter (see Service::matchesGroup): for a
     * Jugendabteilung only its Betreuer and Jugendwarte, otherwise – or while nobody there holds such a Funktion –
     * every active Kamerad except the children, i.e. who is only in Jugendabteilungen and holds no such Funktion.
     * Only a shorter list, no rule for addResponsible().
     *
     * @return Collection<int, string> name by user id
     */
    public static function responsibleOptions(string $filter): Collection
    {
        $functions = [...MemberFunction::betreuerIds(), ...MemberFunction::idsNamedLike(MemberFunction::JUGENDWART_PATTERNS)];
        $leads = fn ($q) => $q->whereIn('member_functions.id', $functions);
        $people = User::active()->orderBy('name');

        $group = str_starts_with($filter, 'g') ? Group::where('is_youth', true)->find((int) substr($filter, 1)) : null;
        if ($group) {
            $leaders = (clone $people)->whereHas('groups', fn ($q) => $q->whereKey($group->id))->whereHas('functions', $leads)->pluck('name', 'id');
            if ($leaders->isNotEmpty()) {
                return $leaders;
            }
        }

        return $people->where(fn ($q) => $q->whereDoesntHave('groups')
            ->orWhereHas('groups', fn ($g) => $g->where('groups.is_youth', false))
            ->orWhereHas('functions', $leads))->pluck('name', 'id');
    }

    /** In the plan only as Betreuer: not an admin, not in the Vorstand and without the role Übungsdienstplaner */
    public static function isOnlyBetreuer(User $user): bool
    {
        return self::isBetreuer($user) && ! $user->is_admin && ! $user->isVorstand() && ! $user->hasModuleRole(self::MODULE, self::ROLE);
    }

    /** @return list<int> the Abteilungen an admin ticked for this Übungsdienstplaner (ud_scopes) */
    public static function explicitScopeOf(User $user): array
    {
        return DB::table('ud_scopes')->where('user_id', $user->id)->pluck('group_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The Abteilungen $user plans for; [] = all (and the whole Wehr). Admins and the Vorstand: all.
     * Übungsdienstplaner: the Abteilungen an admin ticked, otherwise their own (none at all = all).
     * Betreuer, only while betreuerMayPlan(): their own Jugendabteilungen (added to a planner's).
     */
    public static function scopeOf(User $user): array
    {
        if ($user->is_admin || $user->isVorstand()) {
            return [];
        }
        $own = self::ownGroups($user);
        if ($user->hasModuleRole(self::MODULE, self::ROLE)) {
            $planner = self::explicitScopeOf($user) ?: $own;
            if ($planner === []) {
                return [];
            }

            return array_values(array_unique([...$planner, ...(self::plansAsBetreuer($user) ? self::betreuerGroups($user) : [])]));
        }

        return self::plansAsBetreuer($user) ? self::betreuerGroups($user) : [];
    }

    /** Admins: which Abteilungen an Übungsdienstplaner plans for (none = all) */
    public function setScope(User $by, User $planner, array $groupIds): void
    {
        if (! $by->is_admin) {
            throw ValidationException::withMessages(['scope' => 'Das dürfen nur Admins.']);
        }
        DB::transaction(function () use ($planner, $groupIds) {
            DB::table('ud_scopes')->where('user_id', $planner->id)->delete();
            DB::table('ud_scopes')->insert(Group::whereIn('id', array_map('intval', $groupIds))->pluck('id')
                ->map(fn ($id) => ['user_id' => $planner->id, 'group_id' => $id])->all());
        });
    }

    /**
     * For whom $user may plan: [null => 'Ganze Wehr', groupId => name …]. Admins and planners without
     * Abteilungen plan for everyone, the others for their Abteilungen only.
     *
     * @return array<int|string, string>
     */
    public static function ownerOptions(User $user): array
    {
        if (! self::canPlan($user)) {
            return [];
        }
        $scope = self::scopeOf($user);
        $groups = Group::orderBy('sort_order')->orderBy('name')->when($scope !== [], fn ($q) => $q->whereIn('id', $scope))->pluck('name', 'id')->all();

        return $scope === [] ? ['' => 'Ganze Wehr'] + $groups : $groups;
    }

    /**
     * Swap two Dienste directly (topic and responsible people, without asking): admins, Übungsdienstplaner
     * and the Vorstand (the Funktion "Vorstand" or a sub-function) with access to the module.
     */
    public static function canExchange(User $user): bool
    {
        return self::canPlan($user) || ($user->is_active && $user->canUseModule(self::MODULE) && $user->isVorstand());
    }

    /** Change, delete, topic and responsible people: planners for the Dienste of their Abteilungen */
    public static function mayEdit(User $user, Service $service): bool
    {
        if (! self::canPlan($user)) {
            return false;
        }
        $scope = self::scopeOf($user);

        return $scope === [] || ($service->owner_group_id && in_array((int) $service->owner_group_id, $scope, true));
    }

    /**
     * Who answered to the Termin of a Dienst, by name, right in the plan: whoever may change the Dienst (planners of its
     * Abteilung, the Vorstand, admins) and the Betreuer of its Jugendabteilung (owner or target group). Like the Kalender's rule
     * for Jugendtermine, children, parents and other Kameraden don't see it here.
     */
    public static function mayViewResponses(User $user, Service $service): bool
    {
        if ($user->is_admin || self::mayEdit($user, $service)) {
            return true;
        }
        if (! $user->is_active || ! self::isBetreuer($user)) {
            return false;
        }

        return array_intersect($service->groupIds(), self::betreuerGroups($user)) !== [];
    }

    /**
     * The Dienste $user sees in the plan: everything for admins and planners without Abteilungen,
     * otherwise those of the whole Wehr and of the own Abteilungen (member or planner). Betreuer (isOnlyBetreuer) see
     * the Dienste that concern their Jugendabteilungen – planned by them, also for them, or for the whole Wehr without
     * a target group – and those they are responsible for themselves, but none of the Einsatzabteilung alone.
     */
    /** @return Builder<Service> */
    public static function visibleTo(User $user): Builder
    {
        $query = Service::query();
        if ($user->is_admin || (self::canPlan($user) && self::scopeOf($user) === [])) {
            return $query;
        }
        if (self::isOnlyBetreuer($user)) {
            return $query->where(function (Builder $q) use ($user) {
                $q->whereHas('responsible', fn ($r) => $r->whereKey($user->id))
                    ->orWhere(fn ($all) => $all->whereNull('owner_group_id')->whereNull('group_ids')->whereNull('function_ids')->whereNull('user_ids')->whereNull('qualifications'));
                foreach (self::betreuerGroups($user) as $id) {
                    $q->orWhere('owner_group_id', $id)->orWhereJsonContains('group_ids', $id);
                }
            });
        }
        // Guests too: Jugendliche who join the Übungsdienste of another Abteilung (User::guestGroups)
        $groups = array_values(array_unique([...$user->groups()->pluck('groups.id')->map(fn ($id) => (int) $id)->all(),
            ...$user->guestGroups()->pluck('groups.id')->map(fn ($id) => (int) $id)->all(), ...self::scopeOf($user)]));

        return $query->where(fn ($q) => $q->whereNull('owner_group_id')->orWhereIn('owner_group_id', $groups));
    }

    /**
     * The choices of the plan's filter by Abteilung: those with a Dienst $user sees, and the Dienste of no Abteilung.
     *
     * @return array<string, string> filter value (Service::matchesGroup) => label
     */
    public static function groupOptions(User $user): array
    {
        $ids = self::visibleTo($user)->get(['id', 'owner_group_id', 'group_ids'])->map(fn (Service $s) => $s->groupIds());
        $options = Group::whereIn('id', $ids->flatten()->unique())->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')
            ->mapWithKeys(fn ($name, $id) => ['g'.$id => $name])->all();

        return $ids->contains([]) ? $options + [Service::WHOLE_WEHR => 'Ganze Wehr'] : $options;
    }

    /**
     * The Hinweise and files of a Dienst are for its participants: whoever sees its Termin in the Kalender, whoever
     * sees the Dienst in the plan, and its planners.
     */
    public static function mayViewFiles(User $user, Service $service): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return self::mayEdit($user, $service) || CalendarLink::visibleTo($user, $service)
            || ($user->canUseModule(self::MODULE) && self::visibleTo($user)->whereKey($service->id)->exists());
    }

    /** @return list<string> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    public static function today(): Carbon
    {
        return Carbon::parse(now('Europe/Berlin')->toDateString());
    }

    /**
     * The Dienst for the start page of a Kamerad with access, and whether they may read it in the plan (topic, responsible).
     * A Betreuer who is also in the Einsatzabteilung still gets its next Dienst there, like every participant without topic.
     *
     * @return array{0: ?Service, 1: bool}
     */
    public function nextOnStartPage(User $user): array
    {
        if (! $user->canUseModule(self::MODULE)) {
            return [$this->nextFor($user), false];
        }
        $next = $this->next($user);
        $own = self::isOnlyBetreuer($user) ? $this->nextFor($user) : null;
        $key = fn (Service $s) => $s->date->toDateString().' '.$s->starts_at;
        if ($own && (! $next || $key($own) < $key($next))) {
            return [$own, false];
        }

        return [$next, true];
    }

    /** The next Dienst from today on, of those $user sees in the plan (with the plan's filter by Abteilung) */
    public function next(?User $user = null, string $group = ''): ?Service
    {
        return ($user ? self::visibleTo($user) : Service::query())->with('responsible')
            ->whereDate('date', '>=', self::today())->orderBy('date')->orderBy('starts_at')->get()
            ->first(fn (Service $s) => $s->matchesGroup($group));
    }

    /**
     * The next Übungsdienst for a Kamerad: one without target group, or of their Abteilung or Funktion (with sub-functions), or picked by name;
     * one asking for Qualifikationen only when they hold one of them today (picked by name always)
     */
    public function nextFor(User $user): ?Service
    {
        $groups = $user->groups()->pluck('groups.id')->all();
        $functions = $user->functions()->pluck('member_functions.id')->all();
        $codes = null;

        return Service::whereDate('date', '>=', self::today())->orderBy('date')->orderBy('starts_at')->get()
            ->first(function (Service $s) use ($user, $groups, $functions, &$codes) {
                $wantGroups = array_map('intval', $s->group_ids ?? []);
                $wantFunctions = MemberFunction::idsWithChildren(array_map('intval', $s->function_ids ?? []));
                $wantUsers = array_map('intval', $s->user_ids ?? []);
                $wantCodes = Audience::qualifications($s->qualifications);
                if (in_array($user->id, $wantUsers, true)) {
                    return true;
                }
                $inTarget = ($wantGroups === [] && $wantFunctions === [] && ($wantUsers === [] || $wantCodes !== []))
                    || array_intersect($groups, $wantGroups) || array_intersect($functions, $wantFunctions);
                if (! $inTarget || $wantCodes === []) {
                    return (bool) $inTarget;
                }
                $codes ??= app(BadgeRegistry::class)->of($user);

                return array_intersect($codes, $wantCodes) !== [];
            });
    }

    /**
     * @param  array{ends_at?: ?string, place_id?: ?int, dress_code_ids?: list<int>, group_ids?: list<int>, function_ids?: list<int>, owner_group_id?: ?int, organizer?: ?string, vehicle_ids?: list<int|string>, rsvp?: bool, rsvp_days?: int|string|null, notify?: bool, hints?: ?string, files?: list<UploadedFile>}  $details
     */
    public function add(User $by, string $date, ?string $time, ?string $location, array $details = []): Service
    {
        $this->warnings = [];
        $data = $this->schedule($date, $time, $location, $details);
        $this->assertMayPlanFor($by, $data['owner_group_id']);
        $files = $details['files'] ?? [];
        $this->assertFiles($files);
        $service = Service::create($data);
        $this->storeFiles($service, $files, $by);
        app(CalendarLink::class)->sync($service, $by, (bool) ($details['notify'] ?? false));
        // Without "informieren" the Dienst stays "noch nicht angekündigt" for a collected announcement (Announcements)
        if ($details['notify'] ?? false) {
            app(Announcements::class)->announceCreated(collect([$service]), $by);
        }
        $this->bookVehicles($service, $details['vehicle_ids'] ?? [], $by);

        return $service;
    }

    /** Every $weeks weeks from $from to $until, e.g. every second Tuesday */
    public function addSeries(User $by, string $from, string $until, int $weeks, ?string $time, ?string $location, array $details = []): Collection
    {
        $this->warnings = [];
        $this->assertMayPlanFor($by, $this->schedule($from, $time, $location, $details)['owner_group_id']);
        // Files are attached to a single Dienst, not copied into every Dienst of a series
        if (($details['files'] ?? []) !== []) {
            throw ValidationException::withMessages(['files' => 'Dateien bitte beim einzelnen Dienst anhängen, nicht bei einer Serie.']);
        }
        $start = $this->date($from);
        $end = $this->date($until);

        if ($end->lt($start) || $weeks < 1) {
            throw ValidationException::withMessages(['series' => 'Bitte ein Enddatum nach dem Beginn und einen Abstand von mindestens einer Woche angeben.']);
        }

        $created = collect();
        for ($day = $start->copy(); $day->lte($end) && $created->count() < self::MAX_SERIES; $day->addWeeks($weeks)) {
            $created->push(Service::create($this->schedule($day->toDateString(), $time, $location, $details)));
        }
        $created->each(function (Service $service) use ($by, $details) {
            app(CalendarLink::class)->sync($service, $by);
            $this->bookVehicles($service, $details['vehicle_ids'] ?? [], $by);
        });
        // One mail for the whole series (with the number of Dienste), not one per Dienst
        if ($details['notify'] ?? false) {
            app(CalendarLink::class)->announceSeries($created, $by);
            app(Announcements::class)->announceCreated($created, $by);
        }

        return $created;
    }

    public function reschedule(User $by, Service $service, string $date, ?string $time, ?string $location, ?array $details = null): void
    {
        $this->warnings = [];
        $this->assertMayEdit($by, $service);
        // Callers that don't know the details keep them
        $details ??= ['ends_at' => $service->ends_at, 'place_id' => $service->place_id, 'dress_code_ids' => $service->dress_code_ids ?? [],
            'group_ids' => $service->group_ids ?? [], 'function_ids' => $service->function_ids ?? [], 'user_ids' => $service->user_ids ?? [], 'qualifications' => $service->qualifications ?? [],
            'owner_group_id' => $service->owner_group_id, 'organizer' => $service->organizer, 'rsvp' => $service->rsvp, 'rsvp_days' => $service->rsvp_days, 'hints' => $service->hints, 'vehicle_ids' => $service->vehicles()->pluck('vehicle_id')->all()];
        $data = $this->schedule($date, $time, $location, $details);
        $this->assertMayPlanFor($by, $data['owner_group_id']);
        $files = $details['files'] ?? [];
        $this->assertFiles($files, $service);
        $service->update($data);
        $this->storeFiles($service, $files, $by);
        app(CalendarLink::class)->sync($service->refresh(), $by, (bool) ($details['notify'] ?? false));
        // The time may have moved: book the vehicles anew
        $this->releaseVehicles($service);
        $this->bookVehicles($service, $details['vehicle_ids'] ?? [], $by);
    }

    public function delete(User $by, Service $service): void
    {
        $this->assertMayEdit($by, $service);
        app(CalendarLink::class)->remove($service);
        $this->releaseVehicles($service);
        $service->delete();
    }

    // ─── Hinweise für Teilnehmer: files ──────────────────────────────────────

    /** Removes a file of the Dienst; the Termin in the Kalender follows */
    public function removeFile(User $by, Service $service, int $fileId): void
    {
        $this->assertMayEdit($by, $service);
        if (ServiceFile::where('service_id', $service->id)->whereKey($fileId)->delete()) {
            app(CalendarLink::class)->sync($service->refresh(), $by);
        }
    }

    /**
     * PDFs, pictures and Office files up to MAX_KB each, checked by extension (FileResponse serves them by
     * extension too), at most MAX_FILES per Dienst.
     *
     * @param  list<UploadedFile>  $files
     */
    private function assertFiles(array $files, ?Service $service = null): void
    {
        $existing = $service ? ServiceFile::where('service_id', $service->id)->count() : 0;
        if ($existing + count($files) > ServiceFile::MAX_FILES) {
            throw ValidationException::withMessages(['files' => 'Höchstens '.ServiceFile::MAX_FILES.' Dateien je Dienst.']);
        }
        foreach ($files as $file) {
            if (! in_array(mb_strtolower($file->getClientOriginalExtension()), FileResponse::allowedExtensions(), true) || $file->getSize() > ServiceFile::MAX_KB * 1024) {
                throw ValidationException::withMessages(['files' => '„'.$file->getClientOriginalName().'“: bitte PDF, Bild oder Office-Datei bis 10 MB.']);
            }
        }
    }

    /** @param  list<UploadedFile>  $files */
    private function storeFiles(Service $service, array $files, User $by): void
    {
        foreach ($files as $file) {
            ServiceFile::create(['service_id' => $service->id, 'filename' => mb_substr($file->getClientOriginalName(), 0, 200), 'size' => (int) $file->getSize(),
                'data' => base64_encode((string) file_get_contents($file->getRealPath())), 'created_by' => $by->id]);
        }
    }

    // ─── vehicles ────────────────────────────────────────────────────────────

    /**
     * Books the vehicles for the Dienst, from VEHICLE_BUFFER_MINUTES before the start until as long after
     * the end, through the core VehicleBookingRegistry (Fahrzeugbuchung). A vehicle that can't be booked
     * (already booked, Werkstatt …) stays on the Dienst with the reason and becomes a warning.
     *
     * @param  list<int|string>  $vehicleIds
     */
    private function bookVehicles(Service $service, array $vehicleIds, User $by): void
    {
        $bookings = app(VehicleBookingRegistry::class);
        $vehicleIds = array_values(array_unique(array_map('intval', array_filter($vehicleIds))));
        if ($vehicleIds === [] || ! $bookings->available()) {
            return;
        }
        $names = $bookings->vehicles();
        $period = $service->period();
        foreach ($vehicleIds as $vehicleId) {
            if (! $names->has($vehicleId)) {
                continue;
            }
            $bookingId = null;
            $note = null;
            if (! $period) {
                $note = 'nicht gebucht: der Dienst hat keine Uhrzeit';
            } else {
                try {
                    $bookingId = $bookings->book($vehicleId, $period[0]->copy()->subMinutes(self::VEHICLE_BUFFER_MINUTES),
                        $period[1]->copy()->addMinutes(self::VEHICLE_BUFFER_MINUTES), 'Übungsdienst'.($service->ownerGroup ? ' '.$service->ownerGroup->name : ''), $by);
                } catch (ValidationException $e) {
                    $note = 'nicht gebucht: '.collect($e->errors())->flatten()->first();
                }
            }
            ServiceVehicle::updateOrCreate(['service_id' => $service->id, 'vehicle_id' => $vehicleId], ['booking_id' => $bookingId, 'note' => $note]);
            if ($note) {
                $this->warnings[] = $names[$vehicleId].' am '.$service->dateLabel().' '.$note;
            }
        }
    }

    /** Cancels the vehicle bookings of the Dienst and forgets the vehicles */
    private function releaseVehicles(Service $service): void
    {
        $bookings = app(VehicleBookingRegistry::class);
        $service->vehicles()->get()->each(function (ServiceVehicle $v) use ($bookings) {
            if ($v->booking_id) {
                try {
                    $bookings->cancel((int) $v->booking_id);
                } catch (Throwable $e) {
                    report($e);
                }
            }
            $v->delete();
        });
    }

    // ─── topic, responsible people, swaps ────────────────────────────────────

    public function setTopic(Service $service, ?string $topic, ?User $by = null): void
    {
        if ($by) {
            $this->assertMayEdit($by, $service);
        }
        $topic = trim((string) $topic);

        if (mb_strlen($topic) > 1000) {
            throw ValidationException::withMessages(['topic' => 'Das Thema ist zu lang (höchstens 1000 Zeichen).']);
        }

        $service->update(['topic' => $topic !== '' ? $topic : null]);
    }

    /** Whoever is added to a coming Übungsdienst hears about it, unless they added themselves */
    public function addResponsible(Service $service, User $user, ?User $by = null): void
    {
        if ($by) {
            $this->assertMayEdit($by, $service);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['responsible' => 'Nur aktive Kameraden können verantwortlich sein.']);
        }

        $added = $service->responsible()->syncWithoutDetaching([$user->id])['attached'] !== [];
        app(CalendarLink::class)->syncResponsible($service);

        if ($added && ! $user->is($by) && $service->date->gte(self::today())) {
            try {
                $user->notify(new ResponsibleNotification($service, $by));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    public function removeResponsible(Service $service, int $userId, ?User $by = null): void
    {
        if ($by) {
            $this->assertMayEdit($by, $service);
        }
        $service->responsible()->detach($userId);
    }

    /**
     * $by, responsible for $service, asks $target (responsible for $other) to swap. Both Dienste must lie
     * ahead and not wait for another swap; the target gets a notification and a mail.
     */
    public function requestSwap(User $by, Service $service, Service $other, User $target): Swap
    {
        $errors = match (true) {
            ! $by->canUseModule(self::MODULE) => 'Tauschen können alle mit Zugang zum Übungsdienstplaner.',
            ! $service->responsible()->whereKey($by->id)->exists() => 'Tauschen kann nur, wer für den Dienst verantwortlich ist.',
            $service->is($other) => 'Bitte einen anderen Dienst wählen.',
            ! $other->responsible()->whereKey($target->id)->exists() => $target->name.' ist für diesen Dienst nicht verantwortlich.',
            $target->is($by) || $other->responsible()->whereKey($by->id)->exists() => 'Für diesen Dienst bist du schon verantwortlich.',
            $service->date->lt(self::today()) || $other->date->lt(self::today()) => 'Nur kommende Dienste lassen sich tauschen.',
            Swap::where('status', 'pending')->whereIn('service_id', [$service->id, $other->id])->exists()
                || Swap::where('status', 'pending')->whereIn('target_service_id', [$service->id, $other->id])->exists() => 'Für einen der Dienste ist schon ein Tausch angefragt.',
            ! self::visibleTo($by)->whereKey($other->id)->exists() => 'Diesen Dienst kannst du nicht sehen.',
            default => null,
        };
        if ($errors) {
            throw ValidationException::withMessages(['swap' => $errors]);
        }
        $swap = Swap::create(['service_id' => $service->id, 'requester_id' => $by->id, 'target_service_id' => $other->id, 'target_user_id' => $target->id, 'status' => 'pending']);
        $this->notify($target, new SwapRequestedNotification($swap->load(['requester', 'service', 'targetService'])));

        return $swap;
    }

    /**
     * The Vorstand swaps two coming Dienste in one go: topic and responsible people change places, date,
     * time and place stay. Everyone responsible afterwards is told (bell, push, mail); open swap requests
     * for the two Dienste are withdrawn.
     */
    public function exchange(User $by, Service $a, Service $b): void
    {
        $error = match (true) {
            ! self::canExchange($by) => 'Dienste tauschen können der Vorstand, die Übungsdienstplaner und die Admins.',
            $a->is($b) => 'Bitte einen anderen Dienst wählen.',
            $a->date->lt(self::today()) || $b->date->lt(self::today()) => 'Nur kommende Dienste lassen sich tauschen.',
            default => null,
        };
        if ($error || self::visibleTo($by)->whereKey([$a->id, $b->id])->count() !== 2) {
            throw ValidationException::withMessages(['exchange' => $error ?? 'Diesen Dienst kannst du nicht sehen.']);
        }

        [$aPeople, $bPeople] = DB::transaction(function () use ($a, $b) {
            $a = Service::lockForUpdate()->findOrFail($a->id);
            $b = Service::lockForUpdate()->findOrFail($b->id);
            $aPeople = $a->responsible()->pluck('users.id')->all();
            $bPeople = $b->responsible()->pluck('users.id')->all();
            [$aTopic, $bTopic] = [$a->topic, $b->topic];
            $a->update(['topic' => $bTopic]);
            $b->update(['topic' => $aTopic]);
            $a->responsible()->sync($bPeople);
            $b->responsible()->sync($aPeople);
            Swap::where('status', 'pending')->where(fn ($q) => $q->whereIn('service_id', [$a->id, $b->id])->orWhereIn('target_service_id', [$a->id, $b->id]))
                ->update(['status' => 'withdrawn', 'decided_at' => now()]);

            return [$aPeople, $bPeople];
        });
        $a->refresh();
        $b->refresh();
        app(CalendarLink::class)->syncResponsible($a);
        app(CalendarLink::class)->syncResponsible($b);
        // Who was on $a is now on $b and the other way round – unless they moved themselves
        foreach ([[$bPeople, $a, $b], [$aPeople, $b, $a]] as [$people, $now, $before]) {
            User::whereIn('id', $people)->where('id', '!=', $by->id)->get()
                ->each(fn (User $u) => $this->notify($u, new ServiceExchangedNotification($now, $before, $by)));
        }
    }

    /** The target agrees (both swap their place as responsible) or declines; the requester is told */
    public function answerSwap(User $by, Swap $swap, bool $accept): void
    {
        $swap = DB::transaction(function () use ($by, $swap, $accept) {
            $swap = Swap::lockForUpdate()->findOrFail($swap->id);
            if (! $swap->isPending()) {
                throw ValidationException::withMessages(['swap' => 'Dieser Tausch ist schon beantwortet.']);
            }
            if ($swap->target_user_id !== $by->id) {
                throw ValidationException::withMessages(['swap' => 'Antworten kann nur, wer gefragt wurde.']);
            }
            if ($accept) {
                $service = Service::findOrFail($swap->service_id);
                $other = Service::findOrFail($swap->target_service_id);
                $service->responsible()->detach($swap->requester_id);
                $service->responsible()->syncWithoutDetaching([$swap->target_user_id]);
                $other->responsible()->detach($swap->target_user_id);
                $other->responsible()->syncWithoutDetaching([$swap->requester_id]);
            }
            $swap->update(['status' => $accept ? 'accepted' : 'declined', 'decided_at' => now()]);

            return $swap;
        });
        if ($swap->status === 'accepted') {
            app(CalendarLink::class)->syncResponsible($swap->service);
            app(CalendarLink::class)->syncResponsible($swap->targetService);
        }
        $this->notify($swap->requester, new SwapAnsweredNotification($swap->load(['targetUser', 'service', 'targetService'])));
    }

    /** The requester takes the request back */
    public function withdrawSwap(User $by, Swap $swap): void
    {
        if (! $swap->isPending() || $swap->requester_id !== $by->id) {
            throw ValidationException::withMessages(['swap' => 'Zurückziehen kann nur, wer angefragt hat, solange noch keine Antwort da ist.']);
        }
        $swap->update(['status' => 'withdrawn', 'decided_at' => now()]);
    }

    private function notify(?User $user, $notification): void
    {
        try {
            $user?->notify($notification);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function schedule(string $date, ?string $time, ?string $location, array $details = []): array
    {
        $time = trim((string) $time);
        $end = trim((string) ($details['ends_at'] ?? ''));
        $clock = '/^([01]\d|2[0-3]):[0-5]\d$/';

        if ($time !== '' && ! preg_match($clock, $time)) {
            throw ValidationException::withMessages(['time' => 'Bitte die Uhrzeit als HH:MM angeben.']);
        }
        if ($end !== '' && (! preg_match($clock, $end) || $time === '')) {
            throw ValidationException::withMessages(['time' => 'Bitte das Ende als HH:MM angeben, und nur mit Beginn.']);
        }
        $ids = fn (string $key, string $class) => array_values(array_map('intval', $class::whereIn('id', array_map('intval', $details[$key] ?? []))->pluck('id')->all()));
        $place = filled($details['place_id'] ?? null) ? Place::find((int) $details['place_id']) : null;
        $owner = filled($details['owner_group_id'] ?? null) ? Group::find((int) $details['owner_group_id'])?->id : null;
        $groupIds = $ids('group_ids', Group::class);
        $functionIds = $ids('function_ids', MemberFunction::class);
        $userIds = $ids('user_ids', User::class);
        // A Dienst of an Abteilung is for that Abteilung unless "Für wen?" says otherwise
        if ($owner && $groupIds === [] && $functionIds === [] && $userIds === []) {
            $groupIds = [$owner];
        }
        $organizer = trim((string) ($details['organizer'] ?? ''));

        $rsvpDays = filled($details['rsvp_days'] ?? null) ? max(0, min(60, (int) $details['rsvp_days'])) : null;
        // Callers that don't pass the Hinweise keep them (array_key_exists, not null)
        $hints = array_key_exists('hints', $details) ? ['hints' => $this->hints($details['hints'])] : [];

        return [
            ...$hints,
            'rsvp' => (bool) ($details['rsvp'] ?? false),
            'rsvp_days' => ($details['rsvp'] ?? false) ? $rsvpDays : null,
            'owner_group_id' => $owner,
            'organizer' => $organizer !== '' ? mb_substr($organizer, 0, 100) : null,
            'date' => $this->date($date)->toDateString(),
            'starts_at' => $time !== '' ? $time : null,
            'ends_at' => $end !== '' ? $end : null,
            // A saved place gives the Ort its name
            'location' => $place?->name ?? (filled($location) ? mb_substr(trim($location), 0, 255) : null),
            'place_id' => $place?->id,
            'dress_code_ids' => $ids('dress_code_ids', DressCode::class) ?: null,
            'group_ids' => $groupIds ?: null,
            'function_ids' => $functionIds ?: null,
            'user_ids' => $userIds ?: null,
            'qualifications' => Audience::qualifications(is_array($details['qualifications'] ?? null) ? $details['qualifications'] : []) ?: null,
        ];
    }

    private function hints(?string $value): ?string
    {
        $value = trim(str_replace("\r\n", "\n", (string) $value));
        if (mb_strlen($value) > self::HINTS_MAX) {
            throw ValidationException::withMessages(['hints' => 'Die Hinweise sind zu lang (höchstens '.self::HINTS_MAX.' Zeichen).']);
        }

        return $value !== '' ? $value : null;
    }

    private function date(string $value): Carbon
    {
        return rescue(fn () => Carbon::createFromFormat('!Y-m-d', $value), null, false)
            ?? throw ValidationException::withMessages(['date' => 'Bitte ein gültiges Datum angeben.']);
    }

    /** Planning for the whole Wehr (null) or an Abteilung */
    private function assertMayPlanFor(User $user, ?int $groupId): void
    {
        if (! array_key_exists($groupId ?? '', self::ownerOptions($user))) {
            throw ValidationException::withMessages(['date' => self::canPlan($user)
                ? 'Für diese Auswahl ('.Terms::word('abteilung').') planst du keine Übungsdienste.' : 'Übungsdienste anlegen, ändern und löschen nur Admins und Übungsdienstplaner.']);
        }
    }

    private function assertMayEdit(User $user, Service $service): void
    {
        if (! self::mayEdit($user, $service)) {
            throw ValidationException::withMessages(['date' => self::canPlan($user)
                ? 'Diesen Dienst plant jemand anderes (andere '.Terms::word('abteilung').' oder ganze Wehr).' : 'Übungsdienste ändern nur Admins und Übungsdienstplaner – tauschen kannst du über „Tauschen“.']);
        }
    }
}
