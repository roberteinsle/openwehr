{{-- When, where (with the route) and who looks after the Veranstaltung; on the Anmeldung, the start page tile's detail and in the Eltern-Bereich --}}
@php($helpers = $helpers ?? $form->helpers()->orderBy('name')->get())
<dl class="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-2">
    @if($form->scheduleLabel())
        <div><dt class="text-xs text-gray-500">Wann</dt><dd class="text-gray-900">{{ $form->scheduleLabel() }}</dd></div>
    @endif
    @if($form->location)
        <div><dt class="text-xs text-gray-500">Wo</dt>
            <dd class="text-gray-900">{{ $form->location }}@if($form->placeAddress())<span class="block text-gray-600">{{ $form->placeAddress() }}</span>@endif
                <a href="{{ $form->navigationUrl() }}" target="_blank" rel="noopener noreferrer" class="mt-0.5 inline-flex items-center gap-1 text-fw-navy underline">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-7-6.2-7-11a7 7 0 1114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                    Navigation starten
                </a>
            </dd>
        </div>
    @endif
    @if($helpers->isNotEmpty())
        <div><dt class="text-xs text-gray-500">Betreuer</dt><dd class="text-gray-900">{{ $helpers->pluck('name')->implode(', ') }}</dd></div>
    @endif
    @if($form->author)
        <div><dt class="text-xs text-gray-500">Organisation</dt><dd class="text-gray-900">{{ $form->author->name }}</dd></div>
    @endif
</dl>
