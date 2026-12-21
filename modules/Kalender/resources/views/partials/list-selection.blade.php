{{-- Sammeländerung toolbar above a list of Termine: $manager, $selectable; ticks go to the component's $selected --}}
@if($manager && $selectable !== [])
    <div class="mb-2 flex flex-wrap items-center gap-3 rounded-lg bg-gray-50 px-3 py-2 text-sm">
        <button type="button" wire:click="$set('selected', @js($selectable))" class="font-semibold text-fw-navy hover:underline">Alle auswählen</button>
        @if($selected !== [])
            <button type="button" wire:click="$set('selected', [])" class="text-gray-600 hover:underline">Auswahl aufheben</button>
            <span class="text-gray-700">{{ count($selected) }} ausgewählt</span>
            <button type="button" wire:click="bulkEdit" class="ml-auto rounded-lg bg-fw-navy px-3 py-1.5 text-sm font-semibold text-white hover:opacity-90">Gemeinsam ändern</button>
        @else
            <span class="text-gray-500">Häkchen setzen, um mehrere Termine auf einmal zu ändern, abzusagen oder zu löschen.</span>
        @endif
    </div>
@endif
