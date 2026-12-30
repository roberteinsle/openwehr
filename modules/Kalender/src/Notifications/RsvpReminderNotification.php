<?php

namespace Modules\Kalender\src\Notifications;

use App\Models\MailTemplate;
use App\Notifications\Concerns\InApp;
use App\Services\MailTemplateRegistry;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Kalender\src\Models\Event;

/** To Kameraden who have not answered yet */
class RsvpReminderNotification extends Notification
{
    use InApp;

    public const TEMPLATE = 'kalender.rsvp_reminder';

    public function __construct(private readonly Event $event) {}

    public static function registerTemplate(MailTemplateRegistry $templates): void
    {
        $templates->register(self::TEMPLATE, 'kalender', 'Erinnerung: Rückmeldung fehlt', 'Geht einmal vor der Frist oder dem Termin an alle, die noch nicht geantwortet haben. Eltern bekommen Betreff und Text mit eigener Anrede und eigenem Button.', [
            'subject' => 'Rückmeldung fehlt: {termin}',
            'greeting' => 'Hallo {name},',
            'body' => 'für **{termin}** ({zeit}) fehlt noch deine Rückmeldung{frist}.',
            'action_label' => 'Jetzt zusagen oder absagen',
        ], [
            'name' => ['Name des Kameraden', 'Hanna Hydrant'],
            'termin' => ['Titel des Termins', 'Übungsdienst'],
            'zeit' => ['Tag und Uhrzeit des Termins', 'Di, 16.03.2027 · 19:00–21:00 Uhr'],
            'frist' => ['„, bitte bis … Uhr“; leer, wenn der Termin keine Frist hat', ', bitte bis 14.03.2027 18:00 Uhr'],
        ], inApp: true);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $deadline = $this->event->rsvp_deadline?->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i');

        return MailTemplate::for(self::TEMPLATE)->toMailMessage([
            'name' => $notifiable->name,
            'termin' => $this->event->title,
            'zeit' => $this->event->timeLabel(),
            'frist' => $deadline ? ', bitte bis '.$deadline.' Uhr' : '',
        ], route('kalender.show', $this->event));
    }
}
