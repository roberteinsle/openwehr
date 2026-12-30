<?php

namespace App\Notifications;

use App\Models\MailTemplate;
use App\Services\MailTemplateRegistry;
use App\Services\OrganizationSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** Mail only: the Einladung link is a login link and never goes to the bell */
class InvitationNotification extends Notification
{
    public const TEMPLATE = 'invitation';

    public function __construct(private readonly string $url, private readonly Carbon $expiresAt, private readonly string $from) {}

    public static function registerTemplate(MailTemplateRegistry $templates): void
    {
        $templates->register(self::TEMPLATE, null, 'Einladung neuer Kameraden', 'Geht raus, wenn du bei einem Kameraden „Einladung“ per E-Mail schickst.', [
            'subject' => 'Willkommen bei {wehr} – deine Einladung',
            'greeting' => 'Hallo {name},',
            'body' => '{absender} lädt dich zu openwehr ein – Termine, Mitteilungen, deine Personalakte und mehr, auf dem Handy und ohne Passwort.',
            'action_label' => 'Jetzt anmelden',
        ], [
            'name' => ['Name des eingeladenen Kameraden', 'Hanna Hydrant'],
            'wehr' => ['Kurzname der Wehr aus den Einstellungen', 'FF Musterstadt'],
            'absender' => ['Wer die Einladung schickt', 'Bernd Blaulicht'],
            'gueltig_bis' => ['Ablauf des Links mit Datum und Uhrzeit', '14.03.2027 19:30'],
        ], fixed: ['Der Link gilt bis {gueltig_bis} Uhr und nur einmal. Danach meldest du dich jederzeit mit deiner E-Mail-Adresse an.']);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MailTemplate::for(self::TEMPLATE)->toMailMessage([
            'name' => $notifiable->name,
            'wehr' => app(OrganizationSettings::class)->shortName(),
            'absender' => $this->from,
            'gueltig_bis' => $this->expiresAt->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i'),
        ], $this->url);
    }
}
