<?php

namespace App\Services;

use App\Models\User;
use Closure;

/**
 * The Eltern-Bereich (/eltern/{kind}) is built from module parts: Kalender (Termine, Rückmeldung, Abo),
 * Kleiderkammer (Ausrüstung), Anmeldungen … Each module registers a Livewire component that gets the
 * child as #[Locked] childId and checks it again with ParentAccess::child() – the core knows no module.
 *
 * What waits for the parents stands in the box "Zu erledigen" on top (todo()): open Rückmeldungen,
 * Anmeldungen, Wäsche. A component that changes one dispatches CHANGED, so the box and the other parts follow.
 */
class ParentRegistry
{
    /** Browser event of a todo component after something was done */
    public const CHANGED = 'parent-todo-changed';

    /** @var array<string, array{module: string, title: string, component: string, order: int, visible: ?Closure, aside: bool}> */
    private array $sections = [];

    /** @var array<string, array{module: string, component: string, count: Closure, one: string, many: string, order: int}> */
    private array $todos = [];

    /**
     * @param  ?Closure(User): bool  $visible  e.g. only when the child has something there
     * @param  bool  $aside  on wide screens in the right column next to the Termine; on phones all parts stay in one column, those with aside last
     */
    public function section(string $module, string $title, string $component, int $order = 50, ?Closure $visible = null, bool $aside = false): void
    {
        $this->sections[$module.'.'.$component] = compact('module', 'title', 'component', 'order', 'visible', 'aside');
    }

    /**
     * Something that waits for the parents: the component lists it in "Zu erledigen" and lets them do it there
     *
     * @param  Closure(User): int  $count  how much is open for this child; 0 = the component is left out
     * @param  string  $one  shown with the child in the list and on the start page card: "1 " + "Rückmeldung offen"
     * @param  string  $many  the same for more than one: "2 " + "Rückmeldungen offen"
     */
    public function todo(string $module, string $component, Closure $count, string $one, string $many, int $order = 50): void
    {
        $this->todos[$module.'.'.$component] = compact('module', 'component', 'count', 'one', 'many', 'order');
    }

    /** @return list<array{component: string, label: string}> what is open for this child in the active modules, in order */
    public function todosFor(User $child): array
    {
        $modules = app(ModuleRegistry::class);

        return collect($this->todos)
            ->filter(fn (array $t) => $modules->isActive($t['module']))->sortBy('order')
            ->map(function (array $t) use ($child) {
                $count = ($t['count'])($child);

                return ['component' => $t['component'], 'label' => $count.' '.($count === 1 ? $t['one'] : $t['many']), 'count' => $count];
            })
            ->filter(fn (array $t) => $t['count'] > 0)
            ->map(fn (array $t) => ['component' => $t['component'], 'label' => $t['label']])->values()->all();
    }

    /** @return list<string> the to-dos of this child as short labels, e.g. "2 Rückmeldungen offen" */
    public function badges(User $child): array
    {
        return array_column($this->todosFor($child), 'label');
    }

    /** @return list<array{module: string, title: string, component: string, order: int, visible: ?Closure, aside: bool}> the parts for this child, in order */
    public function for(User $child): array
    {
        $modules = app(ModuleRegistry::class);

        return collect($this->sections)
            ->filter(fn (array $s) => $modules->isActive($s['module']) && ($s['visible'] === null || ($s['visible'])($child)))
            ->sortBy('order')->values()->all();
    }
}
