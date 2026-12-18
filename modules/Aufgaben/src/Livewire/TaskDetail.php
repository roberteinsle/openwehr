<?php

namespace Modules\Aufgaben\src\Livewire;

use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Aufgaben\src\Models\Task;
use Modules\Aufgaben\src\Services\TaskService;

/** One task: what, until when, for whom, the Anlass; "Erledigt" for the assigned, reopen and delete for the Aufgabenverteiler */
class TaskDetail extends Component
{
    #[Locked]
    public int $taskId;

    public string $note = '';

    public ?string $flash = null;

    public function mount(Task $item): void
    {
        abort_unless(TaskService::mayView(auth()->user(), $item->load('assignees')), 403);
        $this->taskId = $item->id;
    }

    private function task(): Task
    {
        $task = Task::with(['assignees', 'creator', 'doneBy'])->findOrFail($this->taskId);
        abort_unless(TaskService::mayView(auth()->user(), $task), 403);

        return $task;
    }

    /** $all: an Aufgabenverteiler closes the task for everyone */
    public function complete(TaskService $tasks, bool $all = false): void
    {
        try {
            $tasks->complete(auth()->user(), $this->task(), $this->note, $all);
        } catch (ValidationException $e) {
            $this->addError('note', collect($e->errors())->flatten()->first());

            return;
        }
        $this->note = '';
        $this->flash = $all ? 'Die Aufgabe ist für alle erledigt.' : 'Als erledigt gemeldet.';
    }

    public function reopen(TaskService $tasks): void
    {
        try {
            $tasks->reopen(auth()->user(), $this->task());
        } catch (ValidationException $e) {
            $this->addError('note', collect($e->errors())->flatten()->first());

            return;
        }
        $this->flash = 'Die Aufgabe ist wieder offen.';
    }

    public function delete(TaskService $tasks)
    {
        try {
            $tasks->delete(auth()->user(), $this->task());
        } catch (ValidationException $e) {
            $this->addError('note', collect($e->errors())->flatten()->first());

            return null;
        }

        return redirect()->route('aufgaben.manage');
    }

    public function render()
    {
        return view('aufgaben::livewire.task-detail', [
            'task' => $this->task(),
            'distribute' => TaskService::canDistribute(auth()->user()),
        ]);
    }
}
