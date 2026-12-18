@php($input = 'mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-base sm:text-sm focus:border-fw-red focus:ring-fw-red')
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold text-gray-900">Meine Aufgaben</h1>
        @if($distribute)<x-page-action :href="route('aufgaben.create')">Neue Aufgabe</x-page-action>@endif
    </div>
    @if($flash)<p class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">{{ $flash }}</p>@endif
    <div class="rounded-2xl border border-gray-200 bg-white p-5 space-y-3">
        <h2 class="text-sm font-semibold text-gray-900">Offen</h2>
        @forelse($open as $task)
            <div class="border-t border-gray-100 pt-3 first:border-0 first:pt-0" wire:key="t-{{ $task->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <a href="{{ route('aufgaben.show', $task) }}" class="font-medium text-gray-900 hover:underline">{{ $task->title }}</a>
                        <p class="mt-0.5">@include('aufgaben::partials.due', ['task' => $task])</p>
                        @if($info = $task->occasionInfo())<p class="mt-1 text-xs text-gray-500">Anlass: {{ $info['label'] }}</p>@endif
                        @if($task->assignees->count() > 1)<p class="text-xs text-gray-500">Zusammen mit {{ $task->assignees->where('id', '!=', auth()->id())->pluck('name')->join(', ') }} · {{ $task->progressLabel() }}</p>@endif
                    </div>
                    @if($completing !== $task->id)
                        <button type="button" wire:click="startComplete({{ $task->id }})" class="rounded-lg bg-fw-red px-3 py-1.5 text-sm font-semibold text-white">Erledigt</button>
                    @endif
                </div>
                @if($completing === $task->id)
                    <form wire:submit="complete" class="mt-2 space-y-2 rounded-lg bg-gray-50 p-3">
                        <label class="block text-sm text-gray-700">Notiz (optional)<textarea wire:model="note" rows="2" maxlength="500" placeholder="z. B. Zelte stehen im Gerätehaus" class="{{ $input }}"></textarea></label>
                        @error('note')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                        <div class="flex gap-2">
                            <button type="submit" class="rounded-lg bg-fw-red px-3 py-1.5 text-sm font-semibold text-white">{{ $task->assignees->count() > 1 ? 'Meinen Teil als erledigt melden' : 'Als erledigt melden' }}</button>
                            <button type="button" wire:click="$set('completing', null)" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-700">Abbrechen</button>
                        </div>
                    </form>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500">Du hast keine offenen Aufgaben.</p>
        @endforelse
    </div>
    @if($done->isNotEmpty())
        <div class="rounded-2xl border border-gray-200 bg-white p-5 space-y-2">
            <h2 class="text-sm font-semibold text-gray-900">Zuletzt erledigt</h2>
            @foreach($done as $task)
                @php($mine = $task->assignees->firstWhere('id', auth()->id())?->pivot)
                <p class="text-sm text-gray-600" wire:key="d-{{ $task->id }}"><a href="{{ route('aufgaben.show', $task) }}" class="hover:underline">{{ $task->title }}</a> ·
                    @if($task->isDone()) erledigt {{ $task->done_at->setTimezone('Europe/Berlin')->format('d.m.Y') }}@if($task->doneBy) von {{ $task->doneBy->name }}@endif
                    @else dein Teil erledigt {{ $mine?->done_at?->setTimezone('Europe/Berlin')->format('d.m.Y') }}, {{ $task->progressLabel() }}@endif</p>
            @endforeach
        </div>
    @endif
</div>
