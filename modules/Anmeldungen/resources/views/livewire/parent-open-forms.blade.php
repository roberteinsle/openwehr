<div class="space-y-3">
    @error('form')<p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror
    @foreach($forms as $form)
        <div class="rounded-xl border border-gray-100 p-3" wire:key="pof-{{ $form->id }}">
            <p class="text-xs font-semibold uppercase tracking-wide text-fw-navy">Noch nicht angemeldet</p>
            <p class="font-medium text-gray-900">{{ $form->title }}</p>
            <p class="text-sm text-gray-600">{{ collect([$form->dateLabel(), $form->location])->filter()->implode(' · ') }}</p>
            @if($form->deadline)<p class="text-xs text-gray-500">Anmeldeschluss {{ $form->deadline->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i') }} Uhr</p>@endif
            <div class="mt-2 flex gap-2">
                <a href="{{ route('anmeldungen.parent-form', [$child, $form]) }}" class="flex-1 rounded-lg bg-fw-navy px-3 py-2 text-center text-sm font-semibold text-white">Zur Anmeldung</a>
                <button type="button" wire:click="decline({{ $form->id }})" wire:confirm="{{ $child->name }} kommt nicht mit?\nBis zum Anmeldeschluss könnt ihr das unter „Anmeldungen“ noch ändern." data-confirm-button="Kommt nicht mit" wire:loading.attr="disabled" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700">Kommt nicht</button>
            </div>
        </div>
    @endforeach
</div>
