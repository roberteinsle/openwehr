<?php

namespace Modules\Aufgaben\src\Notifications;

use App\Notifications\Concerns\InApp;
use App\Services\OrganizationSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Aufgaben\src\Models\Task;

/** Reminder of an open task: shortly before the due date, or once after it has passed */
class TaskReminderNotification extends Notification
{
    use InApp;

    public function __construct(private readonly Task $task, private readonly bool $overdue) {}

    public function toMail(object $notifiable): MailMessage
    {
        $due = $this->task->due_on->format('d.m.Y');

        return (new MailMessage)
            ->subject(($this->overdue ? 'Aufgabe überfällig: ' : 'Erinnerung an Aufgabe: ').$this->task->title)
            ->greeting('Hallo '.$notifiable->name.',')
            ->line($this->overdue
                ? 'die Aufgabe **'.$this->task->title.'** war bis '.$due.' fällig und ist noch nicht als erledigt gemeldet.'
                : 'die Aufgabe **'.$this->task->title.'** ist bis '.$due.' fällig.')
            ->line('Ist sie erledigt, melde es bitte in openwehr. Klappt es nicht, sag bitte rechtzeitig Bescheid.')
            ->action('Aufgabe ansehen', route('aufgaben.show', $this->task))
            ->salutation(app(OrganizationSettings::class)->salutation());
    }
}
