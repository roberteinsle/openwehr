<?php

namespace Modules\Kleiderkammer\src\Livewire;

use App\Models\User;
use App\Services\ParentAccess;
use App\Services\ParentRegistry;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Kleiderkammer\src\Services\EquipmentMessageService;

/** "Meine Ausrüstung" and "Zu erledigen" in the Eltern-Bereich: open Wäsche-Aufforderungen with "Gewaschen" */
class WashOrderNotice extends Component
{
    /** Eltern-Bereich: the child whose items a parent sees (null = the signed-in Kamerad's own) */
    #[Locked]
    public ?int $childId = null;

    public ?string $flash = null;

    private function owner(): User
    {
        $owner = app(ParentAccess::class)->memberFor($this->childId);
        abort_unless($owner !== null, 404);

        return $owner;
    }

    /** Who reports it: the Kamerad themselves, or the parent with their name */
    private function reporter(): array
    {
        if ($this->childId === null) {
            $user = $this->owner();

            return [$user->name, $user];
        }
        $web = auth('web')->user();

        return [app(ParentAccess::class)->name().' (erziehungsberechtigt)', $web instanceof User ? $web : null];
    }

    /** @param  ?int  $orderId  null = all open ones */
    public function washed(EquipmentMessageService $service, ?int $orderId = null): void
    {
        [$name, $user] = $this->reporter();
        $count = $service->confirmWashed($this->owner(), $orderId === null ? null : [$orderId], $name, $user);
        $this->flash = $count === 1 ? 'Danke, als gewaschen gemeldet.' : 'Danke, '.$count.' Teile als gewaschen gemeldet.';
        $this->dispatch('wash-orders-changed');
        if ($this->childId !== null) {
            $this->dispatch(ParentRegistry::CHANGED);
        }
    }

    public function render(EquipmentMessageService $service)
    {
        return view('kleiderkammer::livewire.wash-order-notice', ['orders' => $service->openWashOrders($this->owner())]);
    }
}
