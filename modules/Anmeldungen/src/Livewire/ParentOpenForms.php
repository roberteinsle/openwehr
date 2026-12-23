<?php

namespace Modules\Anmeldungen\src\Livewire;

use App\Services\ParentAccess;
use App\Services\ParentRegistry;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Anmeldungen\src\Models\Form;
use Modules\Anmeldungen\src\Services\RegistrationService;

/** Eltern-Bereich, "Zu erledigen": the Anmeldungen the parents can still make for the child; a tap opens the page to fill in and sign (ParentForm), "Kommt nicht" answers right here */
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

    public function decline(int $formId, RegistrationService $service): void
    {
        $this->resetErrorBag();
        $access = app(ParentAccess::class);
        $child = $access->child($this->childId);
        $guardian = $child !== null ? $access->guardianFor($child) : null;
        abort_if($child === null || $guardian === null, 404);
        $form = Form::findOrFail($formId);
        // Drafts and forms for others look as if they didn't exist
        abort_unless($form->status !== 'draft' && $service->isFor($form, $child), 404);
        try {
            $service->decline($form, $child, $guardian);
        } catch (ValidationException $e) {
            $this->addError('form', collect($e->errors())->flatten()->first());
        }
        $this->dispatch(ParentRegistry::CHANGED);
    }

    public function render(RegistrationService $service)
    {
        $child = app(ParentAccess::class)->child($this->childId);
        abort_if($child === null, 404);

        return view('anmeldungen::livewire.parent-open-forms', ['child' => $child, 'forms' => $service->awaitingFor($child)]);
    }
}
