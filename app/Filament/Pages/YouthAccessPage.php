<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\FiltersAccessList;
use App\Filament\Concerns\PrintsAccessSheets;
use App\Filament\Resources\UserResource;
use App\Filament\YouthNavigation;
use App\Models\AccessCode;
use App\Models\AccessRequest;
use App\Models\Group;
use App\Models\Guardian;
use App\Models\User;
use App\Services\YouthAccess;
use Filament\Actions\ActionGroup;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * Jugend → Zugang Jugend: the Zugangsblätter (A4 with QR codes for child and parents, App\Services\YouthAccess)
 * for all children of the Jugendabteilungen or one, and how far each child and its parents are.
 */
class YouthAccessPage extends Page
{
    use FiltersAccessList {
        isFiltered as private isListFiltered;
    }
    use PrintsAccessSheets;

    private const STATES = [
        'kind' => 'Kind noch nie angemeldet',
        'eltern' => 'Eltern noch nie angemeldet',
        'offen' => 'Weder Kind noch Eltern angemeldet',
        'wartet' => 'Adresse wartet auf Bestätigung',
        'fertig' => 'Kind und Eltern angemeldet',
    ];

    /** Key of STATES, '' = all */
    #[Url(as: 'stand', except: '')]
    public string $state = '';

    protected static ?string $slug = 'kameraden/zugang-jugend';

    protected static ?string $navigationLabel = 'Zugang Jugend';

    protected static ?string $title = 'Zugang für Kinder und Eltern';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-qr-code';

    protected static ?string $navigationParentItem = YouthNavigation::LABEL;

    protected static ?int $navigationSort = 8;

    protected string $view = 'filament.pages.youth-access';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return YouthNavigation::isShown();
    }

    public function getSubheading(): ?string
    {
        return 'Für den Elternabend: ein A4-Blatt je Kind mit einem QR-Code für das Kind und einem für die Eltern. Sie scannen, tragen ihre E-Mail-Adresse selbst ein und bestätigen den Link in der Mail.';
    }

    protected function getHeaderActions(): array
    {
        $groups = Group::where('is_youth', true)->orderBy('sort_order')->get();
        $more = [$this->sheetAction('printOpen', 'Nur ohne Zugang (weder Kind noch Eltern)', ['offen' => 1])];
        if ($groups->count() > 1) {
            foreach ($groups as $group) {
                $more[] = $this->sheetAction('printGroup'.$group->id, 'Nur '.$group->name, ['abteilung' => $group->id]);
            }
        }

        return [
            $this->sheetAction('printAll', 'Alle Blätter drucken', []),
            ActionGroup::make($more)->label('Auswahl drucken')->icon('heroicon-o-funnel')->color('gray')->button(),
            $this->supportAction(),
        ];
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'group', 'state');
    }

    private function isFiltered(): bool
    {
        return $this->isListFiltered() || $this->state !== '';
    }

    /** @param  Collection<int, AccessRequest>  $requests  not confirmed yet, of the child and its parents */
    private function hasState(User $child, Collection $requests): bool
    {
        $childIn = $child->last_login_at !== null;
        $parentIn = $child->guardians->contains(fn (Guardian $guardian) => $guardian->last_login_at !== null);

        return match ($this->state) {
            'kind' => ! $childIn,
            'eltern' => ! $parentIn,
            'offen' => ! $childIn && ! $parentIn,
            'wartet' => $requests->contains(fn (AccessRequest $request) => $request->token_hash !== null),
            'fertig' => $childIn && $parentIn,
            default => true,
        };
    }

    protected function getViewData(): array
    {
        $access = app(YouthAccess::class);
        $children = $access->children();
        $open = $access->openRequests($children);
        $openFor = fn (User $child, string $kind): Collection => $open->get($child->id.'.'.$kind) ?? collect();

        return [
            'total' => $children->count(),
            'children' => $this->filterPeople($children, $open)
                ->filter(fn (User $child) => $this->hasState($child, $openFor($child, AccessCode::CHILD)->concat($openFor($child, AccessCode::PARENT)))),
            'filtered' => $this->isFiltered(),
            'states' => self::STATES,
            'groupOptions' => $this->groupOptions($children, youthOnly: true),
            'openFor' => $openFor,
            'editUrl' => fn (User $child) => UserResource::getUrl('edit', ['record' => $child]),
            'sheetUrl' => fn (User $child) => route('youth-access.sheets', ['kind' => $child->id]),
        ];
    }
}
