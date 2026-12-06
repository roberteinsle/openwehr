<?php

namespace Modules\Kleiderkammer\src\Livewire;

use App\Models\Group;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Modules\Kleiderkammer\src\Models\EquipmentMessage;
use Modules\Kleiderkammer\src\Models\IssuedItem;
use Modules\Kleiderkammer\src\Models\ItemType;
use Modules\Kleiderkammer\src\Services\EquipmentMessageService;

/**
 * Wäsche-Aufforderung (/kleiderkammer/waesche): Betreuer, Jugendwart or Kleiderwart ask one or all members of an
 * Abteilung (e.g. after the Zeltlager) to wash their issued items at home, and see per member what is still open.
 */
class WashOrders extends Component
{
    public ?int $groupId = null;

    /** @var list<string> member ids */
    public array $members = [];

    /** all = every issued item, types = only the Artikel in $types */
    public string $scope = 'all';

    /** @var list<string> item type ids */
    public array $types = [];

    public string $note = '';

    public ?string $flash = null;

    public function boot(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && app(EquipmentMessageService::class)->mayOrderWashing($user), 403);
    }

    public function updatedGroupId(): void
    {
        $this->members = [];
        $this->types = [];
    }

    public function selectAll(): void
    {
        $this->members = $this->candidates()->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    public function send(EquipmentMessageService $service): void
    {
        $this->resetErrorBag();
        $this->flash = null;
        try {
            $asked = $service->orderWashing(auth()->user(), array_map('intval', $this->members),
                $this->scope === 'types' ? array_map('intval', $this->types) : null, $this->note);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        $this->flash = $asked === 1 ? 'Aufforderung verschickt.' : 'Aufforderung an '.$asked.' Mitglieder verschickt.';
        $this->reset('members', 'types', 'note', 'scope');
    }

    /** The members of the chosen Abteilung $by may ask */
    private function candidates()
    {
        return app(EquipmentMessageService::class)->washOrderMembers(auth()->user())
            ->when($this->groupId, fn ($q) => $q->whereHas('groups', fn ($g) => $g->where('groups.id', $this->groupId)))
            ->get();
    }

    public function render(EquipmentMessageService $service)
    {
        $all = $service->washOrderMembers(auth()->user())->with('groups')->get();
        $groupIds = $all->flatMap(fn (User $u) => $u->groups->pluck('id'))->unique();
        $candidates = $this->candidates();
        $memberIds = $candidates->pluck('id');

        $issued = IssuedItem::whereIn('user_id', $memberIds)->whereNull('returned_at')->with(['item'])->get();
        $typeIds = $issued->map(fn (IssuedItem $i) => $i->item->item_type_id ?? $i->item_type_id)->filter()->unique();

        // The state per member: open requests and the last ones done (last 90 days)
        $orders = EquipmentMessage::where('kind', 'wash_order')->whereIn('user_id', $memberIds)
            ->where(fn ($q) => $q->whereNull('handled_at')->orWhere('handled_at', '>=', now()->subDays(90)))
            ->with('requester')->latest()->get()->groupBy('user_id');

        return view('kleiderkammer::livewire.wash-orders', [
            'groups' => Group::whereIn('id', $groupIds)->orderBy('sort_order')->orderBy('name')->get(),
            'candidates' => $candidates,
            'itemTypes' => ItemType::whereIn('id', $typeIds)->orderBy('name')->get(),
            'issuedCount' => $issued->countBy('user_id'),
            'orders' => $orders,
        ]);
    }
}
