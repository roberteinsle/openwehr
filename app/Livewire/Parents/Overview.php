<?php

namespace App\Livewire\Parents;

use App\Models\Contact;
use App\Services\ParentAccess;
use App\Services\ParentRegistry;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Eltern-Bereich: the children of the signed-in parent, and per child what is "Zu erledigen" and the parts
 * the modules registered (next Termine, Anmeldungen, Ausrüstung). With one child it opens right away.
 */
class Overview extends Component
{
    #[Locked]
    public ?int $childId = null;

    /** Something was open when the page was opened: once it is done, the box says so instead of vanishing */
    #[Locked]
    public bool $hadTodos = false;

    public function mount(?int $child = null): void
    {
        $children = app(ParentAccess::class)->children();
        if ($child === null && $children->count() === 1) {
            $child = $children->first()->id;
        }
        abort_if($child !== null && ! $children->contains('id', $child), 404);
        $this->childId = $child;
        $this->hadTodos = $child !== null && app(ParentRegistry::class)->todosFor($children->firstWhere('id', $child)) !== [];
    }

    /** A part of the page finished a to-do: render again, so the box is up to date */
    #[On(ParentRegistry::CHANGED)]
    public function todoChanged(): void {}

    public function render()
    {
        $parents = app(ParentAccess::class);
        $children = $parents->children();
        $child = $this->childId ? $children->firstWhere('id', $this->childId) : null;
        abort_if($this->childId && ! $child, 404);

        return view('livewire.parents.overview', [
            'children' => $children,
            'child' => $child,
            'todos' => $child ? app(ParentRegistry::class)->todosFor($child) : [],
            'sections' => $child ? app(ParentRegistry::class)->for($child) : [],
            // The Ansprechpartner the child sees (by its Abteilungen)
            'contacts' => $child ? Contact::sections($child->groups()->pluck('groups.id')->map(fn ($id) => (int) $id)->all()) : collect(),
            'parentName' => $parents->name(),
            'guardianOnly' => $parents->guardianOnly(),
        ])->layout(Auth::guard('web')->check() ? 'components.layouts.app' : 'components.layouts.parent', ['title' => $child ? $child->name : 'Eltern-Bereich']);
    }
}
