<?php

namespace Modules\Kalender\src\Notifications;

use App\Models\DressCode;
use App\Models\Place;
use App\Notifications\Concerns\InApp;
use App\Services\OrganizationSettings;
use App\Support\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Kalender\src\Models\Event;

class EventCreatedNotification extends Notification
{
    use InApp;

    public function __construct(private readonly Event $event, private readonly int $count = 1) {}

    public function toMail(object $notifiable): MailMessage
    {
        $event = $this->event;
        $mail = (new MailMessage)
            ->subject('Neuer Termin: '.$event->title)
            ->greeting('Hallo '.$notifiable->name.',')
            ->line('**'.$event->typeLabel().': '.$event->title.'**')
            ->line($event->timeLabel().($this->count > 1 ? ' – und '.($this->count - 1).' weitere Termine dieser Reihe' : ''));
        if ($audience = $event->audienceLabel()) {
            $mail->line('Für: '.$audience);
        }

        // A free Ort named like a saved place gets its address and route too, like on the Termin page
        $place = $event->place ?? Place::forLocation($event->location);
        if ($place) {
            // The route as a link of its own below the Ort; plain-text mails keep the URL in the Markdown
            $mail->line('Ort: '.$place->label())
                ->line('[Navigation starten]('.$place->navigationUrl().')');
        } elseif ($event->location) {
            $mail->line('Ort: '.$event->location);
        }
        if ($event->partners) {
            $mail->line('Gemeinsam mit '.$event->partners);
        }
        if ($dress = DressCode::names($event->dress_code_ids)) {
            $mail->line('Kleidung: '.implode(', ', $dress));
        }
        if ($event->description) {
            // Markdown (e.g. the Hinweise of an Übungsdienst); line breaks stay, which line() would join
            $mail->line(Markdown::html($event->description));
        }
        if ($event->rsvp) {
            $mail->line('Bitte gib eine Rückmeldung'.($event->rsvp_deadline ? ' bis '.$event->rsvp_deadline->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i').' Uhr' : '').'.');
        }

        return $mail->action($event->rsvp ? 'Zum Termin und zur Rückmeldung' : 'Zum Termin', route('kalender.show', $event))
            ->salutation(app(OrganizationSettings::class)->salutation());
    }
}
