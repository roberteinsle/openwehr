<?php

namespace Modules\Anmeldungen\src\Livewire;

use App\Services\ParentAccess;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Anmeldungen\src\Models\FormFile;
use Modules\Anmeldungen\src\Services\RegistrationService;

/**
 * Eltern-Bereich, on top: the Veranstaltung the child is registered for, from some days before the start
 * until the end – Ablauf, Ort with the route, Zeiten, Betreuer and the files meant for participants.
 */
class ParentEvent extends Component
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
        $forms = $service->currentFor($child, asHelper: false);
        $files = FormFile::whereIn('form_id', $forms->pluck('id'))->where('for_participants', true)->orderBy('filename')->get()->groupBy('form_id');

        return view('anmeldungen::livewire.parent-event', ['forms' => $forms, 'child' => $child, 'files' => $files]);
    }
}
