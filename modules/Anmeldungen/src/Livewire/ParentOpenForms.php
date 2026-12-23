<?php

namespace Modules\Anmeldungen\src\Livewire;

use App\Services\ParentAccess;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Anmeldungen\src\Services\RegistrationService;

/** Eltern-Bereich, "Zu erledigen": the Anmeldungen the parents can still make for the child; a tap opens the page to fill in and sign (ParentForm) */
class ParentOpenForms extends Component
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

        return view('anmeldungen::livewire.parent-open-forms', ['child' => $child, 'forms' => $service->awaitingFor($child)]);
    }
}
