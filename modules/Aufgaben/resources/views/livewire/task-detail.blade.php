@php($input = 'mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-base sm:text-sm focus:border-fw-red focus:ring-fw-red')
<div class="mx-auto max-w-2xl space-y-4">
    <a href="{{ $distribute ? route('aufgaben.manage') : route('aufgaben.index') }}" class="inline-flex items-center gap-1 text-sm text-fw-navy hover:underline">← {{ $distribute ? 'Alle Aufgaben' : 'Meine Aufgaben' }}</a>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <h1 class="text-xl font-bold text-gray-900">{{ $task->title }}</h1>
        @if($distribute)<x-page-action :href="route('aufgaben.edit', $task)">Bearbeiten</x-page-action>@endif
    </div>
    @if($flash)<p class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">{{ $flash }}</p>@endif
    <div class="space-y-3 rounded-2xl border border-gray-200 bg-white p-5 text-sm">
        <p>@include('aufgaben::partials.due', ['task' => $task])</p>
        @if($task->description)<p class="whitespace-pre-line text-gray-800">{{ $task->description }}</p>@endif
        <dl class="grid grid-cols-1 gap-2 sm:grid-cols-[10rem_1fr]">
            <dt class="text-gray-500">Fällig bis</dt><dd class="text-gray-900">{{ $task->due_on->format('d.m.Y') }}</dd>
            <dt class="text-gray-500">Zuständig</dt>
            <dd class="space-y-1 text-gray-900">
                @foreach($task->assignees as $person)
                    <p wire:key="a-{{ $person->id }}">{{ $person->name }}
                        @if($person->pivot->done_at)<span class="text-xs text-green-700">· erledigt {{ $person->pivot->done_at->setTimezone('Europe/Berlin')->format('d.m.Y H:i') }}</span>@elseif(! $task->isDone())<span class="text-xs text-gray-500">· offen</span>@endif
                        @if($person->pivot->done_note)<span class="block whitespace-pre-line text-xs text-gray-600">{{ $person->pivot->done_note }}</span>@endif
                    </p>
                @endforeach
                @if($task->progressLabel() && ! $task->isDone())<p class="text-xs text-gray-500">{{ $task->progressLabel() }}</p>@endif
            </dd>
            @if($info = $task->occasionInfo())
                <dt class="text-gray-500">Anlass</dt><dd class="text-gray-900">@if($info['url'])<a href="{{ $info['url'] }}" class="text-fw-navy hover:underline">{{ $info['label'] }}</a>@else{{ $info['label'] }}@endif</dd>
            @endif
            <dt class="text-gray-500">Angelegt von</dt><dd class="text-gray-900">{{ $task->creator?->name ?? '–' }}, {{ $task->created_at->setTimezone('Europe/Berlin')->format('d.m.Y') }}</dd>
            @if($task->isDone())
                <dt class="text-gray-500">Erledigt</dt><dd class="text-gray-900">{{ $task->done_at->setTimezone('Europe/Berlin')->format('d.m.Y H:i') }}@if($task->doneBy) von {{ $task->doneBy->name }}@endif</dd>
                @if($task->done_note)<dt class="text-gray-500">Notiz</dt><dd class="whitespace-pre-line text-gray-900">{{ $task->done_note }}</dd>@endif
            @endif
        </dl>
    </div>
    @error('note')<p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror
    @php($ownOpen = $task->isAssigned(auth()->user()) && ! $task->isDoneBy(auth()->user()))
    @if(! $task->isDone() && ($ownOpen || $distribute))
        <form wire:submit="complete" class="space-y-2 rounded-2xl border border-gray-200 bg-white p-5">
            <label class="block text-sm text-gray-700">Notiz zum Erledigen (optional)<textarea wire:model="note" rows="2" maxlength="500" class="{{ $input }}"></textarea></label>
            <div class="flex flex-wrap gap-2">
                @if($ownOpen)<button type="submit" class="rounded-lg bg-fw-red px-4 py-2 text-sm font-semibold text-white">{{ $task->assignees->count() > 1 ? 'Meinen Teil als erledigt melden' : 'Als erledigt melden' }}</button>@endif
                @if($distribute && ($task->openAssignees()->count() > 1 || ! $ownOpen))<button type="button" wire:click="complete(true)" wire:confirm="Aufgabe für alle erledigen?\nSie gilt dann auch für die als erledigt, die noch nichts gemeldet haben." data-confirm-button="Für alle erledigt" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm text-gray-700">Für alle erledigt</button>@endif
            </div>
        </form>
    @endif
    @if($distribute)
        <div class="flex flex-wrap gap-3 text-sm">
            @if($task->isDone())<button type="button" wire:click="reopen" class="text-fw-navy underline">Wieder öffnen</button>@endif
            <button type="button" wire:click="delete" wire:confirm="Aufgabe löschen?\n„{{ $task->title }}“ verschwindet bei allen, auch die Rückmeldungen dazu." data-confirm-button="Aufgabe löschen" data-confirm-danger class="text-red-600 underline">Löschen</button>
        </div>
    @endif
</div>
