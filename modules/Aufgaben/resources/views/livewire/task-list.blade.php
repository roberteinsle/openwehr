@php($input = 'rounded-lg border border-gray-300 px-3 py-2 text-base sm:text-sm focus:border-fw-red focus:ring-fw-red')
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold text-gray-900">Alle Aufgaben</h1>
        <x-page-action :href="route('aufgaben.create')">Neue Aufgabe</x-page-action>
    </div>
    <p class="text-sm text-gray-600">{{ $counts['open'] }} offen @if($counts['overdue']), <span class="font-semibold text-red-700">{{ $counts['overdue'] }} überfällig</span>@endif</p>
    <div class="flex flex-wrap gap-2">
        <select wire:model.live="state" class="{{ $input }}">@foreach(\Modules\Aufgaben\src\Livewire\TaskList::STATES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
        <select wire:model.live="occasion" class="min-w-0 flex-1 {{ $input }}">
            <option value="">Alle Anlässe</option>
            <option value="-">Ohne Anlass</option>
            @foreach($occasions as $ref => $label)<option value="{{ $ref }}">{{ $label }}</option>@endforeach
        </select>
    </div>
    @forelse($groups as $ref => $tasks)
        @php($info = $ref !== '' ? $tasks->first()->occasionInfo() : null)
        <div class="overflow-x-auto rounded-2xl border border-gray-100 bg-white shadow-sm" wire:key="g-{{ $ref ?: 'none' }}">
            <h2 class="border-b border-gray-100 px-4 py-2 text-sm font-semibold text-gray-900">
                @if($info)@if($info['url'])<a href="{{ $info['url'] }}" class="hover:underline">{{ $info['label'] }}</a>@else{{ $info['label'] }}@endif @else Ohne Anlass @endif
                <span class="font-normal text-gray-500">· {{ $tasks->whereNull('done_at')->count() }} von {{ $tasks->count() }} offen</span>
            </h2>
            <table class="min-w-full text-sm">
                <thead><tr class="border-b border-gray-100 text-left text-xs uppercase tracking-wide text-gray-500"><th class="px-4 py-2">Aufgabe</th><th class="px-4 py-2">Zuständig</th><th class="px-4 py-2">Stand</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($tasks as $task)
                        <tr wire:key="t-{{ $task->id }}" class="hover:bg-gray-50">
                            <td class="px-4 py-2"><a href="{{ route('aufgaben.show', $task) }}" class="font-medium text-gray-900 hover:underline">{{ $task->title }}</a></td>
                            <td class="px-4 py-2 text-gray-600">{{ $task->assignees->pluck('name')->join(', ') }}</td>
                            <td class="px-4 py-2">@include('aufgaben::partials.due', ['task' => $task])@if(! $task->isDone() && $task->progressLabel())<span class="block text-xs text-gray-500">{{ $task->progressLabel() }}</span>@endif @if($task->isDone())<span class="block text-xs text-gray-500">{{ $task->done_at->setTimezone('Europe/Berlin')->format('d.m.Y') }}@if($task->doneBy) · {{ $task->doneBy->name }}@endif</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <p class="rounded-2xl border border-gray-100 bg-white px-4 py-6 text-center text-sm text-gray-500 shadow-sm">Keine Aufgaben gefunden.</p>
    @endforelse
</div>
