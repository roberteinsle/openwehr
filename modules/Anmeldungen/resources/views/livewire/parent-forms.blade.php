@php($tones = ['green' => 'bg-green-100 text-green-800', 'amber' => 'bg-amber-100 text-amber-800', 'gray' => 'bg-gray-100 text-gray-700', 'navy' => 'bg-blue-100 text-fw-navy'])
<div class="space-y-3">
    @forelse($forms as $form)
        @php($state = $states[$form->id])
        <a href="{{ route('anmeldungen.parent-form', [$child, $form]) }}" class="flex items-center gap-3 rounded-xl border border-gray-100 p-3 hover:bg-gray-50" wire:key="pf-{{ $form->id }}">
            <span class="min-w-0 flex-1">
                <span class="block font-medium text-gray-900">{{ $form->title }}</span>
                <span class="block text-sm text-gray-500">{{ collect([$form->dateLabel(), $form->location])->filter()->implode(' · ') }}</span>
                @if($form->deadline)<span class="block text-xs text-gray-500">Anmeldeschluss {{ $form->deadline->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i') }} Uhr</span>@endif
                <span class="mt-1.5 inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $tones[$state['tone']] }}">{{ $state['label'] }}</span>
            </span>
            <svg class="h-4 w-4 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        </a>
    @empty
        <p class="text-sm text-gray-500">Gerade ist keine Anmeldung offen.</p>
    @endforelse
</div>
