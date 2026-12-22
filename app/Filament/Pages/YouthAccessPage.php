<?php

namespace App\Filament\Pages;

use App\Filament\Resources\UserResource;
use App\Models\AccessRequest;
use App\Models\Group;
use App\Models\User;
use App\Services\YouthAccess;
use App\Support\SupportContact;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

/**
 * Kameraden → Zugang Jugend: the Zugangsblätter (A4 with QR codes for child and parents, App\Services\YouthAccess)
 * for all children of the Jugendabteilungen or one, and how far each child and its parents are.
 */
class YouthAccessPage extends Page
{
    protected static ?string $slug = 'kameraden/zugang-jugend';

    protected static ?string $navigationLabel = 'Zugang Jugend';

    protected static ?string $title = 'Zugang für Kinder und Eltern';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-qr-code';

    protected static ?string $navigationParentItem = 'Kameraden';

    protected static ?int $navigationSort = 7;

    protected string $view = 'filament.pages.youth-access';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess() && Group::where('is_youth', true)->exists();
    }

    public function getSubheading(): ?string
    {
        return 'Für den Elternabend: ein A4-Blatt je Kind mit einem QR-Code für das Kind und einem für die Eltern. Sie scannen, tragen ihre E-Mail-Adresse selbst ein und bestätigen den Link in der Mail.';
    }

    protected function getHeaderActions(): array
    {
        $sheet = fn (string $name, string $label, array $query) => Action::make($name)->label($label)->icon('heroicon-o-printer')
            ->url(route('youth-access.sheets', $query), shouldOpenInNewTab: true);

        $groups = Group::where('is_youth', true)->orderBy('sort_order')->get();
        $more = [$sheet('printOpen', 'Nur ohne Zugang (weder Kind noch Eltern)', ['offen' => 1])];
        if ($groups->count() > 1) {
            foreach ($groups as $group) {
                $more[] = $sheet('printGroup'.$group->id, 'Nur '.$group->name, ['abteilung' => $group->id]);
            }
        }

        return [
            $sheet('printAll', 'Alle Blätter drucken', []),
            ActionGroup::make($more)->label('Auswahl drucken')->icon('heroicon-o-funnel')->color('gray')->button(),
            $this->supportAction(),
        ];
    }

    /** Whom parents and children can ask: printed on the back of every sheet */
    private function supportAction(): Action
    {
        return Action::make('support')->label('Support-Kontakt')->icon('heroicon-o-lifebuoy')->color('gray')
            ->modalHeading('Support-Kontakt auf dem Blatt')
            ->modalDescription('Steht für die Eltern auf der Rückseite jedes Zugangsblatts. Alle Felder sind freiwillig. Ohne E-Mail-Adresse, Telefon und WhatsApp entfällt die Rückseite.')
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
            ->modalDescription('Die beiden QR-Codes auf dem ausgedruckten Blatt gelten dann nicht mehr, ebenso Links, die noch nicht bestätigt wurden. Schon eingerichtete Zugänge bleiben. Das nächste Blatt, das du druckst, hat neue Codes.')
            ->modalSubmitActionLabel('Sperren')
            ->action(function (array $arguments) {
                $admin = auth()->user();
                abort_unless($admin instanceof User && $admin->is_admin, 403);
                app(YouthAccess::class)->revoke(User::findOrFail((int) ($arguments['user'] ?? 0)), $admin);
                Notification::make()->title('Blatt gesperrt')->body('Druck ein neues Blatt, wenn das Kind noch eins braucht.')->success()->send();
            });
    }

    protected function getViewData(): array
    {
        $access = app(YouthAccess::class);
        $children = $access->children();
        $open = $access->openRequests($children);

        return [
            'children' => $children,
            /** @return Collection<int, AccessRequest> */
            'openFor' => fn (User $child, string $kind): Collection => $open->get($child->id.'.'.$kind) ?? collect(),
            'editUrl' => fn (User $child) => UserResource::getUrl('edit', ['record' => $child]),
            'sheetUrl' => fn (User $child) => route('youth-access.sheets', ['kind' => $child->id]),
        ];
    }
}
