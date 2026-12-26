<?php

namespace Modules\Kleiderkammer\src\Filament\Pages;

use App\Enums\MemberStatus;
use App\Models\User;
use App\Services\ScanRegistry;
use App\Support\ScanCode;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Modules\Kleiderkammer\src\Filament\Concerns\KleiderkammerArea;
use Modules\Kleiderkammer\src\Filament\Resources\ItemResource;
use Modules\Kleiderkammer\src\Models\IssuedItem;
use Modules\Kleiderkammer\src\Models\Item;
use Modules\Kleiderkammer\src\Models\Movement;
use Modules\Kleiderkammer\src\Services\IssuingService;
use Modules\Kleiderkammer\src\Services\StoreService;

/**
 * Scan-Seite, made for the phone: camera (resources/js/scanner.js), then the scanned piece with
 * Ausgeben, Zurücknehmen and "Nächstes Teil" on the same page. The Kamerad of the last Ausgabe stays
 * chosen for a while, so several pieces for one person need no new choice.
 *
 * @property-read Schema $form
 * @property-read ?Item $item
 */
class ScanPage extends Page
{
    use KleiderkammerArea;

    /** How long the last Kamerad stays chosen after an Ausgabe */
    public const REMEMBER_MINUTES = 30;

    private const REMEMBER_KEY = 'kleiderkammer.scan.member';

    protected static ?string $slug = 'kleiderkammer/scanner';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-qr-code';

    protected static ?string $navigationLabel = 'Scannen';

    protected static ?string $title = 'Scannen';

    protected static ?int $navigationSort = 5;

    protected string $view = 'kleiderkammer::filament.pages.scan';

    #[Locked]
    #[Url(as: 'teil')]
    public ?int $itemId = null;

    /** The issue shown on the page: only this one is taken back, never a newer one to somebody else */
    #[Locked]
    public ?int $issueId = null;

    /** A code no module knows */
    #[Locked]
    #[Url(as: 'unbekannt')]
    public ?string $unknown = null;

    /** What was just done with the piece; "Nächstes Teil" is the main button then */
    #[Locked]
    public ?string $done = null;

