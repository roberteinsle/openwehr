<?php

namespace Modules\Kalender\src\Livewire;

use App\Services\ParentAccess;
use Livewire\Component;
use Modules\Kalender\src\Livewire\Concerns\AnswersAsParent;
use Modules\Kalender\src\Services\FeedService;
use Modules\Kalender\src\Support\ParentAgenda;

/**
 * Eltern-Bereich, page "Termine": all coming Termine of a child with the Rückmeldung of the parent (kept apart
 * from the child's own, and counting), plus the parent's Kalender-Abo with the Termine of all their children.
 */
class ParentEvents extends Component
{
    use AnswersAsParent;

    public bool $showFeed = false;

    public function newFeed(FeedService $feeds): void
    {
        $feeds->regenerateParent((string) app(ParentAccess::class)->email());
        $this->showFeed = true;
        $this->flash = 'Neue Abo-Adresse erzeugt – die alte funktioniert nicht mehr.';
    }

    public function render(FeedService $feeds)
    {
        $child = $this->child();

        return view('kalender::livewire.parent-events', [
            'child' => $child,
            'cards' => ParentAgenda::cards($child),
            'feedUrl' => $this->showFeed ? $feeds->parentUrl((string) app(ParentAccess::class)->email()) : null,
        ]);
    }
}
