<?php

namespace App\Notifications;

use App\Models\User;
use App\Services\OrganizationSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To an Erziehungsberechtigte(r): the child set up an own login with the Zugangsblatt. The child only ticked that
 * the parents agree, so they hear about it themselves and can object. The child's address is not in the mail.
 */
class ChildAccessGuardianNotification extends Notification
{
    public function __construct(private readonly User $child) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $org = app(OrganizationSettings::class);
        $privacy = $org->privacyUrl();

        $mail = (new MailMessage)
            ->subject($this->child->name.' hat jetzt einen eigenen Zugang')
            ->greeting('Hallo '.$notifiable->name.',')
            ->line('**'.$this->child->name.'** hat mit dem Zugangsblatt einen eigenen Zugang zur App der '.$org->name().' eingerichtet und dabei angegeben, dass ihr einverstanden seid.')
            ->line('Stimmt das, müsst ihr nichts tun. Seid ihr nicht einverstanden, sagt bitte der Leitung der Jugendabteilung Bescheid. Der Zugang wird dann gesperrt, ohne Nachteile für euer Kind.')
            ->action('Zum Eltern-Bereich', route('parents.child', $this->child));

        if ($privacy !== null) {
            $mail->line('Welche Daten die Wehr verarbeitet, steht in den [Datenschutzhinweisen]('.$privacy.').');
        }

        return $mail->salutation($org->salutation());
    }
}
