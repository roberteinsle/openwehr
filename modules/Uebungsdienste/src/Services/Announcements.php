<?php

namespace Modules\Uebungsdienste\src\Services;

use App\Models\Group;
use App\Models\Guardian;
use App\Models\MemberFunction;
use App\Models\User;
use App\Support\Audience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Uebungsdienste\src\Models\Service;
use Modules\Uebungsdienste\src\Notifications\ServicesAnnouncedNotification;
use Throwable;

/**
 * Collected announcements: Dienste created without a notification are "noch nicht angekündigt"
 * (announced_at null; their Kalender Termin is already there, only nobody was told). A planner announces
 * the pending Dienste of their Abteilungen in one message per Kamerad (bell and push, optionally mail),
 * now or at a chosen time (announce_at, sent by uebungsdienste:announce). $group narrows all of this to one
 * Abteilung (the filter of the plan, Service::matchesGroup). Every send claims its Dienste
 * atomically, so nothing goes out twice.
 */
class Announcements
{
    /** How far ahead a send can be planned */
    public const MAX_DAYS_AHEAD = 60;

    /** Coming Dienste nobody was told about yet, of those $user may change */
    /** @return Collection<int, Service> */
    public function pendingFor(User $user, string $group = ''): Collection
    {
        if (! ServicePlan::canPlan($user)) {
            return collect();
        }

        return $this->pending()->with('place')->orderBy('date')->orderBy('starts_at')->get()
            ->filter(fn (Service $s) => $s->matchesGroup($group) && ServicePlan::mayEdit($user, $s))->values();
    }

    /**
     * Whom a message about these Dienste reaches: the names of their target groups.
     *
     * @param  Collection<int, Service>  $services
     * @return list<string>
     */
    public function audienceNames(Collection $services): array
    {
        $ids = fn (string $field) => $services->flatMap(fn (Service $s) => $s->{$field} ?? [])->unique();
        // Without a target (or only with Qualifikationen) a Dienst is for everyone
        $everyone = $services->contains(fn (Service $s) => ! $s->group_ids && ! $s->function_ids && (! $s->user_ids || $s->qualifications));
        $people = $ids('user_ids')->count();

        return array_values(array_filter([
            $everyone ? 'ganze Wehr' : null,
            ...Group::whereIn('id', $ids('group_ids'))->orderBy('sort_order')->orderBy('name')->pluck('name')->all(),
            ...MemberFunction::whereIn('id', $ids('function_ids'))->orderBy('name')->pluck('name')->all(),
            $people > 0 ? ($people === 1 ? '1 einzeln gewählter Kamerad' : $people.' einzeln gewählte Kameraden') : null,
        ]));
    }

    /** Announces the pending Dienste of $by's Abteilungen now; returns how many */
    public function announceNow(User $by, bool $mail, string $group = ''): int
    {
        $ids = $this->pendingFor($by, $group)->pluck('id')->all();
        if ($ids === []) {
            throw ValidationException::withMessages(['announce' => 'Es gibt keine Dienste, die noch nicht angekündigt sind.']);
        }
        $services = $this->claim(Service::whereIn('id', $ids));
        $this->deliver($services, $mail, $by);

        return $services->count();
    }

    /** Plans the announcement of the pending Dienste of $by's Abteilungen for $at; returns how many */
    public function schedule(User $by, Carbon $at, bool $mail, string $group = ''): int
    {
        if ($at->lte(now()) || $at->gt(now()->addDays(self::MAX_DAYS_AHEAD))) {
            throw ValidationException::withMessages(['announce' => 'Bitte einen Zeitpunkt in der Zukunft wählen (höchstens '.self::MAX_DAYS_AHEAD.' Tage).']);
        }
        $ids = $this->pendingFor($by, $group)->pluck('id')->all();
        if ($ids === []) {
            throw ValidationException::withMessages(['announce' => 'Es gibt keine Dienste, die noch nicht angekündigt sind.']);
        }

        return Service::whereIn('id', $ids)->whereNull('announced_at')
            ->update(['announce_at' => $at->copy()->utc(), 'announce_mail' => $mail]);
    }

    /** Takes back a planned announcement: the Dienste stay pending */
    public function unschedule(User $by, string $group = ''): int
    {
        $ids = $this->pendingFor($by, $group)->pluck('id')->all();

        return Service::whereIn('id', $ids)->whereNull('announced_at')->update(['announce_at' => null]);
    }

