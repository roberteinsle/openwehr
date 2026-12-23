{{-- "Zu erledigen" on top of the child's page: what waits for the parents, to be done right here (ParentRegistry::todo) --}}
@if($todos !== [])
    <section class="rounded-2xl border border-fw-red/30 bg-white p-4 shadow-sm" data-parent-todos wire:key="todos">
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <h2 class="mr-1 text-base font-semibold text-gray-900">Zu erledigen</h2>
            @foreach($todos as $todo)<span class="rounded-full bg-fw-red px-2 py-0.5 text-xs font-semibold text-white">{{ $todo['label'] }}</span>@endforeach
        </div>
        <div class="space-y-3">
            @foreach($todos as $todo)
                <div wire:key="t-{{ $todo['component'] }}">@livewire($todo['component'], ['childId' => $child->id], key('t-'.$child->id.'-'.$todo['component']))</div>
            @endforeach
        </div>
    </section>
@else
    <p class="flex items-center gap-2 rounded-2xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800" data-parent-done wire:key="done" role="status">
        <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
        {{ $hadTodos ? 'Alles erledigt, danke!' : 'Gerade ist nichts zu erledigen.' }}
    </p>
@endif
