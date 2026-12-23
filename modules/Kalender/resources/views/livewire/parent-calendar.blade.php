<div class="mx-auto max-w-3xl space-y-4">
    <a href="{{ route('parents.child', $child) }}" class="inline-flex items-center gap-1 text-sm text-fw-navy">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
        Zurück zu {{ $child->name }}
    </a>
    <div>
        <h1 class="text-xl font-bold text-gray-900">Termine</h1>
        <p class="text-sm text-gray-500">Alles, was in den nächsten sechs Monaten für {{ $child->name }} ansteht.</p>
    </div>
    <livewire:kalender.parent-events :child-id="$child->id" :key="'pe-'.$child->id" />
</div>
