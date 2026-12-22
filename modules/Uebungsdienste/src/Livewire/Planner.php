<?php

namespace Modules\Uebungsdienste\src\Livewire;

use App\Models\Group;
use App\Models\User;
use App\Services\RsvpRegistry;
use App\Services\VehicleBookingRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Uebungsdienste\src\Models\Service;
use Modules\Uebungsdienste\src\Models\Swap;
use Modules\Uebungsdienste\src\Services\Announcements;
use Modules\Uebungsdienste\src\Services\ServicePlan;

/**
 * The Übungsdienstplan of a year: the next Dienst on top, the coming ones below (past ones on
 * request). Admins and Übungsdienstplaner change topic and responsible people right in the list (and
 * date, time, place on their own page); everyone else with access swaps their Dienst with another
 * responsible Kamerad, who has to agree. Waiting swaps are shown to everyone. Planners, Vorstand, admins and
 * Betreuer see who answered to a Dienst's Termin (Rückmeldungen, via the core RsvpRegistry).
 * The filter by Abteilung narrows the list, the next Dienst, the print view and the collected announcement.
 */
class Planner extends Component
{
    #[Url(as: 'jahr')]
    public ?int $year = null;

    #[Url(as: 'vergangene', except: false)]
    public bool $showPast = false;

    /** Filter by Abteilung, see Service::matchesGroup */
    #[Url(as: 'abteilung', except: '')]
    public string $group = '';

    public ?string $flash = null;

    /** The own Dienst a swap is being asked for, and the chosen "serviceId:userId" */
    public ?int $swapFrom = null;

    public string $swapWith = '';

    /** "Neue Dienste ankündigen": also by mail (otherwise bell and push only), now or at a time (Berlin) */
    public string $announceMail = '1';

    public string $announceWhen = 'now';

    public string $announceAt = '';

    public function mount(): void
    {
        $this->year ??= ServicePlan::today()->year;
        $this->flash = session('uebungsdienste.flash');
    }

    private function service(int $id): Service
    {
        return ServicePlan::visibleTo(auth()->user())->findOrFail($id);
    }

    public function saveTopic(int $serviceId, ?string $topic, ServicePlan $plan): void
    {
        $this->attempt(fn () => $plan->setTopic($this->service($serviceId), $topic, auth()->user()));
    }

    public function addResponsible(int $serviceId, $userId, ServicePlan $plan): void
    {
        if (! $userId) {
            return;
        }

        $this->attempt(fn () => $plan->addResponsible($this->service($serviceId), User::findOrFail((int) $userId), auth()->user()));
    }

    public function removeResponsible(int $serviceId, int $userId, ServicePlan $plan): void
    {
        $this->attempt(fn () => $plan->removeResponsible($this->service($serviceId), $userId, auth()->user()));
    }

    public function startSwap(int $serviceId): void
    {
        $this->resetErrorBag();
        $this->swapFrom = $this->swapFrom === $serviceId ? null : $serviceId;
        $this->swapWith = '';
    }

    /** Vorstand, Übungsdienstplaner, admins: swap topic and responsible people of two Dienste at once */
    public function exchange(ServicePlan $plan): void
    {
        $otherId = (int) $this->swapWith;
        if (! $otherId) {
            $this->addError('plan', 'Bitte wählen, mit welchem Dienst getauscht wird.');

            return;
        }
        $this->attempt(function () use ($plan, $otherId) {
            $a = $this->service((int) $this->swapFrom);
            $b = $this->service($otherId);
            $plan->exchange(auth()->user(), $a, $b);
            $this->flash = 'Getauscht: '.$a->dateLabel().' und '.$b->dateLabel().' – die Verantwortlichen sind benachrichtigt.';
            $this->reset('swapFrom', 'swapWith');
        });
    }

