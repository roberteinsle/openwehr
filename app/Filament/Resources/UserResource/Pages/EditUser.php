<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\Guardian;
use App\Models\User;
use App\Services\DeviceSessions;
use App\Services\Impersonation;
use App\Services\MemberDataExport;
use App\Services\ParentAccess;
use App\Services\ParentOnlyAccount;
use App\Services\PasskeyService;
use App\Services\YouthAccess;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/** @property User $record */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UserResource::impersonateAction(Actions\Action::make('impersonate')),
            // The Eltern-Bereich as one of the Kamerad's Erziehungsberechtigten sees it (JF children)
            Actions\Action::make('impersonate_parent')
                ->label('Als Elternteil ansehen')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->visible(fn (User $record) => $record->is_active && $record->guardians()->whereNotNull('email')->exists())
                ->modalHeading('Eltern-Bereich als Elternteil ansehen?')
                ->modalDescription('Du bist dann mit dem Eltern-Zugang dieser Adresse angemeldet und siehst den Eltern-Bereich genau so: nur die Kinder dieser Adresse und ihre Termine, Anmeldungen und Ausrüstung. Alles, was du tust, geschieht in ihrem Namen. Oben steht „Zurück zum Admin“.')
                ->schema(fn (User $record) => [
                    Forms\Components\Select::make('guardian')->label('Erziehungsberechtigte(r)')->required()
                        ->options($record->guardians()->whereNotNull('email')->orderBy('name')->get()
                            ->mapWithKeys(fn (Guardian $g) => [$g->id => $g->name.' ('.$g->email.')']))
                        ->default($record->guardians()->whereNotNull('email')->orderBy('name')->value('id')),
                ])
                ->modalSubmitActionLabel('Ansehen')
                ->action(function (User $record, array $data, Impersonation $impersonation) {
                    $guardian = $record->guardians()->whereKey($data['guardian'])->firstOrFail();
                    $impersonation->startParent(auth()->user(), $guardian);

                    return redirect()->route('parents.index');
                }),
            // Onboarding: A4 sheet with a QR code – for the Jugendfeuerwehr with a second one for the parents
            Actions\Action::make('youth_access')
                ->label('Zugangsblatt (A4)')
                ->icon('heroicon-o-qr-code')
                ->color('gray')
                ->visible(fn (User $record) => app(YouthAccess::class)->eligible($record) || app(YouthAccess::class)->eligibleMember($record))
                ->url(fn (User $record) => route('youth-access.sheets', [app(YouthAccess::class)->eligible($record) ? 'kind' : 'kamerad' => $record->id]), shouldOpenInNewTab: true),
            Actions\DeleteAction::make()
                ->label('Löschen')
                ->action(function (User $record, Actions\DeleteAction $action) {
                    if (! UserResource::deleteIfUnreferenced($record)) {
                        UserResource::notifyNotDeletable($record->name);
                        $action->halt();
                    }

                    $action->success();
                }),
            UserResource::transferDeleteAction(Actions\Action::make('transfer_delete')),
            // Lost or stolen phone: signs the Kamerad out everywhere (sessions, remembered logins, push devices)
            Actions\Action::make('end_sessions')
                ->label('Alle Sitzungen beenden')
                ->icon('heroicon-o-arrow-right-start-on-rectangle')
                ->color('gray')
                ->visible(fn (User $record) => $record->isNot(auth()->user()))
                ->requiresConfirmation()
                ->modalHeading('Alle Sitzungen beenden?')
                ->modalDescription(fn (User $record) => $record->name.' wird auf allen Geräten abgemeldet und bekommt keine Push-Benachrichtigungen mehr, bis sie auf einem Gerät wieder eingeschaltet werden. Anmelden geht danach wie gewohnt per Link oder Code.')
                ->modalSubmitActionLabel('Sitzungen beenden')
                ->action(function (User $record) {
                    $by = auth()->user();
                    abort_unless($by instanceof User && $by->is_admin, 403);
                    $ended = app(DeviceSessions::class)->endAll($record, $by);
                    Notification::make()->title('Sitzungen beendet')
                        ->body($record->name.' ist auf allen Geräten abgemeldet ('.$ended.' '.($ended === 1 ? 'Sitzung' : 'Sitzungen').').')
                        ->success()->send();
                }),
            // Lost phone or left the Wehr: the Kamerad's passkeys stop working; link and code still sign in
            Actions\Action::make('remove_passkeys')
                ->label('Passkeys entfernen')
                ->icon('heroicon-o-key')
                ->color('gray')
                ->visible(fn (User $record) => $record->passkeys()->exists())
                ->requiresConfirmation()
                ->modalHeading('Alle Passkeys entfernen?')
                ->modalDescription(fn (User $record) => 'Die Passkeys von '.$record->name.' funktionieren danach nicht mehr. Anmelden geht weiter per Login-Link oder Code, neue Passkeys richtet '.$record->name.' in der Personalakte ein.')
                ->modalSubmitActionLabel('Passkeys entfernen')
                ->action(function (User $record) {
                    $by = auth()->user();
                    abort_unless($by instanceof User && $by->is_admin, 403);
                    $removed = app(PasskeyService::class)->removeAll($record, $by);
                    Notification::make()->title('Passkeys entfernt')
                        ->body($removed.' '.($removed === 1 ? 'Passkey' : 'Passkeys').' von '.$record->name.' entfernt.')
                        ->success()->send();
                }),
            // Datenauskunft (Art. 15 DSGVO): everything stored about the Kamerad as ZIP of CSV files
            Actions\Action::make('data_export')
                ->label('Datenauskunft')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Datenauskunft erstellen?')
                ->modalDescription(fn (User $record) => 'Erstellt eine ZIP-Datei mit allem, was openwehr über '.$record->name.' speichert (Auskunft nach Art. 15 DSGVO), auch eigene Gesundheitsdaten aus Verbandbuch, Expositionen und Anmeldungen. Gib sie nur an '.$record->name.' selbst weiter. Die Auskunft wird im Log vermerkt.')
                ->modalSubmitActionLabel('Herunterladen')
                ->action(function (User $record) {
                    $by = auth()->user();
                    abort_unless($by instanceof User && $by->is_admin, 403);
                    $export = app(MemberDataExport::class);
                    try {
                        $path = $export->zip($record, $by);
                    } catch (ValidationException $e) {
                        Notification::make()->title('Datenauskunft nicht möglich')->body(collect($e->errors())->flatten()->first())->danger()->send();

                        return null;
                    }

                    $bytes = (string) file_get_contents($path);
                    unlink($path);

                    return response()->streamDownload(function () use ($bytes) {
                        echo $bytes;
                    }, $export->filename($record), ['Content-Type' => 'application/zip']);
                }),
            // An account made only so a parent can sign in: becomes the Eltern-Login with the same address
            Actions\Action::make('parent_only')
                ->label('Nur Elternteil')
                ->icon('heroicon-o-user-group')
                ->color('gray')
                ->visible(fn (User $record) => ParentOnlyAccount::candidate($record))
                ->requiresConfirmation()
                ->modalHeading('In Eltern-Zugang umwandeln?')
                ->modalDescription(fn (User $record) => 'Die Adresse '.$record->email.' ist als Erziehungsberechtigte(r) bei '
                    .ParentAccess::childrenOf((string) $record->email)->pluck('name')->implode(', ').' eingetragen. '
                    .'Ist '.$record->name.' kein Mitglied der Wehr, wird das Kamerad-Konto entfernt: Die Anmeldung mit derselben Adresse führt dann in den Eltern-Bereich – ohne Dienstausweis, Stunden, Module und Kameradenlisten. Hängen Daten am Konto, bleibt es als „Ausgetreten“ ohne Adresse stehen.')
                ->modalSubmitActionLabel('Umwandeln')
                ->action(function (User $record) {
                    $by = auth()->user();
                    $deleted = app(ParentOnlyAccount::class)->convert($record, $by instanceof User ? $by : $record);
                    Notification::make()->title('In Eltern-Zugang umgewandelt')
                        ->body($deleted ? 'Das Kamerad-Konto ist entfernt.' : 'Das Konto bleibt als „Ausgetreten“ ohne Adresse stehen, weil Daten daran hängen.')
                        ->success()->send();
                    $this->redirect(UserResource::getUrl('index'));
                }),
        ];
    }

    /** Module access state captured in mutateFormDataBeforeSave for use in afterSave. */
    private array $moduleFormState = [];

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Pull out the virtual module_access_* / module_role_* keys so they
        // don't get passed to User::update(). We'll use them in afterSave().
        $this->moduleFormState = Arr::where($data, fn ($v, $k) => str_starts_with($k, 'module_access_') || str_starts_with($k, 'module_role_'));

        return Arr::except($data, array_keys($this->moduleFormState));
    }

    protected function afterSave(): void
    {
        UserResource::syncModuleAccess($this->record, $this->moduleFormState);

        $record = $this->record->fresh();

        // Protect the last admin: if no admin remains, revert
        if (! $record->is_admin) {
            $adminCount = User::where('is_admin', true)->count();
            if ($adminCount === 0) {
                $this->record->update(['is_admin' => true]);

                Notification::make()
                    ->title('Letzter Administrator')
                    ->body('Der letzte Administrator kann sich das Admin-Recht nicht selbst entziehen.')
                    ->danger()
                    ->send();
            }
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
