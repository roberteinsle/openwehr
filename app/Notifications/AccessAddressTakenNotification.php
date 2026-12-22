<?php

namespace App\Notifications;

use App\Models\AccessCode;
use App\Services\OrganizationSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Someone typed in an address that already has a login. The page answers as always (no hint who is known);
 * only the owner of the address learns why no link comes. Mail only
 */
class AccessAddressTakenNotification extends Notification
{
    public function __construct(private readonly string $person, private readonly string $kind) {}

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
            ->line('diese E-Mail-Adresse wurde gerade für '.($this->kind === AccessCode::PARENT ? 'den Eltern-Zugang zu ' : 'den Zugang von ').$this->person.' eingetragen. Sie wird bei '.$org->shortName().' aber schon verwendet.')
            ->line(match ($this->kind) {
                AccessCode::PARENT => 'Eltern brauchen eine andere Adresse als ihr Kind. Bitte scannt den QR-Code „Für Eltern“ noch einmal und tragt eure eigene Adresse ein.',
                AccessCode::MEMBER => 'Jeder Kamerad braucht eine eigene Adresse. Bitte scanne den QR-Code auf deinem Blatt noch einmal und trag eine andere ein. Hast du dich mit dieser Adresse schon einmal angemeldet, melde dich einfach wieder damit an.',
                default => 'Jedes Kind braucht eine eigene Adresse. Ohne eigene Adresse reicht der Zugang der Eltern: Dafür ist der QR-Code „Für Eltern“ auf dem Blatt.',
            })
            ->action('Zur Anmeldung', route('auth.magic-link.form'))
            ->salutation($org->salutation());
    }
}
