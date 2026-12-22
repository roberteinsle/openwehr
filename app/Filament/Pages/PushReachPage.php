<?php

namespace App\Filament\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Services\PushReach;
use App\Services\YouthAccess;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Kameraden → Push-Erreichbarkeit: how many active Kameraden with a login get push, who has no device
 * yet, a reminder mail for them (App\Services\PushReach) and the A4 poster for the station.
 */
class PushReachPage extends Page
{
    protected static ?string $slug = 'kameraden/push';

    protected static ?string $navigationLabel = 'Push-Erreichbarkeit';

    protected static ?string $title = 'Push-Erreichbarkeit';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static ?string $navigationParentItem = 'Kameraden';

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.pages.push-reach';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    public function getSubheading(): ?string
    {
        return 'Wer Push eingeschaltet hat, bekommt alles, was unter der Glocke erscheint, auch aufs Handy. Gezählt werden aktive Kameraden mit E-Mail-Adresse; Kameraden ohne Login bekommen kein Push.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('poster')->label('Aushang drucken')->icon('heroicon-o-printer')->color('gray')
                ->url(route('push.poster'), shouldOpenInNewTab: true),
            Action::make('remindAll')->label('Alle ohne Gerät erinnern')->icon('heroicon-o-envelope')
                ->requiresConfirmation()
                ->modalDescription('Alle Kameraden ohne Push-Gerät bekommen eine E-Mail mit der Anleitung – außer denen, die in den letzten '.PushReach::REMIND_DAYS.' Tagen schon erinnert wurden.')
                ->action(fn () => $this->sendReminders(null)),
        ];
    }

    public function remind(int $userId): void
    {
        $this->sendReminders([$userId]);
    }

    /** @param ?array<int> $userIds */
    private function sendReminders(?array $userIds): void
    {
        $admin = auth()->user();
        abort_unless($admin instanceof User && $admin->is_admin, 403);
        $sent = app(PushReach::class)->remind($admin, $userIds);

        $sent > 0
            ? Notification::make()->title($sent === 1 ? 'Erinnerung verschickt.' : $sent.' Erinnerungen verschickt.')->success()->send()
            : Notification::make()->title('Niemand zu erinnern – alle wurden in den letzten '.PushReach::REMIND_DAYS.' Tagen schon erinnert.')->warning()->send();
    }

    protected function getViewData(): array
    {
        $reach = app(PushReach::class);

        return [
            'summary' => $reach->summary(),
            'unreachable' => $reach->unreachable(),
            // Admins get no Zugangsblatt
            'sheetUrls' => app(YouthAccess::class)->sheetUrls(),
            'mayRemind' => fn (User $u) => $reach->mayRemind($u),
            'editUrl' => fn (User $u) => UserResource::getUrl('edit', ['record' => $u]),
        ];
    }
}
