<?php

namespace Modules\Anmeldungen\src\Livewire;

use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Modules\Anmeldungen\src\Models\Form;
use Modules\Anmeldungen\src\Models\FormFile;
use Modules\Anmeldungen\src\Models\Registration;
use Modules\Anmeldungen\src\Services\RegistrationService;

/**
 * One Anmeldung: the Kamerad fills it in (or sees that the Erziehungsberechtigten do); organisers see the
 * Teilnehmerliste with answers and signatures, open, close, remind, print, send the list, add files, copy
 * and delete; Betreuer see the Namensliste with the fields released for them and the files.
 */
class FormView extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $formId;

    public ?int $showId = null;

    public ?string $flash = null;

    /** File to add (Infomappe …) */
    public ?TemporaryUploadedFile $upload = null;

    public bool $uploadForParticipants = false;

    /** Free addresses for "Teilnehmerliste senden" */
    public string $sendTo = '';

    public bool $sendToHelpers = true;

    public function mount(Form $form): void
    {
        $this->formId = $form->id;
        $this->authorizeView();
    }

    public function hydrate(): void
    {
        $this->authorizeView();
    }

    private function form(): Form
    {
        return Form::findOrFail($this->formId);
    }

    private function manager(): bool
    {
        return RegistrationService::canManage(auth()->user());
    }

    /** Organisers see every form; Betreuer theirs; Kameraden open forms meant for them and ones they are registered for */
    private function authorizeView(): void
    {
        $form = $this->form();
        $service = app(RegistrationService::class);
        abort_unless($this->manager() || ($form->status !== 'draft' && ($service->isFor($form, auth()->user())
            || $form->hasHelper(auth()->user())
            || Registration::where('form_id', $form->id)->where('user_id', auth()->id())->exists())), 404);
    }

    private function act(callable $action, string $done): void
    {
        abort_unless($this->manager(), 403);
        $this->resetErrorBag();
        try {
            $result = $action(app(RegistrationService::class), $this->form());
        } catch (ValidationException $e) {
            $this->addError('status', collect($e->errors())->flatten()->first());

            return;
        }
        $this->flash = str_replace(':n', (string) (is_int($result) ? $result : 0), $done);
    }

    public function open(): void
    {
        $this->act(fn ($s, $f) => $s->open($f, auth()->user()), 'Die Anmeldung ist offen. :n Benachrichtigungen verschickt.');
    }

    public function close(): void
    {
        $this->act(fn ($s, $f) => $s->close($f, auth()->user()), 'Die Anmeldung ist geschlossen.');
    }

    public function remind(): void
    {
        $this->act(fn ($s, $f) => $s->remind($f, auth()->user()), ':n Erinnerungen verschickt.');
    }

    public function duplicate(RegistrationService $service): void
    {
        abort_unless($this->manager(), 403);
        $copy = $service->duplicate($this->form(), auth()->user());
        $this->redirectRoute('anmeldungen.edit', $copy);
    }

    public function delete(RegistrationService $service): void
    {
        abort_unless($this->manager(), 403);
        $service->delete($this->form(), auth()->user());
        $this->redirectRoute('anmeldungen.index');
    }

    public function cancelFor(int $registrationId, RegistrationService $service): void
    {
        abort_unless($this->manager(), 403);
        $service->cancel(Registration::where('form_id', $this->formId)->findOrFail($registrationId), auth()->user()->name, asManager: true);
        $this->flash = 'Abgemeldet.';
    }

    public function uploadFile(RegistrationService $service): void
    {
        abort_unless($this->manager(), 403);
        $this->resetErrorBag();
        $this->validate(['upload' => ['required', 'file', 'max:'.FormFile::MAX_KB]],
            ['upload.required' => 'Bitte eine Datei wählen.', 'upload.max' => 'Die Datei ist zu groß (höchstens 10 MB).']);
        try {
            $file = $service->addFile($this->form(), $this->upload, $this->uploadForParticipants, auth()->user());
        } catch (ValidationException $e) {
            $this->addError('upload', collect($e->errors())->flatten()->first());

            return;
        }
        $this->reset('upload', 'uploadForParticipants');
        $this->flash = '„'.$file->filename.'“ hinzugefügt.';
    }

    public function toggleFileForParticipants(int $fileId, RegistrationService $service): void
    {
        abort_unless($this->manager(), 403);
        $file = FormFile::where('form_id', $this->formId)->findOrFail($fileId);
        $service->setFileForParticipants($file, ! $file->for_participants, auth()->user());
    }

    public function deleteFile(int $fileId, RegistrationService $service): void
    {
        abort_unless($this->manager(), 403);
        $service->deleteFile(FormFile::where('form_id', $this->formId)->findOrFail($fileId), auth()->user());
        $this->flash = 'Datei gelöscht.';
    }

    /** "Teilnehmerliste senden": PDF to the Betreuer and the free addresses */
    public function sendList(RegistrationService $service): void
    {
        abort_unless($this->manager(), 403);
        $this->resetErrorBag();
        try {
            $recipients = $service->sendList($this->form(), auth()->user(), $this->sendToHelpers, $this->sendTo);
        } catch (ValidationException $e) {
            $this->addError('sendTo', collect($e->errors())->flatten()->first());

            return;
        }
        $this->sendTo = '';
        $this->flash = 'Teilnehmerliste verschickt an '.count($recipients).' Empfänger.';
    }

    public function render(RegistrationService $service)
    {
        $form = $this->form();
        $manager = $this->manager();
        $user = auth()->user();
        $helperView = ! $manager && $service->mayViewHelperList($form, $user);
        $registrations = $manager ? $form->registrations()->with('user')->get()->sortBy(fn (Registration $r) => [$r->isActive() ? 0 : ($r->isDeclined() ? 2 : 1), $r->user->name])->values() : collect();
        $done = $registrations->pluck('user_id')->all();

        return view('anmeldungen::livewire.form-view', [
            'form' => $form,
            'manager' => $manager,
            'registrations' => $registrations,
            'declined' => $registrations->filter(fn (Registration $r) => $r->isDeclined())->count(),
            'missing' => $manager && $form->status !== 'draft' ? $service->audience($form)->reject(fn ($u) => in_array($u->id, $done, true))->values() : collect(),
            'canRegister' => $form->status !== 'draft' && $service->isFor($form, $user) && ! $form->hasHelper($user),
            'helperView' => $helperView,
            'participants' => $helperView ? $service->participants($form) : collect(),
            'helperFields' => $form->helperFields(),
            'helpers' => $form->helpers()->orderBy('name')->get(),
            'files' => $service->filesFor($form, $user),
            'sends' => $manager ? $form->listSends()->orderByDesc('sent_at')->limit(5)->get() : collect(),
        ])->layout('components.layouts.app', ['title' => $form->title]);
    }
}
