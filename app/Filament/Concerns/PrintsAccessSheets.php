<?php

namespace App\Filament\Concerns;

use App\Models\User;
use App\Services\YouthAccess;
use App\Support\SupportContact;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

/** What the pages "Zugang Kameraden" and "Zugang Jugend" share: printing, the support contact, locking a sheet */
trait PrintsAccessSheets
{
    /** @param  array<string, int>  $query  see YouthAccessSheetController */
    private function sheetAction(string $name, string $label, array $query): Action
    {
        return Action::make($name)->label($label)->icon('heroicon-o-printer')
            ->url(route('youth-access.sheets', $query), shouldOpenInNewTab: true);
    }

    /** Whom Kameraden, parents and children can ask: printed on the back of every sheet */
    private function supportAction(): Action
    {
        return Action::make('support')->label('Support-Kontakt')->icon('heroicon-o-lifebuoy')->color('gray')
            ->modalHeading('Support-Kontakt auf dem Blatt')
            ->modalDescription('Steht auf der Rückseite jedes Zugangsblatts, für Kameraden und für die Jugend. Alle Felder sind freiwillig. Ohne E-Mail-Adresse, Telefon und WhatsApp entfällt die Rückseite.')
            ->modalSubmitActionLabel('Speichern')
            ->fillForm(fn () => SupportContact::get())
            ->schema([
                TextInput::make('name')->label('Name')->maxLength(60)->placeholder('Hanna Hydrant'),
                TextInput::make('email')->label('E-Mail-Adresse')->email()->maxLength(60)->placeholder('support@example.com'),
                TextInput::make('email_2')->label('Weitere E-Mail-Adresse')->email()->maxLength(60),
                TextInput::make('phone')->label('Telefon')->tel()->maxLength(30),
                TextInput::make('whatsapp')->label('WhatsApp-Nummer')->tel()->maxLength(30)
                    ->helperText('Daraus wird ein QR-Code, der den Chat öffnet. Nummern ohne Ländervorwahl gelten als deutsche, sonst z. B. mit +43 beginnen.')
                    ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                        if (filled($value) && SupportContact::whatsappUrl((string) $value) === null) {
                            $fail('Bitte gib eine vollständige Handynummer ein, z. B. mit +49 am Anfang.');
                        }
                    }),
                Textarea::make('note')->label('Einleitung')->rows(4)->maxLength(400)->placeholder(SupportContact::DEFAULT_NOTE)
                    ->helperText('Leer lassen für den vorgeschlagenen Text.'),
            ])
            ->action(function (array $data) {
                $admin = auth()->user();
                abort_unless($admin instanceof User && $admin->is_admin, 403);
                SupportContact::save($data);
                Notification::make()->title('Support-Kontakt gespeichert')->body('Er steht auf allen Blättern, die du ab jetzt druckst.')->success()->send();
            });
    }

    /** The sheet got lost or into the wrong hands */
    public function revokeAction(): Action
    {
        return Action::make('revoke')->label('Blatt sperren')->color('gray')->size('sm')
            ->requiresConfirmation()
            ->modalHeading('Blatt sperren?')
            ->modalDescription('Was auf dem ausgedruckten Blatt steht, gilt dann nicht mehr, ebenso Links, die noch nicht bestätigt wurden. Schon eingerichtete Zugänge bleiben. Das nächste Blatt, das du druckst, hat einen neuen QR-Code.')
            ->modalSubmitActionLabel('Sperren')
            ->action(function (array $arguments) {
                $admin = auth()->user();
                abort_unless($admin instanceof User && $admin->is_admin, 403);
                app(YouthAccess::class)->revoke(User::findOrFail((int) ($arguments['user'] ?? 0)), $admin);
                Notification::make()->title('Blatt gesperrt')->body('Druck ein neues Blatt, wenn noch eins gebraucht wird.')->success()->send();
            });
    }
}
