<?php

namespace App\Livewire\Profile;

use App\Models\User;
use App\Services\Impersonation;
use App\Services\PasskeyService;
use App\Support\Demo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Personalakte: the Kamerad's passkeys – add one on this device (resources/js/passkeys.js does the
 * browser part), see name and last use, remove. Signing in by link or code always stays possible.
 */
class Passkeys extends Component
{
    public string $name = '';

    /** Step 1 for the browser; null when refused (the message is in the error bag) */
    public function options(PasskeyService $passkeys): ?array
    {
        $this->resetErrorBag();
        $this->validate(['name' => ['nullable', 'string', 'max:'.PasskeyService::NAME_MAX]], ['name.max' => 'Der Name darf höchstens '.PasskeyService::NAME_MAX.' Zeichen lang sein.']);

        try {
            return $passkeys->registrationOptions($this->user(), request());
        } catch (ValidationException $e) {
            $this->addError('passkey', $e->errors()['passkey'][0] ?? 'Das geht gerade nicht.');

            return null;
        }
    }

    /** Step 2: the browser's new credential */
    public function store(PasskeyService $passkeys, mixed $credential = null): void
    {
        $this->validate(['name' => ['nullable', 'string', 'max:'.PasskeyService::NAME_MAX]]);

        try {
            $passkey = $passkeys->register($this->user(), $this->name, is_array($credential) ? $credential : [], request());
        } catch (ValidationException $e) {
            $this->addError('passkey', $e->errors()['passkey'][0] ?? 'Der Passkey ließ sich nicht speichern.');

            return;
        }

        $this->reset('name');
        session()->flash('passkey_status', 'Passkey „'.$passkey->name.'“ eingerichtet. Auf der Anmeldeseite reicht ab jetzt „Mit Passkey anmelden“.');
    }

    public function remove(PasskeyService $passkeys, int $id): void
    {
        $passkeys->remove($this->user(), $id);
        session()->flash('passkey_status', 'Passkey entfernt. Lösche ihn bei Bedarf auch im Passwort-Manager des Geräts.');
    }

    private function user(): User
    {
        $user = Auth::guard('web')->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(Impersonation $impersonation)
    {
        $user = $this->user();

        return view('livewire.profile.passkeys', [
            'passkeys' => $user->passkeys()->orderByDesc('created_at')->get(),
            'impersonating' => $impersonation->active(),
            'available' => ! Demo::enabled() && $user->hasLogin(),
        ]);
    }
}
