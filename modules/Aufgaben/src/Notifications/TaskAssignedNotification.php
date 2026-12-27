<?php

namespace Modules\Aufgaben\src\Notifications;

use App\Models\User;
use App\Notifications\Concerns\InApp;
use App\Services\OrganizationSettings;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Aufgaben\src\Models\Task;

/** A Kamerad got a task */
class TaskAssignedNotification extends Notification
{
    use InApp;

    public function __construct(private readonly Task $task, private readonly User $by) {}

    public function toMail(object $notifiable): MailMessage
    {
        $occasion = $this->task->occasionInfo();
        $mail = (new MailMessage)
            ->subject('Neue Aufgabe: '.$this->task->title)
            ->greeting('Hallo '.$notifiable->name.',')
            ->line($this->by->name.' hat dir eine Aufgabe zugewiesen: **'.$this->task->title.'**, fällig bis '.$this->task->due_on->format('d.m.Y').'.');
        if ($occasion) {
            $mail->line('Anlass: '.$occasion['label']);
        }
        if ($this->task->description) {
            $mail->line(MailText::of($this->task->description));
        }

        return $mail->line('Ist sie erledigt, melde es bitte in openwehr.')
            ->action('Aufgabe ansehen', route('aufgaben.show', $this->task))
            ->salutation(app(OrganizationSettings::class)->salutation());
    }
}
