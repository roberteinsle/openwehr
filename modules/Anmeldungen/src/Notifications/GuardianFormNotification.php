<?php

namespace Modules\Anmeldungen\src\Notifications;

use App\Models\MailTemplate;
use App\Models\User;
use App\Services\MailTemplateRegistry;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Anmeldungen\src\Models\Form;

/** An Erziehungsberechtigte(r): an Anmeldung for the child is open – fill in and sign it in the Eltern-Bereich */
class GuardianFormNotification extends Notification
{
    public const TEMPLATE = 'anmeldungen.guardian_form';

    public const TEMPLATE_REMINDER = 'anmeldungen.guardian_form_reminder';

    public function __construct(private readonly Form $form, private readonly User $child, private readonly bool $reminder = false) {}

    public static function registerTemplates(MailTemplateRegistry $templates): void
    {
        $how = 'Angaben und Einverständniserklärung füllst du im Eltern-Bereich aus und unterschreibst direkt am Handy. Kommt dein Kind nicht mit, genügt dort ein Tipp auf „Kommt nicht“. {anmeldeschluss}';
        $placeholders = [
            'name' => ['Name des Elternteils', 'Petra Hydrant'],
            'kind' => ['Name des Kindes', 'Paul Hydrant'],
            'titel' => ['Titel der Anmeldung', 'Zeltlager'],
            'datum' => ['Datum in Klammern; leer, wenn keins eingetragen ist', '(Fr, 09.07. – So, 11.07.2027)'],
            'anmeldeschluss' => ['Satz „Anmeldeschluss: … Uhr.“; leer, wenn es keinen gibt', 'Anmeldeschluss: 01.06.2027 20:00 Uhr.'],
        ];
        $fixed = ['Anmeldung im Eltern-Bereich mit dieser E-Mail-Adresse.'];

        $templates->register(self::TEMPLATE, 'anmeldungen', 'Neue Anmeldung für Eltern', 'Geht an die Eltern, sobald eine Anmeldung für ihr Kind offen ist.', [
            'subject' => 'Anmeldung: {titel} – {kind}',
            'greeting' => 'Hallo {name},',
            'body' => "für **{kind}** ist die Anmeldung zu **{titel}** {datum} offen.\n\n".$how,
            'action_label' => 'Zur Anmeldung',
        ], $placeholders, $fixed);

        $templates->register(self::TEMPLATE_REMINDER, 'anmeldungen', 'Erinnerung an Eltern: Anmeldung fehlt', 'Geht an die Eltern, die noch nicht geantwortet haben, wenn du bei der Anmeldung erinnerst.', [
            'subject' => 'Erinnerung: Anmeldung {titel} – {kind}',
            'greeting' => 'Hallo {name},',
            'body' => "für **{kind}** ist die Anmeldung zu **{titel}** {datum} offen – bisher fehlt sie noch.\n\n".$how,
            'action_label' => 'Zur Anmeldung',
        ], $placeholders, $fixed);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $f = $this->form;

        return MailTemplate::for($this->reminder ? self::TEMPLATE_REMINDER : self::TEMPLATE)->toMailMessage([
            'name' => $notifiable->name,
            'kind' => $this->child->name,
            'titel' => $f->title,
            'datum' => $f->dateLabel() ? '('.$f->dateLabel().')' : '',
            'anmeldeschluss' => $f->deadline ? 'Anmeldeschluss: '.$f->deadline->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i').' Uhr.' : '',
        ], route('anmeldungen.parent-form', [$this->child, $f]));
    }
}
