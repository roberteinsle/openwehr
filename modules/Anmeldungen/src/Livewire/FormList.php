<?php

namespace Modules\Anmeldungen\src\Livewire;

use Livewire\Component;
use Modules\Anmeldungen\src\Models\Form;
use Modules\Anmeldungen\src\Models\Registration;
use Modules\Anmeldungen\src\Services\RegistrationService;

/**
 * /anmeldungen: the Anmeldungen for the Kamerad with their state (open ones and the ones they are registered
 * for, also by their parents), the ones they go along as Betreuer; organisers see every form by state with the
 * numbers. Children registered by their parents reach the page without module access of their own.
 */
class FormList extends Component
{
    public function render(RegistrationService $service)
    {
        $user = auth()->user();
        abort_unless($service->mayOpen($user), 403);
        $manager = RegistrationService::canManage($user);
        $mine = Registration::where('user_id', $user->id)->get()->keyBy('form_id');
        // As Betreuer: forms that aren't drafts and not over yet
        $helping = Form::whereHas('helpers', fn ($q) => $q->whereKey($user->id))->where('status', '!=', 'draft')
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', now('Europe/Berlin')->toDateString()))
            ->withCount(['registrations as registered_count' => fn ($q) => $q->where('status', 'registered')])->orderBy('starts_on')->get();

        return view('anmeldungen::livewire.form-list', [
            'manager' => $manager,
            'forms' => $forms = $service->formsFor($user)->reject(fn (Form $f) => $helping->contains('id', $f->id))->values(),
            'states' => $forms->mapWithKeys(fn (Form $f) => [$f->id => $service->stateFor($f, $user, $mine->get($f->id), false)]),
            'helping' => $helping,
            'mine' => $mine,
            'all' => $manager ? Form::withCount(['registrations as registered_count' => fn ($q) => $q->where('status', 'registered')])
                ->orderByRaw("case status when 'open' then 0 when 'draft' then 1 else 2 end")->orderByDesc('starts_on')->orderByDesc('id')->get()->groupBy('status') : collect(),
        ])->layout('components.layouts.app', ['title' => 'Anmeldungen']);
    }
}
