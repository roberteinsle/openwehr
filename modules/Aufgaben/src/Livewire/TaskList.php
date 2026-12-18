<?php

namespace Modules\Aufgaben\src\Livewire;

use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Aufgaben\src\Models\Task;
use Modules\Aufgaben\src\Services\TaskService;

/** All tasks for the Aufgabenverteiler, grouped by Anlass, filtered by state */
class TaskList extends Component
{
    public const STATES = ['open' => 'Offen', 'overdue' => 'Überfällig', 'done' => 'Erledigt', 'all' => 'Alle'];

    #[Url(as: 'stand')]
    public string $state = 'open';

    #[Url(as: 'anlass')]
    public string $occasion = '';

    public function mount(): void
    {
        abort_unless(TaskService::canDistribute(auth()->user()), 403);
    }

    public function render()
    {
        abort_unless(TaskService::canDistribute(auth()->user()), 403);
        $state = array_key_exists($this->state, self::STATES) ? $this->state : 'open';
        $today = TaskService::today()->toDateString();

        $tasks = Task::with(['assignees', 'doneBy'])
            ->when($state === 'open', fn ($q) => $q->whereNull('done_at'))
            ->when($state === 'overdue', fn ($q) => $q->whereNull('done_at')->where('due_on', '<', $today))
            ->when($state === 'done', fn ($q) => $q->whereNotNull('done_at'))
            ->when($this->occasion === '-', fn ($q) => $q->whereNull('occasion'))
            ->when($this->occasion !== '' && $this->occasion !== '-', fn ($q) => $q->where('occasion', $this->occasion))
            ->orderByRaw('done_at is not null')->orderBy('due_on')->orderBy('id')
            ->limit(300)->get();

        // The Anlässe that have tasks, for the filter; the label as stored (no lookups per row)
        $occasions = Task::whereNotNull('occasion')->orderBy('occasion_title')->get(['occasion', 'occasion_title'])
            ->unique('occasion')->pluck('occasion_title', 'occasion');

        return view('aufgaben::livewire.task-list', [
            'groups' => $tasks->groupBy(fn (Task $t) => $t->occasion ?? ''),
            'occasions' => $occasions,
            'counts' => [
                'open' => Task::open()->count(),
                'overdue' => Task::open()->where('due_on', '<', $today)->count(),
            ],
        ]);
    }
}
