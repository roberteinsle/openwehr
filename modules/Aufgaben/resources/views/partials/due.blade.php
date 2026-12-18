{{-- The due date of a task with its state --}}
@if($task->isDone())
    <span class="rounded bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-800">Erledigt</span>
@elseif($task->isOverdue())
    <span class="rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">Überfällig seit {{ $task->due_on->format('d.m.Y') }}</span>
@elseif($task->isDueSoon())
    <span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Fällig bis {{ $task->due_on->format('d.m.Y') }}</span>
@else
    <span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-700">Fällig bis {{ $task->due_on->format('d.m.Y') }}</span>
@endif
