<?php

namespace App\Notifications;

use App\Services\OrganizationSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Someone typed in an address that already has a login. The page answers as always (no hint who is known);
 * only the owner of the address learns why no link comes. Mail only
 */
class AccessAddressTakenNotification extends Notification
{
    public function __construct(private readonly string $child, private readonly bool $forParents) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $org = app(OrganizationSettings::class);

        return (new MailMessage)
            ->subject('Diese E-Mail-Adresse hat schon einen Zugang')
            ->greeting('Hallo,')
            ->line('diese E-Mail-Adresse wurde gerade für '.($this->forParents ? 'den Eltern-Zugang zu '.$this->child : 'den Zugang von '.$this->child).' eingetragen. Sie wird bei '.$org->shortName().' aber schon verwendet.')
            ->line($this->forParents
                ? 'Eltern brauchen eine andere Adresse als ihr Kind. Bitte scannt den QR-Code „Für Eltern“ noch einmal und tragt eure eigene Adresse ein.'
                : 'Jedes Kind braucht eine eigene Adresse. Ohne eigene Adresse reicht der Zugang der Eltern: Dafür ist der QR-Code „Für Eltern“ auf dem Blatt.')
            ->action('Zur Anmeldung', route('auth.magic-link.form'))
            ->salutation($org->salutation());
    }
}