    /**
     * The planned sends among these pending Dienste, the earliest first.
     *
     * @param  Collection<int, Service>  $pending
     * @return list<array{at: Carbon, mail: bool, count: int}>
     */
    public function planned(Collection $pending): array
    {
        return $pending->filter(fn (Service $s) => $s->announce_at !== null)
            ->groupBy(fn (Service $s) => $s->announce_at->getTimestamp().($s->announce_mail ? '-mail' : ''))->sortKeys(SORT_NATURAL)
            ->map(fn (Collection $group) => ['at' => $group->first()->announce_at, 'mail' => (bool) $group->first()->announce_mail, 'count' => $group->count()])
            ->values()->all();
    }

    /** Scheduler: sends the announcements whose time has come; returns the number of Dienste */
    public function sendDue(): int
    {
        $services = $this->claim(Service::whereNotNull('announce_at')->where('announce_at', '<=', now()));
        // Dienste that are over by now are marked, not announced
        $coming = $services->filter(fn (Service $s) => $s->date->gte(ServicePlan::today()));
        foreach ($coming->groupBy(fn (Service $s) => $s->announce_mail ? 1 : 0) as $mail => $group) {
            $this->deliver($group->values(), (bool) $mail);
        }

        return $coming->count();
    }

    /**
     * New Dienste with "Kameraden informieren": with the Kalender on, its mail (CalendarLink) was the announcement;
     * without it they are announced here right away (bell, push and mail).
     *
     * @param  Collection<int, Service>  $services
     */
    public function announceCreated(Collection $services, User $by): void
    {
        $ids = $services->pluck('id')->all();
        if (CalendarLink::available()) {
            Service::whereIn('id', $ids)->whereNull('announced_at')->update(['announced_at' => now(), 'announce_at' => null]);

            return;
        }
        $this->deliver($this->claim(Service::whereIn('id', $ids)), true, $by);
    }

    /** @return Builder<Service> */
    private function pending(): Builder
    {
        return Service::whereNull('announced_at')->whereDate('date', '>=', ServicePlan::today());
    }

    /**
     * Sets announced_at on the matching Dienste nobody announced yet and returns them. The rows are locked,
     * so a second send at the same moment (button and scheduler) finds them announced and skips them.
     *
     * @param  Builder<Service>  $query
     * @return Collection<int, Service>
     */
    private function claim(Builder $query): Collection
    {
        return DB::transaction(function () use ($query) {
            $services = $query->whereNull('announced_at')->lockForUpdate()->orderBy('date')->orderBy('starts_at')->get();
            if ($services->isNotEmpty()) {
                Service::whereIn('id', $services->pluck('id'))->update(['announced_at' => now(), 'announce_at' => null]);
            }

            return $services->load('place');
        });
    }

    /**
     * One message per Kamerad of the target groups, with the Dienste meant for them. Bell and push always;
     * with $mail also a mail, and a copy to the Erziehungsberechtigte. Errors are reported, never thrown.
     *
     * @param  Collection<int, Service>  $services
     */
    private function deliver(Collection $services, bool $mail, ?User $by = null): void
    {
        /** @var array<int, array{user: User, services: Collection<int, Service>}> $people */
        $people = [];
        $audiences = [];
        foreach ($services as $service) {
            $key = (string) json_encode([$service->group_ids, $service->function_ids, $service->user_ids, $service->qualifications]);
            $audiences[$key] ??= Audience::users(null, collect($service->group_ids ?? []), collect($service->function_ids ?? []),
                collect($service->user_ids ?? []), guests: true, qualifications: $service->qualifications);
            foreach ($audiences[$key] as $user) {
                $people[$user->id] ??= ['user' => $user, 'services' => collect()];
                $people[$user->id]['services']->push($service);
            }
        }

        foreach ($people as ['user' => $user, 'services' => $own]) {
            if ($by && $user->is($by)) {
                continue;
            }
            $this->send($user, (new ServicesAnnouncedNotification($own))->onlyVia($mail ? ['mail', 'database'] : ['database']));
            if ($mail) {
                foreach (Guardian::where('user_id', $user->id)->orderBy('name')->get() as $guardian) {
                    $this->send($guardian, new ServicesAnnouncedNotification($own, $user));
                }
            }
        }
    }

    private function send(User|Guardian $to, ServicesAnnouncedNotification $notification): void
    {
        try {
            $to->notify($notification);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
