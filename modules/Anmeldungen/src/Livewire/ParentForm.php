<?php

namespace Modules\Anmeldungen\src\Livewire;

use App\Models\User;
use App\Services\ModuleRegistry;
use App\Services\ParentAccess;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Anmeldungen\src\Models\Form;
use Modules\Anmeldungen\src\Models\FormFile;
use Modules\Anmeldungen\src\Services\RegistrationService;

/**
 * Eltern-Bereich, a page of its own: one Anmeldung of the child with the details, the form to fill in and
 * sign, and – once the child is registered – the files meant for participants.
 */
class ParentForm extends Component
{
    #[Locked]
    public int $childId;

    #[Locked]
    public int $formId;

    public function mount(int $child, int $form): void
    {
        $this->childId = $child;
        $this->formId = $form;
        $this->authorizeView();
    }

    public function hydrate(): void
    {
        $this->authorizeView();
    }

    /** Only the own child, and only forms meant for it or ones it is (or was) registered for */
    private function authorizeView(): void
    {
        $child = $this->child();
        $form = $this->form();
        abort_unless(app(ModuleRegistry::class)->isActive(RegistrationService::MODULE) && $form->status !== 'draft'
            && (app(RegistrationService::class)->isFor($form, $child) || $form->registrations()->where('user_id', $child->id)->exists()), 404);
    }

    private function child(): User
    {
        $child = app(ParentAccess::class)->child($this->childId);
        abort_if($child === null, 404);

        return $child;
    }

    private function form(): Form
    {
        return Form::findOrFail($this->formId);
    }

    public function render(RegistrationService $service)
    {
        $child = $this->child();
        $form = $this->form();

        return view('anmeldungen::livewire.parent-form', [
            'child' => $child,
            'form' => $form,
            'files' => $service->isRegistered($form, $child)
                ? FormFile::where('form_id', $form->id)->where('for_participants', true)->orderBy('filename')->get() : collect(),
        ])->layout(Auth::guard('web')->check() ? 'components.layouts.app' : 'components.layouts.parent', ['title' => $form->title.' – '.$child->name]);
    }
}
