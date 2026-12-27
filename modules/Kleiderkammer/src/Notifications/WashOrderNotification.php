<?php

namespace Modules\Kleiderkammer\src\Notifications;

use App\Models\User;
use App\Notifications\Concerns\InApp;
use App\Services\OrganizationSettings;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Modules\Kleiderkammer\src\Models\EquipmentMessage;

/** To the member: Betreuer, Jugendwart or Kleiderwart ask to wash issued items at home and report it */
class WashOrderNotification extends Notification
{
    use InApp;

    /** @param  Collection<int, EquipmentMessage>  $orders */
    public function __construct(private readonly User $by, private readonly Collection $orders, private readonly string $note) {}

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Bitte waschen: '.$this->summary())
            ->greeting('Hallo '.$notifiable->name.',')
            ->line($this->by->name.' bittet dich, deine Ausrüstung zu waschen: '.$this->orders->pluck('item_label')->implode(', ').'.');
        if ($this->note !== '') {
            $mail->line(MailText::of('Hinweis: '.$this->note));
        }

        return $mail->line('Wenn alles gewaschen ist, tippe unter „Meine Ausrüstung“ auf „Gewaschen“.')
            ->action('Meine Ausrüstung', route('kleiderkammer.index'))
            ->salutation(app(OrganizationSettings::class)->salutation());
    }

    private function summary(): string
    {
        $n = $this->orders->count();

        return $n === 1 ? $this->orders->first()->item_label : $n.' Teile';
    }
}
