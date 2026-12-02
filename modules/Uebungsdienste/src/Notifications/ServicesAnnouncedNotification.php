<?php

namespace Modules\Uebungsdienste\src\Notifications;

use App\Models\Guardian;
use App\Models\User;
use App\Notifications\Concerns\InApp;
use App\Services\ModuleRegistry;
use App\Services\OrganizationSettings;
use App\Support\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Modules\Uebungsdienste\src\Models\Service;

/**
 * The collected announcement of new Übungsdienste: one message per Kamerad with all newly announced Dienste
 * of their target group (date, time, place and the Hinweise für Teilnehmer – never topic or responsible people, like the Kalender). With the
 * mail option a copy goes to the Erziehungsberechtigte of a Kamerad ($child).
 */
class ServicesAnnouncedNotification extends Notification
{
    use InApp;

    /** @param  Collection<int, Service>  $services */
    public function __construct(public readonly Collection $services, private readonly ?User $child = null) {}

    public function toMail(object $notifiable): MailMessage
    {
        $count = $this->services->count();
        $first = $this->services->first();
        $mail = (new MailMessage)
            ->subject(($count === 1 ? 'Neuer Übungsdienst am '.$first->dateLabel() : $count.' neue Übungsdienste').($this->child ? ' – '.$this->child->name : ''))
            ->greeting('Hallo '.$notifiable->name.',')
            ->line(match (true) {
                $this->child !== null => ($count === 1 ? 'für '.$this->child->name.' ist ein neuer Übungsdienst geplant:' : 'für '.$this->child->name.' sind neue Übungsdienste geplant:'),
                $count === 1 => 'ein neuer Übungsdienst ist geplant:',
                default => 'neue Übungsdienste sind geplant:',
            });
        foreach ($this->services as $service) {
            $mail->line('• '.self::label($service));
            // The Hinweise für Teilnehmer (Markdown) and the names of the files, which wait at the Termin in the app
            if ($service->hints) {
                $mail->line(Markdown::html($service->hints));
            }
            if (($files = $service->files()->pluck('filename')->all()) !== []) {
                $mail->line('Anhänge (in der App beim Termin): '.implode(', ', $files));
            }
        }
        [$text, $url] = $this->target($notifiable);

        return $mail->action($text, $url)->salutation(app(OrganizationSettings::class)->salutation());
    }

    /** @return array{body: string} */
    public function inApp(object $notifiable): array
    {
        $more = $this->services->count() - 1;

        return ['body' => self::label($this->services->first()).($more > 0 ? ' und '.$more.' '.($more === 1 ? 'weiterer' : 'weitere') : '')];
    }

    /** "Di, 14.10.2027, 19:00–21:00 Uhr, Gerätehaus Musterstadt" */
    public static function label(Service $service): string
    {
        return implode(', ', array_filter([$service->dateLabel(), $service->timeLabel(), $service->place->name ?? $service->location]));
    }

    /** @return array{0: string, 1: string} where the Kamerad sees the Dienste: the Kalender, the plan or the start page */
    private function target(object $notifiable): array
    {
        if ($notifiable instanceof Guardian) {
            return ['Eltern-Bereich öffnen', route('parents.index')];
        }
        if ($notifiable instanceof User && app(ModuleRegistry::class)->isActive('kalender') && $notifiable->canUseModule('kalender') && Route::has('kalender.index')) {
            return ['Im Kalender ansehen', route('kalender.index')];
        }
        if ($notifiable instanceof User && $notifiable->canUseModule('uebungsdienste')) {
            return ['Übungsdienstplan ansehen', route('uebungsdienste.index')];
        }

        return ['Startseite öffnen', route('home')];
    }
}
