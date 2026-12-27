<?php

namespace Modules\Warnungen\src\Notifications;

use App\Notifications\Concerns\InApp;
use App\Services\OrganizationSettings;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use Modules\Warnungen\src\Models\Warning;

/** A new (or raised) warning for the Wehr's area: bell and push, mail from the chosen level on */
class WarningNotification extends Notification
{
    use InApp;

    public function __construct(private readonly Warning $warning, private readonly bool $raised = false) {}

    public function toMail(object $notifiable): MailMessage
    {
        $w = $this->warning;
        $mail = (new MailMessage)
            ->subject(($this->raised ? 'Verschärft: ' : '').$w->levelLabel().' – '.Str::limit($w->title, 120))
            ->greeting('Hallo '.$notifiable->name.',')
            ->line($w->sourceLabel().' meldet: '.$w->title.($w->expires_at ? ' (bis '.$w->expires_at->timezone('Europe/Berlin')->format('d.m. H:i').' Uhr)' : '').'.');
        if ($w->description) {
            $mail->line(MailText::of(Str::limit($w->description, 1500)));
        }
        if ($w->instruction) {
            $mail->line(MailText::of('Hinweis: '.Str::limit($w->instruction, 800)));
        }

        return $mail->action('Warnungen ansehen', route('warnungen.index'))
            ->line('Diese Nachricht kannst du auf der Seite „Warnungen“ für dich abschalten.')
            ->salutation(app(OrganizationSettings::class)->salutation());
    }
}
