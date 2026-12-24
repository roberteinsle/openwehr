<?php

namespace App\Notifications;

use App\Filament\Pages\MemberAccessPage;
use App\Filament\Pages\YouthAccessPage;
use App\Models\AccessCode;
use App\Models\User;
use App\Notifications\Concerns\InApp;
use App\Services\OrganizationSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the admins: an address was entered from a Zugangsblatt – to spot typos and a sheet in the wrong hands */
class AccessRequestedNotification extends Notification
{
    use InApp;

    /** @param  list<string>  $previous  addresses entered before and now replaced */
    public function __construct(
        private readonly User $person,
        private readonly string $kind,
        private readonly ?string $parent,
        private readonly string $email,
        private readonly bool $taken,
        private readonly bool $sent,
        private readonly array $previous,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $forParents = $this->kind === AccessCode::PARENT;
        $mail = (new MailMessage)
            ->subject(($forParents ? 'Eltern-Zugang für ' : 'Zugang für ').$this->person->name.': E-Mail-Adresse eingetragen')
            ->greeting('Hallo '.$notifiable->name.',')
            ->line($forParents
                ? $this->parent.' hat sich über das Zugangsblatt als Elternteil von '.$this->person->name.' eingetragen: '.$this->email
                : $this->person->name.' hat über das Zugangsblatt diese Adresse eingetragen: '.$this->email);
        if ($this->previous !== []) {
            $mail->line('Sie ersetzt die vorher eingetragene, nie bestätigte Adresse: '.implode(', ', $this->previous));
        }

        return $mail
            ->line(match (true) {
                $this->taken => 'Die Adresse wird schon verwendet, deshalb wurde kein Zugang eingerichtet. Der Inhaber der Adresse hat eine Mail mit einer Erklärung bekommen.',
                ! $this->sent => 'Achtung: Die Mail mit dem Bestätigungslink ließ sich nicht verschicken. Bitte prüfe die Adresse und den Mailversand.',
                default => 'Der Zugang gilt erst, wenn der Link in der Mail an diese Adresse geöffnet wurde. Bei einem Tippfehler einfach den QR-Code noch einmal scannen.',
            })
            ->lineIf($this->kind === AccessCode::CHILD && ! $this->taken && $this->person->guardians()->doesntExist(),
                'Für '.$this->person->name.' ist kein Elternteil mit E-Mail-Adresse eingetragen, openwehr kann die Eltern also nicht über den Zugang informieren. Bitte lass dir ihr Einverständnis selbst geben.')
            ->line('Kommt dir der Eintrag fremd vor, sperre dort das Blatt.')
            ->action('Zugänge ansehen', $this->kind === AccessCode::MEMBER ? MemberAccessPage::getUrl(panel: 'admin') : YouthAccessPage::getUrl(panel: 'admin'))
            ->salutation(app(OrganizationSettings::class)->salutation());
    }
}
