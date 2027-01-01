<div class="max-w-3xl mx-auto space-y-6">
    <div>
        <a href="{{ route('kalender.index') }}" class="inline-flex items-center gap-1 rounded-lg py-1.5 pr-2 text-sm font-medium text-fw-navy hover:text-fw-red">← Kalender</a>
        <h1 class="text-xl font-bold text-gray-900 mt-1">Dienstplan importieren</h1>
        <p class="text-sm text-gray-500">Den Jahresdienstplan aus Excel (.xlsx), Word (.docx, als Tabelle) oder als CSV hochladen, statt jeden Termin abzutippen. Erst wird nur ein Entwurf angelegt: du prüfst jede Zeile, legst fest, was ein Übungsdienst und was ein Kalender-Termin wird, und übernimmst dann. Beim Übernehmen bekommt niemand eine Mail oder Push-Nachricht.</p>
    </div>

    <form wire:submit="importPlan" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 space-y-3">
        <label class="block text-sm text-gray-700">Datei
            <input type="file" wire:model="file" accept=".xlsx,.docx,.csv" class="mt-1 block w-full text-sm text-gray-700 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-semibold">
        </label>
        <span wire:loading wire:target="file" class="text-sm text-gray-500">Wird hochgeladen …</span>
        @error('file')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
        <p class="text-xs text-gray-500">Gebraucht wird eine Überschriftenzeile mit „Datum“ und „Dienst“ (oder „Termin“, „Titel“). Erkannt werden außerdem Zeit, Ort, Anzug, Teilnehmer und Ausführender – egal in welcher Reihenfolge und auf wie vielen Blättern. Hinweise und Kontakte unter der Tabelle werden ignoriert.</p>
        <button type="submit" wire:loading.attr="disabled" class="inline-flex items-center rounded-lg bg-fw-red px-4 py-2 text-sm font-semibold text-white hover:bg-fw-red-dark disabled:opacity-50">Hochladen und prüfen</button>
    </form>

    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm divide-y divide-gray-100">
        @forelse($imports as $item)
            <a href="{{ route('kalender.import.show', $item) }}" wire:key="imp-{{ $item->id }}" class="block p-4 hover:bg-gray-50">
                <p class="font-semibold text-gray-900 break-all">{{ $item->filename }}</p>
                <p class="text-xs text-gray-500">
                    {{ $item->created_at->setTimezone('Europe/Berlin')->format('d.m.Y H:i') }}{{ $item->creator ? ' · '.$item->creator->name : '' }}
                    · {{ $item->rows_count }} Zeilen · {{ $item->statusLabel() }}{{ $item->status !== 'draft' ? ' ('.$item->created_count.')' : '' }}
                </p>
            </a>
        @empty
            <p class="p-4 text-sm text-gray-500">Noch keine Importe.</p>
        @endforelse
    </div>
</div>
