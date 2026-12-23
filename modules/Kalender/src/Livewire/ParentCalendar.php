<?php

namespace Modules\Kalender\src\Livewire;

use App\Services\ModuleRegistry;
use App\Services\ParentAccess;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Eltern-Bereich, a page of its own: all coming Termine of the child (ParentEvents) with the Kalender-Abo */
class ParentCalendar extends Component
{
    #[Locked]
    public int $childId;

    public function mount(int $child): void
    {
        $this->childId = $child;
    }

    public function render()
    {
        $child = app(ParentAccess::class)->child($this->childId);
        abort_unless($child !== null && app(ModuleRegistry::class)->isActive('kalender') && $child->canUseModule('kalender'), 404);

        return view('kalender::livewire.parent-calendar', ['child' => $child])
            ->layout(Auth::guard('web')->check() ? 'components.layouts.app' : 'components.layouts.parent', ['title' => 'Termine – '.$child->name]);
    }
}
