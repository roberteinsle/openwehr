<?php

namespace App\Notifications;

use App\Services\OrganizationSettings;
use App\Services\YouthAccess;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** To the address typed in after scanning a Zugangsblatt: opening the link confirms it and signs in. Mail only */
class AccessConfirmNotification extends Notification
{
    /** @param  ?string  $parent  the name of the parent; null when the child itself signs up */
    public function __construct(private readonly string $child, private readonly ?string $parent, private readonly string $rawToken, private readonly Carbon $expiresAt) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $org = app(OrganizationSettings::class);

        return (new MailMessage)
            ->subject('Dein Zugang bei '.$org->shortName().' – bitte bestätigen')
            ->greeting('Hallo '.($this->parent ?? $this->child).',')
            ->line($this->parent !== null
                ? 'mit diesem Link bestätigst du deine E-Mail-Adresse und kommst in den Eltern-Bereich für '.$this->child.'.'
                : 'mit diesem Link bestätigst du deine E-Mail-Adresse und meldest dich zum ersten Mal an.')
            ->action('Bestätigen und anmelden', route('youth-access.confirm', ['token' => $this->rawToken]))
            ->line('Der Link gilt bis '.$this->expiresAt->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i').' Uhr (höchstens '.YouthAccess::CONFIRM_HOURS.' Stunden) und nur einmal. Danach meldest du dich jederzeit mit dieser E-Mail-Adresse an, ohne Passwort.')
            ->line('Du hast nichts angefordert? Dann hat sich jemand vertippt – ignoriere diese E-Mail einfach.')
            ->salutation($org->salutation());
    }
}
