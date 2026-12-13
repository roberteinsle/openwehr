<?php

namespace App\Notifications;

use App\Services\OrganizationSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Security notice to the Kamerad: a passkey was added to the own account (mail only, like the login mails) */
class PasskeyAddedNotification extends Notification
{
    public function __construct(private readonly string $passkeyName) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Neuer Passkey für deinen Zugang')
            ->greeting('Hallo '.$notifiable->name.',')
            ->line('Für deinen Zugang wurde ein Passkey eingerichtet: „'.$this->passkeyName.'“. Damit kannst du dich ab jetzt ohne Login-Link anmelden.')
            ->line('Warst du das nicht, entferne ihn in der Personalakte unter „Passkeys“ und melde dich bei den Admins.')
            ->action('Zur Personalakte', route('profile'))
            ->salutation(app(OrganizationSettings::class)->salutation());
    }
}