    public string $typed = '';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $unknown = $this->unknown !== null ? mb_substr(trim($this->unknown), 0, 200) : null;
        $this->show($this->itemId !== null ? Item::withTrashed()->find($this->itemId) : null);
        $this->unknown = $this->itemId === null && filled($unknown) ? $unknown : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('user_id')
                ->label('Ausgeben an')
                ->options(fn () => User::where('status', MemberStatus::Active->value)->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->required()
                ->live()
                ->placeholder('Kamerad suchen')
                ->validationMessages(['required' => 'Bitte wähle aus, wer das Teil bekommt.']),
        ]);
    }

    /** A code from the camera: a piece is shown here, codes of other modules open their page */
    public function open(string $code): void
    {
        $code = ScanCode::fromLabel($code);
        if ($code === '') {
            return;
        }
        $url = app(ScanRegistry::class)->resolveKnown($code);
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);
        $own = $url !== null && str_starts_with($url, self::getUrl().'?') ? Item::withTrashed()->find((int) ($query['teil'] ?? 0)) : null;

        if ($url !== null && $own === null) {
            $this->redirect($url);

            return;
        }
        $this->show($own);
        $this->unknown = $own === null ? $code : null;
        $this->typed = '';
    }

    public function openTyped(): void
    {
        $this->validate(['typed' => ['required', 'string', 'max:200']], ['typed.required' => 'Bitte gib den Code vom Etikett ein.']);
        $this->open($this->typed);
    }

    public function next(): void
    {
        $this->show(null);
    }

    /** After a Rücknahme: the same piece once more, e.g. for somebody else */
    public function again(): void
    {
        $this->show($this->item);
    }

    public function issue(IssuingService $service): void
    {
        $item = $this->item;
        if ($item === null) {
            return;
        }
        $member = User::findOrFail((int) $this->form->getState()['user_id']);
        try {
            $service->issueTracked($member, $item);
        } catch (\DomainException) {
            $this->changedMeanwhile($item);

            return;
        }
        session()->put(self::REMEMBER_KEY, ['id' => $member->id, 'until' => now()->addMinutes(self::REMEMBER_MINUTES)->getTimestamp()]);
        $this->show($item);
        $this->done = 'Ausgegeben an '.$member->name;
    }

    public function takeBack(IssuingService $service): void
    {
        $item = $this->item;
        $issue = $item?->currentIssuance()->with('user')->find($this->issueId);
        if ($item === null) {
            return;
        }
        try {
            $service->return($issue ?? throw new \DomainException('No longer issued.'));
        } catch (\DomainException) {
            $this->changedMeanwhile($item);

            return;
        }
        $this->show($item);
        $this->done = 'Zurückgenommen von '.($issue->user->name ?? 'einem früheren Kameraden');
    }

    public function retireAction(): Action
    {
        return Action::make('retire')
            ->label('Ausmustern')
            ->link()
            ->color('danger')
            ->visible(fn () => ($item = $this->item) !== null && ! $item->trashed() && ! $item->isRetired())
            ->modalHeading(fn () => 'Teil '.$this->item?->code.' ausmustern?')
            ->modalDescription(fn () => $this->issuance() ? 'Die Ausgabe endet und das Teil kommt nicht zurück ins Lager.' : 'Das Teil verlässt die Kleiderkammer.')
            ->modalSubmitActionLabel('Ausmustern')
            ->schema([StorePage::reasonField()])
            ->action(function (array $data, StoreService $service) {
                $item = $this->item;
                if ($item === null) {
                    return;
                }
                /** @var User $by */
                $by = auth()->user();
                try {
                    $issue = $this->issuance();
                    $issue !== null ? $service->disposeIssued($issue, (string) $data['reason'], $by) : $service->retireItem($item, (string) $data['reason'], $by);
                } catch (ValidationException) {
                    $this->changedMeanwhile($item);

                    return;
                }
                $this->show($item);
                $this->done = 'Ausgemustert';
            });
    }

    #[Computed]
    public function item(): ?Item
    {
        return $this->itemId === null ? null
            : Item::withTrashed()->with(['itemType', 'size', 'group', 'store'])->find($this->itemId);
    }

    /** The open issue shown on the page, if there still is one */
    public function issuance(): ?IssuedItem
    {
        return $this->issueId === null ? null : IssuedItem::with('user')->whereNull('returned_at')->find($this->issueId);
    }

    /** @return Collection<int, Movement> */
    public function movements(): Collection
    {
        return $this->itemId === null ? collect() : Movement::where('item_id', $this->itemId)->latest('created_at')->latest('id')->limit(5)->get();
    }

    /** The name on the button, so nothing goes to the wrong person */
    public function chosenName(): ?string
    {
        $id = (int) ($this->data['user_id'] ?? 0);

        return $id > 0 ? User::whereKey($id)->value('name') : null;
    }

    /** Only something that can be a code of the Kleiderkammer is offered as a new piece, not e.g. a web address */
    public function canCreateUnknown(): bool
    {
        return $this->unknown !== null && mb_strlen($this->unknown) <= 50 && preg_match('/^[\pL\pN][\pL\pN ._\-]*$/u', $this->unknown) === 1;
    }

    public function createUrl(): string
    {
        return ItemResource::getUrl('create', ['code' => $this->unknown]);
    }

    private function show(?Item $item): void
    {
        $this->itemId = $item?->id;
        $this->issueId = $item?->currentIssuance()->latest('issued_at')->value('id');
        $this->done = null;
        $this->unknown = null;
        unset($this->item);
        $this->resetErrorBag();
        $this->form->fill(['user_id' => $this->rememberedMember()]);
    }

    private function rememberedMember(): ?int
    {
        $last = session(self::REMEMBER_KEY);
        if (! is_array($last) || $last['until'] < now()->getTimestamp()) {
            return null;
        }

        return User::whereKey($last['id'])->where('status', MemberStatus::Active->value)->value('id');
    }

    /** Someone else was faster, or a second tap: show what is true now */
    private function changedMeanwhile(Item $item): void
    {
        $this->show($item);
        Notification::make()->warning()->title('Das Teil hat sich inzwischen geändert')->body('Du siehst jetzt den aktuellen Stand.')->send();
    }
}
