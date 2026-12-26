<?php

namespace App\Services;

use App\Filament\Pages\Analytics;
use App\Filament\Pages\ManageModules;
use App\Filament\Pages\MonitorSettingsPage;
use App\Filament\Pages\OrganizationSettingsPage;
use App\Filament\Resources\GroupResource;
use App\Filament\Resources\MemberFunctionResource;
use App\Filament\Resources\UserResource;
use App\Models\ActivityLog;
use App\Models\Group;
use App\Models\MailLog;
use App\Models\MemberFunction;
use App\Models\Module;
use App\Models\ModuleUser;
use App\Models\Setting;
use App\Models\User;
use App\Support\Terms;

/**
 * The first steps of a new installation (handbuch/Installation.md §7) as a list that ticks itself:
 * every step is read from what is already there, nothing is stored. The admin dashboard shows it
 * until every required step is done; optional steps don't keep it on the screen.
 */
class SetupChecklist
{
    /**
     * @return list<array{key: string, label: string, hint: string, done: bool, optional: bool, url: string}>
     */
    public function steps(): array
    {
        $org = app(OrganizationSettings::class);
        $mailer = (string) config('mail.default');

        return [
            $this->step('name', 'Name der Wehr', 'Vollständiger Name und Kurzname für Mails und Startseite.',
                Setting::get('org_name') !== null, OrganizationSettingsPage::getUrl()),
            $this->step('logo', 'Logo hochladen', 'Erscheint auf der Anmeldeseite, in Mails und auf dem Dienstausweis.',
                $org->logoUpdatedAt() !== null, OrganizationSettingsPage::getUrl()),
            $this->step('legal', 'Impressum und Datenschutz verlinken', 'Kameraden und Eltern müssen nachlesen können, welche Daten die Wehr verarbeitet. Muster im Handbuch unter „Datenschutz für Betreiber“.',
                $org->privacyUrl() !== null && $org->imprintUrl() !== null, OrganizationSettingsPage::getUrl()),
            $this->step('mail', 'Mailversand eingerichtet', 'Erledigt, sobald die erste Mail wirklich verschickt wurde (nicht nur ins Log, MAIL_MAILER).',
                ! in_array($mailer, ['log', 'array'], true) && MailLog::query()->exists(), Analytics::getUrl()),
            $this->step('groups', Terms::word('abteilungen').' anlegen', 'Z. B. „Einsatzabteilung“ und „Jugendfeuerwehr“.',
                Group::query()->exists(), GroupResource::getUrl('index')),
            $this->step('functions', 'Funktionen anlegen', 'Mindestens eine Funktion, z. B. „Wehrführer“ oder „Vorstand“.',
                MemberFunction::query()->exists(), MemberFunctionResource::getUrl('index')),
            // Some modules are on from the start, so "one active module" says nothing: done once an admin
            // switched a module on or off, or gave a Kamerad access
            $this->step('modules', 'Module auswählen', 'Die gewünschten Module einschalten – einzeln oder mit „Vorlage nach Wehrgröße“ – und freigeben (Fahrzeugbuchung und Mitteilungen sind von Anfang an an); erledigt, sobald dort etwas umgestellt wurde.',
                ActivityLog::query()->where('subject_type', Module::class)->where('event', 'updated')->whereNotNull('user_id')->exists()
                    || ModuleUser::query()->exists(), ManageModules::getUrl()),
            $this->step('invite', 'Kameraden einladen', 'Erledigt, sobald sich der erste Kamerad ohne Admin-Recht angemeldet hat.',
                User::query()->where('is_admin', false)->whereNotNull('last_login_at')->exists(), UserResource::getUrl('index')),
            $this->step('backup', 'Backup melden', 'Das nächtliche Backup meldet sich über den Backup-Webhook (Admin → Analyse).',
                app(SystemStatus::class)->lastBackup() !== null, Analytics::getUrl()),
            $this->step('display', 'Wachen-Monitor freischalten', 'Nur für Bildschirme in der Wache: DISPLAY_TOKEN in der Umgebung setzen.',
                (string) config('monitor.token') !== '', MonitorSettingsPage::getUrl(), optional: true),
        ];
    }

    /** All required steps are done */
    public function complete(): bool
    {
        return collect($this->steps())->every(fn (array $step) => $step['done'] || $step['optional']);
    }

    /** @return array{key: string, label: string, hint: string, done: bool, optional: bool, url: string} */
    private function step(string $key, string $label, string $hint, bool $done, string $url, bool $optional = false): array
    {
        return compact('key', 'label', 'hint', 'done', 'optional', 'url');
    }
}