    public function requestSwap(ServicePlan $plan): void
    {
        [$otherId, $userId] = array_map('intval', explode(':', $this->swapWith.':0'));
        if (! $otherId || ! $userId) {
            $this->addError('plan', 'Bitte wählen, mit wem du tauschen möchtest.');

            return;
        }
        $this->attempt(function () use ($plan, $otherId, $userId) {
            $swap = $plan->requestSwap(auth()->user(), $this->service((int) $this->swapFrom), $this->service($otherId), User::findOrFail($userId));
            $this->flash = 'Tausch angefragt – '.$swap->targetUser->name.' bekommt eine Nachricht und muss zustimmen.';
            $this->reset('swapFrom', 'swapWith');
        });
    }

    public function answerSwap(int $swapId, bool $accept, ServicePlan $plan): void
    {
        $this->attempt(function () use ($plan, $swapId, $accept) {
            $plan->answerSwap(auth()->user(), Swap::findOrFail($swapId), $accept);
            $this->flash = $accept ? 'Getauscht.' : 'Tausch abgelehnt.';
        });
    }

    public function withdrawSwap(int $swapId, ServicePlan $plan): void
    {
        $this->attempt(function () use ($plan, $swapId) {
            $plan->withdrawSwap(auth()->user(), Swap::findOrFail($swapId));
            $this->flash = 'Tauschanfrage zurückgezogen.';
        });
    }

