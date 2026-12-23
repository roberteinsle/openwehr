<?php

namespace Modules\Kalender\src\Livewire;

use App\Services\ParentAccess;
use App\Services\ParentRegistry;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Models\Response;
use Modules\Kalender\src\Support\ParentAgenda;

/** Eltern-Bereich: the next Termine of a child in short with the state of the Rückmeldung; details and all others are on their own page */
class ParentNextEvents extends Component
{
    public const LIMIT = 3;

    #[Locked]
    public int $childId;

    public function mount(): void
    {
        abort_unless(app(ParentAccess::class)->child($this->childId) !== null, 404);
    }

    public function hydrate(): void
    {
        $this->mount();
    }

    /** Answered in "Zu erledigen": render again with the new state */
    #[On(ParentRegistry::CHANGED)]
    public function answered(): void {}

    /**
     * @param  array{event: Event, forChild: bool, parent: ?Event}  $card
     * @return ?array{label: string, open: bool} null without Rückmeldung
     */
    private function state(array $card): ?array
    {
        $labels = [];
        if ($card['forChild'] && $card['event']->rsvp) {
            $labels[] = $card['event']->responses->first()?->status;
        }
        if ($card['parent']?->rsvp) {
            $labels[] = $card['parent']->parentResponses->first()?->status;
        }
        if ($labels === []) {
            return null;
        }
        if (in_array(null, $labels, true)) {
            return $card['event']->acceptsResponses() ? ['label' => 'Rückmeldung offen', 'open' => true] : null;
        }

        return ['label' => Response::labelOf($labels[0]), 'open' => false];
    }

    public function render()
    {
        $child = app(ParentAccess::class)->child($this->childId);
        abort_if($child === null, 404);
        $cards = ParentAgenda::cards($child);

        return view('kalender::livewire.parent-next-events', [
            'child' => $child,
            'rows' => $cards->take(self::LIMIT)->map(fn (array $card) => $card + ['state' => $this->state($card)]),
            'total' => $cards->count(),
        ]);
    }
}
