<?php

namespace Modules\Aufgaben\src\Notifications;

use App\Models\User;
use App\Notifications\Concerns\InApp;
use App\Services\OrganizationSettings;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Aufgaben\src\Models\Task;

/** The creator (and once all is done the Vorstand or Jugendwarte): a part of a task or the whole task is done */
class TaskDoneNotification extends Notification
{
    use InApp;

    public function __construct(private readonly Task $task, private readonly User $by, private readonly ?string $note, private readonly bool $finished) {}

    public function toMail(object $notifiable): MailMessage
    {
        $progress = $this->task->progressLabel();
        $mail = (new MailMessage)
            ->subject(($this->finished ? 'Aufgabe erledigt: ' : 'Teil erledigt: ').$this->task->title)
            ->greeting('Hallo '.$notifiable->name.',')
            ->line(match (true) {
                $this->finished && ! $this->task->isAssigned($this->by) => $this->by->name.' hat die Aufgabe **'.$this->task->title.'** für alle als erledigt gemeldet.',
                $this->finished => $this->by->name.' hat die Aufgabe **'.$this->task->title.'** als erledigt gemeldet'.($progress ? ' – damit ist sie ganz erledigt' : '').'.',
                default => $this->by->name.' hat den eigenen Teil der Aufgabe **'.$this->task->title.'** erledigt ('.$progress.').',
            });
        if ($this->note) {
            $mail->line(MailText::of('Notiz: '.$this->note));
        }
        if (! $this->finished && ($open = $this->task->openAssignees())->isNotEmpty()) {
            $mail->line('Noch offen bei: '.$open->pluck('name')->join(', ').'.');
        }

        return $mail->action('Aufgabe ansehen', route('aufgaben.show', $this->task))
            ->salutation(app(OrganizationSettings::class)->salutation());
    }
}
