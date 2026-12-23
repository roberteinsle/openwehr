<div class="space-y-3">
    @foreach($forms as $form)
        <div class="rounded-xl border border-gray-100 p-3" wire:key="pof-{{ $form->id }}">
            <p class="text-xs font-semibold uppercase tracking-wide text-fw-navy">Noch nicht angemeldet</p>
            <p class="font-medium text-gray-900">{{ $form->title }}</p>
            <p class="text-sm text-gray-600">{{ collect([$form->dateLabel(), $form->location])->filter()->implode(' · ') }}</p>
            @if($form->deadline)<p class="text-xs text-gray-500">Anmeldeschluss {{ $form->deadline->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i') }} Uhr</p>@endif
            <a href="{{ route('anmeldungen.parent-form', [$child, $form]) }}" class="mt-2 block rounded-lg bg-fw-navy px-4 py-2 text-center text-sm font-semibold text-white">Ansehen und anmelden</a>
        </div>
    @endforeach
</div>
