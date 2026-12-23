<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\FiltersAccessList;
use App\Filament\Concerns\PrintsAccessSheets;
use App\Filament\Resources\UserResource;
use App\Models\AccessCode;
use App\Models\AccessRequest;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\YouthAccess;
use Filament\Actions\ActionGroup;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

/**
 * Kameraden → Zugang Kameraden: the Zugangsblatt (A4 with one QR code, App\Services\YouthAccess) for every Kamerad
 * outside the Jugendfeuerwehr, those who need it most first: never signed in, then without push. The Jugend has its own page (YouthAccessPage).
 */
class MemberAccessPage extends Page
{
    use FiltersAccessList;
    use PrintsAccessSheets;

    protected static ?string $slug = 'kameraden/zugang';

    protected static ?string $navigationLabel = 'Zugang Kameraden';

    protected static ?string $title = 'Zugang für Kameraden';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-qr-code';

    protected static ?string $navigationParentItem = 'Kameraden';

    protected static ?int $navigationSort = 7;

    protected string $view = 'filament.pages.member-access';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    public function getSubheading(): ?string
    {
        return 'Für den Übungsdienst oder neue Kameraden: ein A4-Blatt je Kamerad mit eigenem QR-Code. Scannen, E-Mail-Adresse eintragen, Link in der Mail öffnen, fertig.';
    }

    protected function getHeaderActions(): array
    {
        $open = app(YouthAccess::class)->members(openOnly: true);
        $groups = $open->flatMap(fn (User $member) => $member->groups)->unique('id')->sortBy('sort_order');

        $more = [];
        if ($groups->count() > 1) {
            foreach ($groups as $group) {
                $more[] = $this->sheetAction('printGroup'.$group->id, 'Noch nie angemeldet: '.$group->name, ['kameraden' => 1, 'offen' => 1, 'abteilung' => $group->id]);
            }
        }
        $more[] = $this->sheetAction('printAll', 'Alle, auch schon angemeldete', ['kameraden' => 1]);

        return [
            $this->sheetAction('printOpen', 'Blätter drucken (noch nie angemeldet)', ['kameraden' => 1, 'offen' => 1])->visible($open->isNotEmpty()),
            ActionGroup::make($more)->label('Auswahl drucken')->icon('heroicon-o-funnel')->color('gray')->button(),
            $this->supportAction(),
        ];
    }

    protected function getViewData(): array
    {
        $access = app(YouthAccess::class);
        $all = $access->members();
        $requests = $access->openRequests($all);
        $members = $this->filterPeople($all, $requests);
        $withPush = PushSubscription::whereIn('user_id', $members->pluck('id'))->pluck('user_id')->flip();
        [$open, $signedIn] = $members->partition(fn (User $member) => $member->last_login_at === null);
        [$done, $withoutPush] = $signedIn->partition(fn (User $member) => $withPush->has($member->id));

        return [
            'filtered' => $this->isFiltered(),
            'found' => $members->count(),
            'groupOptions' => $this->groupOptions($all),
            'sections' => [
                ['Noch nie angemeldet', 'heroicon-o-clock', $open, 'Alle Kameraden haben sich schon einmal angemeldet.'],
                ['Angemeldet, aber ohne Push', 'heroicon-o-bell-slash', $withoutPush, 'Niemand: Wer angemeldet ist, hat auch Push.'],
                ['Angemeldet mit Push', 'heroicon-o-check-circle', $done, 'Noch niemand.'],
            ],
            /** @return Collection<int, AccessRequest> */
            'openFor' => fn (User $member): Collection => $requests->get($member->id.'.'.AccessCode::MEMBER) ?? collect(),
            'editUrl' => fn (User $member) => UserResource::getUrl('edit', ['record' => $member]),
            'sheetUrl' => fn (User $member) => route('youth-access.sheets', ['kamerad' => $member->id]),
        ];
    }
}
