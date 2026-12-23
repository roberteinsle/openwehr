<?php

namespace Modules\Kalender\src\Livewire\Concerns;

use App\Models\User;
use App\Services\ParentAccess;
use App\Services\ParentRegistry;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Kalender\src\Services\EventService;
use Modules\Kalender\src\Support\ParentAgenda;

/** Eltern-Bereich components that answer Termine: for the child (counting) and for the parents themselves */
trait AnswersAsParent
{
    #[Locked]
    public int $childId;

    /** @var array<int|string, string> comment per event (key p<id>: the parent's own answer) */
    public array $comments = [];

    public ?string $flash = null;

    /** On the first render and on every update: only a child of the signed-in parent */
    public function mount(): void
    {
        $this->child();
    }

    private function child(): User
    {
        $child = app(ParentAccess::class)->child($this->childId);
        abort_if($child === null, 404);

        return $child;
    }

    public function hydrate(): void
    {
        $this->mount();
    }

    public function respond(int $eventId, string $status, EventService $events): void
    {
        $this->resetErrorBag();
        $guardian = app(ParentAccess::class)->guardianFor($this->childId);
        $child = $this->child();
        $event = ParentAgenda::events($child)->firstWhere('id', $eventId);
        abort_unless($guardian && $event, 404);

        try {
            $events->respondAsGuardian($event, $guardian, $status, $this->comments[$eventId] ?? null);
        } catch (ValidationException $e) {
            $this->addError('e'.$eventId, collect($e->errors())->flatten()->first());

            return;
        }
        $this->flash = 'Rückmeldung für „'.$event->title.'“ gespeichert.';
        $this->dispatch(ParentRegistry::CHANGED);
    }

    /** "Eltern der Abteilung": the parent answers for themselves */
    public function respondAsParent(int $eventId, string $status, EventService $events): void
    {
        $this->resetErrorBag();
        $guardian = app(ParentAccess::class)->guardianFor($this->childId);
        $child = $this->child();
        $event = ParentAgenda::parentEvents($child)->firstWhere('id', $eventId);
        abort_unless($guardian && $event, 404);

        try {
            $events->respondAsParent($event, $guardian, $status, $this->comments['p'.$eventId] ?? null);
        } catch (ValidationException $e) {
            $this->addError('p'.$eventId, collect($e->errors())->flatten()->first());

            return;
        }
        $this->flash = 'Deine Rückmeldung für „'.$event->title.'“ ist gespeichert.';
        $this->dispatch(ParentRegistry::CHANGED);
    }
}
