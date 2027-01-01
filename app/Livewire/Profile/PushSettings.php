<?php

namespace App\Livewire\Profile;

use App\Models\PushSubscription;
use App\Services\PushService;
use App\Support\DeviceName;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/** Profil: push notifications on this device, and the devices that get them */
class PushSettings extends Component
{
    public ?string $flash = null;

    public bool $flashFailed = false;

    public function subscribe(array $subscription, ?string $userAgent = null): void
    {
        try {
            app(PushService::class)->subscribe(auth()->user(), $subscription, DeviceName::from($userAgent), session()->getId());
        } catch (ValidationException $e) {
            $this->addError('push', collect($e->errors())->flatten()->first());
        }
    }

    public function unsubscribe(string $endpoint): void
    {
        app(PushService::class)->unsubscribe(auth()->user(), $endpoint);
    }

    public function remove(int $id): void
    {
        PushSubscription::where('user_id', auth()->id())->whereKey($id)->delete();
        $this->flash = 'Gerät entfernt.';
    }

    public function test(PushService $push): void
    {
        $sent = $push->toUser(auth()->user(), 'Test von openwehr', 'So sehen Push-Benachrichtigungen auf diesem Gerät aus.', route('profile'));
        $this->flashFailed = ! $sent;
        $this->flash = $sent ? 'Test an '.$sent.' '.($sent === 1 ? 'Gerät' : 'Geräte').' geschickt.' : 'Kein Gerät hat die Nachricht angenommen.';
    }

    public function render(PushService $push)
    {
        return view('livewire.profile.push-settings', [
            'publicKey' => $push->publicKey(),
            'devices' => PushSubscription::where('user_id', auth()->id())->latest()->get(),
        ]);
    }
}