    /** Planners: one collected message about the Dienste nobody was told about yet, now or at the chosen time */
    public function announce(Announcements $announcements): void
    {
        $this->attempt(function () use ($announcements) {
            $user = auth()->user();
            // With a filter only the Dienste of that Abteilung, as the box says
            $label = $this->group !== '' ? (ServicePlan::groupOptions($user)[$this->group] ?? '').': ' : '';
            if ($this->announceWhen === 'later') {
                $at = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $this->announceAt) ? (Carbon::createFromFormat('!Y-m-d\TH:i', $this->announceAt, 'Europe/Berlin') ?: null) : null;
                if (! $at) {
                    throw ValidationException::withMessages(['announce' => 'Bitte einen Zeitpunkt wählen.']);
                }
                $count = $announcements->schedule($user, $at, $this->announceMail === '1', $this->group);
                $this->flash = $label.($count === 1 ? '1 Dienst wird' : $count.' Dienste werden').' am '.$at->format('d.m.Y').' um '.$at->format('H:i').' Uhr angekündigt.';
            } else {
                $count = $announcements->announceNow($user, $this->announceMail === '1', $this->group);
                $this->flash = $label.($count === 1 ? '1 Dienst' : $count.' Dienste').' angekündigt – die Kameraden sind benachrichtigt.';
            }
            $this->reset('announceWhen', 'announceAt');
        });
    }

    public function cancelAnnouncement(Announcements $announcements): void
    {
        $this->attempt(function () use ($announcements) {
            $announcements->unschedule(auth()->user(), $this->group);
            $this->flash = 'Geplante Ankündigung aufgehoben – die Dienste bleiben „noch nicht angekündigt“.';
        });
    }

    public function render(ServicePlan $plan)
    {
        $user = auth()->user();
        $today = ServicePlan::today();
        $visible = ServicePlan::visibleTo($user);
        $all = (clone $visible)->with(['responsible', 'ownerGroup', 'vehicles', 'files'])->whereYear('date', $this->year)->orderBy('date')->orderBy('starts_at')->get();
        // An Abteilung from an old link, or whose last Dienst is gone: show the whole plan
        $groupOptions = ServicePlan::groupOptions($user);
        if (! array_key_exists($this->group, $groupOptions)) {
            $this->group = '';
        }
        $filtered = $all->filter(fn (Service $s) => $s->matchesGroup($this->group))->values();
        $past = $filtered->filter(fn (Service $s) => $s->date->lt($today));
        $years = (clone $visible)->selectRaw('distinct extract(year from date)::int as y')->pluck('y')->push($today->year)->push($this->year)->unique()->sort()->values();
        $swaps = Swap::with(['requester', 'targetUser', 'service', 'targetService'])->where('status', 'pending')
            ->where(fn ($q) => $q->whereIn('service_id', $all->pluck('id'))->orWhereIn('target_service_id', $all->pluck('id')))->get();

        $services = $this->showPast ? $filtered : $filtered->diff($past)->values();
        $rsvp = app(RsvpRegistry::class);
        $announcements = app(Announcements::class);
        $allPending = $announcements->pendingFor($user);
        $pending = $allPending->filter(fn (Service $s) => $s->matchesGroup($this->group))->values();

        return view('uebungsdienste::livewire.planner', [
            'services' => $services,
            'groupOptions' => $groupOptions,
            // A Betreuer function without a Jugendabteilung in the member data shows (almost) nothing: say why
            'betreuerWithoutGroup' => ServicePlan::isOnlyBetreuer($user) && ServicePlan::betreuerGroups($user) === [],
            'groups' => Group::orderBy('sort_order')->orderBy('name')->get(),
            // Who answered to the Dienst's Termin, for planners, Vorstand, admins and the Betreuer of its Abteilung
            'responses' => $services->filter(fn (Service $s) => $s->rsvp && $s->event_id && ServicePlan::mayViewResponses($user, $s))
                ->mapWithKeys(fn (Service $s) => [$s->id => $rsvp->responses($s->event_id)])->filter()->all(),
            'pastCount' => $past->count(),
            'years' => $years,
            'next' => $plan->next($user, $this->group),
            'today' => $today,
            'people' => User::active()->orderBy('name')->pluck('name', 'id'),
            'planner' => ServicePlan::canPlan($user),
            'editable' => $all->filter(fn (Service $s) => ServicePlan::mayEdit($user, $s))->pluck('id')->all(),
            'swaps' => $swaps,
            'exchanger' => ServicePlan::canExchange($user),
            // The Vorstand swaps with any other coming Dienst
            'exchangeOptions' => $this->swapFrom && ServicePlan::canExchange($user) ? (clone $visible)->with('responsible')->whereDate('date', '>=', $today)->whereKeyNot($this->swapFrom)
                ->orderBy('date')->orderBy('starts_at')->get()->mapWithKeys(fn (Service $s) => [$s->id => $s->dateLabel().' – '.($s->topic ? Str::limit($s->topic, 40) : 'Thema offen')
                    .' – '.($s->responsible->isNotEmpty() ? $s->responsible->pluck('name')->implode(', ') : 'niemand')]) : collect(),
            // Whom the own Dienst can be swapped with: coming Dienste with someone else responsible
            'swapOptions' => $this->swapFrom ? (clone $visible)->with('responsible')->whereDate('date', '>=', $today)->whereKeyNot($this->swapFrom)
                ->orderBy('date')->orderBy('starts_at')->get()->reject(fn (Service $s) => $s->responsible->contains('id', $user->id))
                ->flatMap(fn (Service $s) => $s->responsible->mapWithKeys(fn (User $u) => [$s->id.':'.$u->id => $s->dateLabel().' – '.$u->name])) : collect(),
            'vehicleNames' => app(VehicleBookingRegistry::class)->vehicles(),
            // Coming Dienste of the planner's Abteilungen nobody was told about yet, whom a message reaches, and planned sends
            'pending' => $pending,
            'pendingElsewhere' => $allPending->count() - $pending->count(),
            'pendingAudience' => $announcements->audienceNames($pending),
            // Filtered by an Abteilung: Dienste that are for others too, who get the message as well
            'pendingShared' => str_starts_with($this->group, 'g') ? $pending->filter(fn (Service $s) => array_diff($s->group_ids ?? [], [(int) substr($this->group, 1)]) !== []) : collect(),
            'planned' => $announcements->planned($pending),
        ]);
    }

    /** Runs a change and shows its validation message */
    private function attempt(callable $change): void
    {
        $this->resetErrorBag();

        try {
            $change();
        } catch (ValidationException $e) {
            $this->addError('plan', collect($e->errors())->flatten()->first());
        }
    }
}
