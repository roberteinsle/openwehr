<?php

namespace Modules\Kleiderkammer\src\Notifications;

use App\Models\User;
use App\Services\OrganizationSettings;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Modules\Kleiderkammer\src\Models\EquipmentMessage;

/** To an Erziehungsberechtigte(r): the child's Ausrüstung should be washed at home – report it in the Eltern-Bereich */
class WashOrderGuardianNotification extends Notification
{
    /** @param  Collection<int, EquipmentMessage>  $orders */
    public function __construct(private readonly User $child, private readonly User $by, private readonly Collection $orders, private readonly string $note) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Bitte waschen: Ausrüstung von '.$this->child->name)
            ->greeting('Hallo '.$notifiable->name.',')
            ->line($this->by->name.' bittet darum, die Ausrüstung von **'.$this->child->name.'** zu waschen: '.$this->orders->pluck('item_label')->implode(', ').'.');
        if ($this->note !== '') {
            $mail->line(MailText::of('Hinweis: '.$this->note));
        }

        return $mail->line('Wenn alles gewaschen ist, meldet es bitte im Eltern-Bereich unter „Ausrüstung“ mit „Gewaschen“.')
            ->action('Zum Eltern-Bereich', route('parents.child', $this->child))
            ->line('Anmeldung im Eltern-Bereich mit dieser E-Mail-Adresse.')
            ->salutation(app(OrganizationSettings::class)->salutation());
    }
}
