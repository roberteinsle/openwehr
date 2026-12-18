<?php

namespace Modules\Aufgaben\src\Livewire;

use App\Services\OccasionRegistry;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Aufgaben\src\Models\Task;
use Modules\Aufgaben\src\Services\TaskService;

/** Create or change a task: what, until when, for whom, optionally for an Anlass */
class TaskForm extends Component
{
    #[Locked]
    public ?int $taskId = null;

    public array $form = [];

    public function mount(?Task $item = null): void
    {
        abort_unless(TaskService::canDistribute(auth()->user()), 403);
        $task = $item?->exists ? $item : null;
        $this->taskId = $task?->id;
        $this->form = [
            'title' => (string) $task?->title,
            'description' => (string) $task?->description,
            'due_on' => $task?->due_on?->toDateString() ?? '',
            'user_ids' => $task ? $task->assignees()->pluck('users.id')->map(fn ($id) => (string) $id)->all() : [],
            // From an Anlass's page: /aufgaben/neu?anlass=kalender:12
            'occasion' => $task ? (string) $task->occasion : (string) request()->query('anlass', ''),
        ];
    }

    public function save(TaskService $tasks)
    {
        abort_unless(TaskService::canDistribute(auth()->user()), 403);
        $this->resetErrorBag();
        try {
            $task = $tasks->save(auth()->user(), $this->taskId ? Task::findOrFail($this->taskId) : null, $this->form);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return null;
        }

        return redirect()->route('aufgaben.show', $task);
    }

    public function render(TaskService $tasks)
    {
        $task = $this->taskId ? Task::find($this->taskId) : null;
        $occasions = app(OccasionRegistry::class)->options(auth()->user())->pluck('label', 'ref');
        // A task keeps its Anlass even when it is no longer offered (e.g. already over)
        if ($task?->occasion && ! $occasions->has($task->occasion)) {
            $occasions->prepend($task->occasionInfo()['label'] ?? $task->occasion, $task->occasion);
        }

        return view('aufgaben::livewire.task-form', [
            'task' => $task,
            'people' => $tasks->assignable()->pluck('name', 'id'),
            'occasions' => $occasions,
        ]);
    }
}
