{{-- "Für wen? – nur mit Qualifikation": codes of the BadgeRegistry, resolved by App\Support\Audience; $model = Livewire property, $selected = its value --}}
@php($qualificationCodes = app(\App\Services\BadgeRegistry::class)->codes($selected ?? []))
@if($qualificationCodes !== [])
    <details class="text-sm text-gray-700" @if(($selected ?? []) !== []) open @endif>
        <summary class="cursor-pointer text-gray-600">Nur mit Qualifikation</summary>
        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
            @foreach($qualificationCodes as $code)
                <label class="inline-flex items-center gap-1.5" wire:key="q-{{ $model }}-{{ $loop->index }}"><input type="checkbox" value="{{ $code }}" wire:model="{{ $model }}" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> {{ $code }}</label>
            @endforeach
        </div>
        <p class="mt-1 text-xs text-gray-500">Von der Auswahl (oder allen) nur, wer heute mindestens eine davon gültig hat, z. B. AGT aus dem Atemschutz oder das Kürzel eines Lehrgangs. „Anwärter“ kommt aus dem Dienstgrad (z. B. Feuerwehrmann-Anwärter, Feuerwehranwärterin, Feuerwehrfrau im Praktikum) und endet mit der Beförderung. Namentlich Ausgewählte sind immer dabei. Läuft eine Qualifikation ab, fällt der Kamerad von selbst heraus.</p>
    </details>
@endif
