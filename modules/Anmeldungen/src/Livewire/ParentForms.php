<?php

namespace Modules\Anmeldungen\src\Livewire;

use App\Services\ParentAccess;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Anmeldungen\src\Models\Form;
use Modules\Anmeldungen\src\Models\Registration;
use Modules\Anmeldungen\src\Services\RegistrationService;

/** Eltern-Bereich: the child's Anmeldungen until they are over, each with its state; a tap opens its page (ParentForm). Those still to be made are in "Zu erledigen" (ParentOpenForms) */
class ParentForms extends Component
{
    #[Locked]
    public int $childId;

    public function mount(): void
    {
        abort_unless(app(ParentAccess::class)->child($this->childId) !== null, 404);
    }

    public function hydrate(): void
    {
        $this->mount();
    }

    public function render(RegistrationService $service)
    {
        $child = app(ParentAccess::class)->child($this->childId);
        abort_if($child === null, 404);
        $forms = $service->settledFor($child);
        $registrations = Registration::where('user_id', $child->id)->whereIn('form_id', $forms->pluck('id'))->get()->keyBy('form_id');
        $states = $forms->mapWithKeys(function (Form $f) use ($service, $child, $registrations) {
            $state = $service->stateFor($f, $child, $registrations->get($f->id));

            // "Von deinen Eltern angemeldet" is worded for the child
            return [$f->id => $registrations->get($f->id)?->isActive() ? ['label' => 'Angemeldet'] + $state : $state];
        });

        return view('anmeldungen::livewire.parent-forms', ['forms' => $forms, 'child' => $child, 'states' => $states]);
    }
}
