<?php

namespace Modules\Warnungen\src\Notifications;

use App\Notifications\Concerns\InApp;
use App\Services\OrganizationSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Warnungen\src\Filament\Pages\SettingsPage;
use Modules\Warnungen\src\Services\WarningService;

/** To the admins, once: a warning source has not answered for an hour, so no warnings come from it */
class SourceFailedNotification extends Notification
{
    use InApp;

    public function __construct(private readonly string $source, private readonly string $error) {}

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Warnungen: '.$this->source.' nicht erreichbar')
            ->greeting('Hallo '.$notifiable->name.',')
            ->line($this->source.' antwortet seit über '.WarningService::FAILURE_MINUTES.' Minuten nicht ('.$this->error.'). Solange kommen von dort keine Warnungen.')
            ->action('Einstellungen prüfen', SettingsPage::getUrl(panel: 'admin'))
            ->salutation(app(OrganizationSettings::class)->salutation());
    }
}
