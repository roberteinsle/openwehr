<?php

namespace Modules\Fahrzeugbuchung\src\Notifications;

use App\Models\MailTemplate;
use App\Notifications\Concerns\InApp;
use App\Services\MailTemplateRegistry;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Modules\Fahrzeugbuchung\src\Models\Booking;

/** Sent an hour before a booking ends; the text is editable in the admin (MailTemplate) */
class BookingEndReminderNotification extends Notification
{
    use InApp;

    public const TEMPLATE = 'booking_end_reminder';

    public function __construct(private readonly Booking $booking) {}

    public static function registerTemplate(MailTemplateRegistry $templates): void
    {
        $templates->register(self::TEMPLATE, 'fahrzeugbuchung', 'Erinnerung: Buchung endet bald', 'Geht eine Stunde vor dem Ende einer Buchung an die Person, die gebucht hat.', [
            'subject' => 'Erinnerung: Deine Buchung von {fahrzeug} endet um {ende_uhrzeit} Uhr',
            'greeting' => 'Hallo {name},',
            'body' => "deine Reservierung für **{fahrzeug}** („{zweck}“) endet in {restzeit}, um **{ende_uhrzeit} Uhr**. Danach ist das Fahrzeug wieder für andere Kameraden buchbar.\n\n"
                ."Bitte stelle sicher, dass das Fahrzeug rechtzeitig wieder zurück ist.\n\n"
                .'Ist das Fahrzeug schon zurück? Dann melde es bitte über den Button zurück – so ist es schon früher für andere frei.',
            'action_label' => 'Fahrzeug ist schon zurück',
        ], [
            'name' => ['Name der buchenden Person', 'Hanna Hydrant'],
            'fahrzeug' => ['Fahrzeugname', 'MTW'],
            'zweck' => ['Zweck der Buchung', 'Fahrt zum Lehrgang'],
            'beginn' => ['Beginn mit Datum und Uhrzeit', '14. März 2027, 08:00 Uhr'],
            'ende' => ['Ende mit Datum und Uhrzeit', '14. März 2027, 14:00 Uhr'],
            'ende_uhrzeit' => ['Uhrzeit des Endes', '14:00'],
            'restzeit' => ['Zeit bis zum Ende, z. B. „einer Stunde“ oder „40 Minuten“', 'einer Stunde'],
        ], actionOptional: true, inApp: true);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MailTemplate::for(self::TEMPLATE)->toMailMessage([
            'name' => $notifiable->name,
            'fahrzeug' => $this->booking->vehicle->name,
            'zweck' => $this->booking->purpose,
            'beginn' => BookingSummary::dateTime($this->booking->starts_at),
            'ende' => BookingSummary::dateTime($this->booking->ends_at),
            'ende_uhrzeit' => $this->booking->ends_at->setTimezone('Europe/Berlin')->format('H:i'),
            'restzeit' => $this->timeLeft(),
        ], URL::temporarySignedRoute('fahrzeugbuchung.bookings.return', $this->booking->ends_at->copy()->addDay(), ['booking' => $this->booking]));
    }

    /** The signed return link only holds under the address it was made for; "Meine Buchungen" has the button too */
    public function inApp(object $notifiable): array
    {
        return ['url' => route('fahrzeugbuchung.my-bookings')];
    }

    /** Usually an hour; less when the booking was created or extended shortly before its end */
    private function timeLeft(): string
    {
        $minutes = (int) ceil(now()->diffInSeconds($this->booking->ends_at) / 60);

        return $minutes >= 55 ? 'einer Stunde' : $minutes.' Minuten';
    }
}
