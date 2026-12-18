<?php

namespace Modules\Aufgaben\src\Livewire;

use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Modules\Aufgaben\src\Models\Task;
use Modules\Aufgaben\src\Services\TaskService;

/** Meine Aufgaben: the tasks with the Kamerad's part open by due date, "Erledigt" for the own part with a note, and the recently done ones */
class MyTasks extends Component
{
    public ?int $completing = null;

    public string $note = '';

    public ?string $flash = null;

    public function startComplete(int $taskId): void
    {
        $this->completing = $taskId;
        $this->note = '';
        $this->resetErrorBag();
    }

    public function complete(TaskService $tasks): void
    {
        $task = Task::openFor(auth()->user())->with('assignees')->find($this->completing);
        if (! $task) {
            $this->completing = null;

            return;
        }
        try {
            $tasks->complete(auth()->user(), $task, $this->note);
        } catch (ValidationException $e) {
            $this->addError('note', collect($e->errors())->flatten()->first());

            return;
        }
        $this->completing = null;
        $this->note = '';
        $this->flash = '„'.$task->title.'“: dein Teil ist als erledigt gemeldet.';
    }

    public function render(TaskService $tasks)
    {
        $user = auth()->user();

        return view('aufgaben::livewire.my-tasks', [
            'open' => $tasks->openFor($user),
            // The own part or the whole task done within the last 30 days
            'done' => Task::assignedTo($user)->whereNot(fn ($q) => $q->openFor($user))->where('updated_at', '>=', now()->subDays(30))
                ->with(['assignees', 'doneBy'])->orderByDesc('updated_at')->limit(20)->get(),
            'distribute' => TaskService::canDistribute($user),
        ]);
    }
}
