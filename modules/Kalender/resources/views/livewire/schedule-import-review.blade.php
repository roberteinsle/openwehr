@php
    $input = 'w-full rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-fw-red focus:ring-fw-red';
    $draft = $import->isDraft();
    $badge = [
        'new' => 'bg-green-50 text-green-800', 'created' => 'bg-green-50 text-green-800', 'exists' => 'bg-gray-100 text-gray-700',
        'duplicate' => 'bg-gray-100 text-gray-700', 'removed' => 'bg-gray-100 text-gray-700', 'past' => 'bg-amber-50 text-amber-800',
        'kept' => 'bg-amber-50 text-amber-800', 'error' => 'bg-red-50 text-red-700', 'failed' => 'bg-red-50 text-red-700',
    ];
@endphp
<div class="max-w-6xl mx-auto space-y-6">
    <div>
        <a href="{{ route('kalender.import') }}" class="inline-flex items-center gap-1 rounded-lg py-1.5 pr-2 text-sm font-medium text-fw-navy hover:text-fw-red">← Importe</a>
        <h1 class="text-xl font-bold text-gray-900 mt-1 break-all">{{ $import->filename }}</h1>
        <p class="text-sm text-gray-500">{{ $import->statusLabel() }}@if($import->applied_at) am {{ $import->applied_at->setTimezone('Europe/Berlin')->format('d.m.Y H:i') }}@endif</p>
    </div>

    @if($flash)<p class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">{{ $flash }}</p>@endif
    @error('import')<p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</p>@enderror

    @foreach($import->sheets ?? [] as $sheet)
        @if($sheet['note'] ?? null)<p class="text-sm text-amber-800">Blatt „{{ $sheet['name'] }}“: {{ $sheet['note'] }}</p>@endif
    @endforeach

    @if($withoutAudience > 0)
        <div class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-900 space-y-2">
            <p class="font-semibold">{{ $withoutAudience }} Termine dieses Imports haben keine Zielgruppe – alle Kameraden sehen sie, auch die Jugendfeuerwehr.</p>
            <p>In der Liste unten die Termine auswählen (einzeln oder „Alle auswählen“), Zielgruppe anhaken und setzen – je Termin verschieden, wie im Plan. Es wird niemand benachrichtigt. Übungsdienste sind davon nicht betroffen, ihre Zielgruppe steht im Übungsdienstplaner.</p>
            <button type="button" wire:click="$set('filter', 'audience')" class="rounded-lg bg-fw-red px-3 py-1.5 font-semibold text-white">Nur Termine ohne Zielgruppe zeigen</button>
        </div>
    @endif

    @if($draft)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <p class="font-semibold">Noch ist nichts angelegt.</p>
            <p>Prüfe die Zuordnung und die Zeilen. „Übernehmen“ legt die angehakten Zeilen an – ohne Mail, Glocke oder Push. Übungsdienste bleiben „noch nicht angekündigt“, bis du sie im Übungsdienstplaner gesammelt ankündigst.</p>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 space-y-2">
                <h2 class="text-sm font-semibold text-gray-900">Was wird daraus?</h2>
                <p class="text-xs text-gray-500">Je Dienst-Name: Übungsdienst oder Kalender-Termin mit Terminart. Einzelne Zeilen lassen sich unten abweichend festlegen.</p>
                @foreach($titleMap as $norm => $entry)
                    <label class="block text-sm text-gray-700" wire:key="tm-{{ md5($norm) }}">{{ $entry['label'] }} <span class="text-xs text-gray-400">({{ $entry['count'] }}×)</span>
                        <select wire:change="setTitleTarget(@js($norm), $event.target.value)" class="mt-1 {{ $input }}">
                            @foreach($targets as $value => $text)<option value="{{ $value }}" @selected($entry['target'] === $value)>{{ $text }}</option>@endforeach
                        </select>
                    </label>
                @endforeach
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 space-y-2">
                <h2 class="text-sm font-semibold text-gray-900">Teilnehmer → Zielgruppe</h2>
                <p class="text-xs text-gray-500">Für wen sind die Termine? Ohne Zielgruppe wird eine Zeile nicht übernommen – „Alle Kameraden“ nur wählen, wenn wirklich die ganze Wehr gemeint ist (auch die Jugendfeuerwehr sieht sie dann).</p>
                @forelse($audienceMap as $norm => $entry)
                    @php($chosen = $entry['chosen'] === [\Modules\Kalender\src\Services\ScheduleImportService::ALL] ? 'Alle Kameraden' : collect($audienceOptions)->collapse()->only($entry['chosen'])->implode(', '))
                    <details class="rounded-lg border {{ $chosen === '' ? 'border-red-300 bg-red-50' : 'border-gray-200' }} px-3 py-2 text-sm" wire:key="am-{{ md5($norm) }}" @if($chosen === '') open @endif>
                        <summary class="cursor-pointer text-gray-800">{{ $norm === '' ? 'Zeilen ohne Teilnehmer-Angabe' : $entry['label'] }}
                            <span class="text-xs {{ $chosen === '' ? 'font-semibold text-red-700' : 'text-gray-500' }}">→ {{ $chosen !== '' ? $chosen : 'noch keine Zielgruppe' }}</span>
                        </summary>
                        <div class="mt-2 space-y-2">
                            <label class="flex items-center gap-2"><input type="checkbox" @checked($entry['chosen'] === [\Modules\Kalender\src\Services\ScheduleImportService::ALL]) wire:click="toggleAudience(@js($norm), @js(\Modules\Kalender\src\Services\ScheduleImportService::ALL))" class="rounded border-gray-300 text-fw-red"> Alle Kameraden (ganze Wehr)</label>
                            @foreach($audienceOptions as $groupLabel => $choices)
                                @if($choices)
                                    <p class="text-xs font-medium text-gray-500">{{ $groupLabel }}</p>
                                    @foreach($choices as $value => $name)
                                        <label class="flex items-center gap-2"><input type="checkbox" @checked(in_array($value, $entry['chosen'], true)) wire:click="toggleAudience(@js($norm), @js($value))" class="rounded border-gray-300 text-fw-red"> {{ $name }}</label>
                                    @endforeach
                                @endif
                            @endforeach
                        </div>
                    </details>
                @empty
                    <p class="text-sm text-gray-500">Keine Zeilen.</p>
                @endforelse
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 space-y-2">
                <h2 class="text-sm font-semibold text-gray-900">Anzug → Kleidung</h2>
                @forelse($dressMap as $norm => $entry)
                    <details class="rounded-lg border border-gray-200 px-3 py-2 text-sm" wire:key="dm-{{ md5($norm) }}">
                        <summary class="cursor-pointer text-gray-800">{{ $entry['label'] }}
                            <span class="text-xs text-gray-500">→ {{ $dressOptions->only($entry['chosen'])->implode(', ') ?: 'keine Angabe' }}</span>
                        </summary>
                        <div class="mt-2 space-y-1">
                            @forelse($dressOptions as $id => $name)
                                <label class="flex items-center gap-2"><input type="checkbox" @checked(in_array((int) $id, $entry['chosen'], true)) wire:click="toggleDress(@js($norm), {{ (int) $id }})" class="rounded border-gray-300 text-fw-red"> {{ $name }}</label>
                            @empty
                                <p class="text-xs text-gray-500">Noch keine Kleidung angelegt (Kalender → Orte &amp; Kleidung).</p>
                            @endforelse
                        </div>
                    </details>
                @empty
                    <p class="text-sm text-gray-500">Keine Spalte „Anzug“.</p>
                @endforelse
            </div>
        </div>
    @endif

    <div class="flex flex-wrap items-center gap-2 text-sm">
        @foreach(['all' => 'Alle ('.$counts->sum().')', 'include' => 'Angehakt', 'problems' => 'Mit Hinweis', 'audience' => 'Ohne Zielgruppe'] as $key => $text)
            <button type="button" wire:click="$set('filter', '{{ $key }}')" class="rounded-full px-3 py-1 {{ $filter === $key ? 'bg-fw-navy text-white' : 'bg-gray-100 text-gray-700' }}">{{ $text }}</button>
        @endforeach
        @if($draft || $import->status === 'applied')
            <button type="button" wire:click="selectVisible" class="rounded-full border border-fw-navy px-3 py-1 text-fw-navy">Alle in dieser Ansicht auswählen</button>
        @endif
        <span class="text-xs text-gray-500">
            @foreach($counts as $status => $count){{ \Modules\Kalender\src\Models\ScheduleImportRow::STATUSES[$status] ?? $status }}: {{ $count }}@if(! $loop->last) · @endif @endforeach
        </span>
    </div>

    @if($selected !== [])
        <div class="sticky top-2 z-10 rounded-2xl border border-fw-navy/30 bg-white p-4 shadow-md text-sm space-y-2" wire:key="bulk-audience">
            <p class="font-semibold text-gray-900">Zielgruppe für {{ count($selected) }} ausgewählte {{ count($selected) === 1 ? 'Zeile' : 'Zeilen' }}</p>
            <label class="flex items-center gap-2"><input type="checkbox" wire:model.live="bulkAudience" value="{{ \Modules\Kalender\src\Services\ScheduleImportService::ALL }}" class="rounded border-gray-300 text-fw-red"> Alle Kameraden (ganze Wehr)</label>
            @if(! in_array(\Modules\Kalender\src\Services\ScheduleImportService::ALL, $bulkAudience, true))
                @foreach($audienceOptions as $groupLabel => $choices)
                    @if($choices)
                        <p class="text-xs font-medium text-gray-500">{{ $groupLabel }}</p>
                        <div class="grid gap-x-4 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach($choices as $value => $name)
                                <label class="flex items-center gap-2"><input type="checkbox" wire:model="bulkAudience" value="{{ $value }}" class="rounded border-gray-300 text-fw-red"> {{ $name }}</label>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            @endif
            <div class="flex flex-wrap items-center gap-3 pt-1">
                <button type="button" wire:click="setAudience" class="rounded-lg bg-fw-red px-3 py-1.5 font-semibold text-white">Zielgruppe setzen</button>
                @if($draft)<button type="button" wire:click="setAudience(true)" class="text-gray-600 underline">Wieder nach Spalte „Teilnehmer“</button>@endif
                <button type="button" wire:click="clearSelection" class="text-gray-600 underline">Auswahl aufheben</button>
                @unless($draft)<span class="text-xs text-gray-500">Gilt sofort für die Termine im Kalender, ohne Benachrichtigung.</span>@endunless
            </div>
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500">
                <tr>
                    <th class="px-3 py-2">Ausw.</th><th class="px-3 py-2">Übern.</th><th class="px-3 py-2">Datum</th><th class="px-3 py-2">Zeit</th><th class="px-3 py-2">Dienst / Termin</th>
                    <th class="px-3 py-2">Zielgruppe</th><th class="px-3 py-2">Wird zu</th><th class="px-3 py-2">Status</th><th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($rows as $row)
                    @php($rowTarget = $targetOf($row))
                    <tr wire:key="row-{{ $row->id }}" class="{{ $row->include ? '' : 'text-gray-400' }} {{ in_array($row->id, array_map('intval', $selected), true) ? 'bg-blue-50' : '' }} align-top">
                        <td class="px-3 py-2">
                            @if($draft || array_key_exists($row->id, $audienceLabel))
                                <input type="checkbox" wire:model.live="selected" value="{{ $row->id }}" class="rounded border-gray-300 text-fw-navy" aria-label="Zeile auswählen">
                            @endif
                        </td>
                        <td class="px-3 py-2">
                            <input type="checkbox" @checked($row->include) @disabled(! $draft || in_array($row->status, ['error', 'duplicate'], true))
                                wire:click="toggle({{ $row->id }}, {{ $row->include ? 'false' : 'true' }})" class="rounded border-gray-300 text-fw-red" aria-label="Zeile übernehmen">
                        </td>
                        @if($editing === $row->id)
                            <td class="px-3 py-2" colspan="6">
                                <div class="grid gap-2 sm:grid-cols-6">
                                    <label class="text-xs text-gray-600">Datum<input type="date" wire:model="edit.date" class="mt-1 {{ $input }}"></label>
                                    <label class="text-xs text-gray-600">Bis (mehrtägig)<input type="date" wire:model="edit.end_date" class="mt-1 {{ $input }}"></label>
                                    <label class="text-xs text-gray-600">Beginn<input type="time" wire:model="edit.start" class="mt-1 {{ $input }}"></label>
                                    <label class="text-xs text-gray-600">Ende<input type="time" wire:model="edit.end" class="mt-1 {{ $input }}"></label>
                                    <label class="text-xs text-gray-600 sm:col-span-3">Titel<input type="text" wire:model="edit.title" maxlength="150" class="mt-1 {{ $input }}"></label>
                                    <label class="text-xs text-gray-600 sm:col-span-3">Ort<input type="text" wire:model="edit.location" maxlength="255" class="mt-1 {{ $input }}"></label>
                                    <label class="text-xs text-gray-600 sm:col-span-3">Wird zu
                                        <select wire:model="edit.target" class="mt-1 {{ $input }}">
                                            <option value="">wie der Dienst-Name</option>
                                            @foreach($targets as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                                        </select>
                                    </label>
                                </div>
                                @foreach(['date', 'end_date', 'start', 'end', 'title', 'location', 'target'] as $field)@error('edit.'.$field)<p class="text-xs text-red-600">{{ $message }}</p>@enderror @endforeach
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <button type="button" wire:click="saveEdit" class="text-fw-navy underline">Speichern</button>
                                <button type="button" wire:click="cancelEdit" class="ml-2 text-gray-600 underline">Abbrechen</button>
                            </td>
                        @else
                            <td class="px-3 py-2 whitespace-nowrap">{{ $row->dateLabel() }}</td>
                            <td class="px-3 py-2 whitespace-nowrap">{{ $row->timeLabel() }}</td>
                            <td class="px-3 py-2">
                                <span class="font-medium {{ $row->include ? 'text-gray-900' : '' }}">{{ $row->title ?? '–' }}</span>
                                @if($row->details)<span class="block text-xs text-gray-600 whitespace-pre-line">{{ $row->details }}</span>@endif
                                <span class="block text-xs text-gray-500">{{ collect([$row->location, $row->audience, $row->dress, $row->organizer ? 'Ausführend: '.$row->organizer : null])->filter()->implode(' · ') }}</span>
                                @if($row->sheet)<span class="block text-xs text-gray-400">{{ $row->sheet }}, Zeile {{ $row->line }}</span>@endif
                            </td>
                            <td class="px-3 py-2 min-w-[9rem] text-xs">
                                @php($chosenAudience = $audienceLabel[$row->id] ?? null)
                                @if($chosenAudience)
                                    <span class="text-gray-800">{{ $chosenAudience['text'] }}</span>@if($chosenAudience['own'])<span class="block text-gray-400">für diese Zeile</span>@endif
                                @elseif($draft || array_key_exists($row->id, $audienceLabel))
                                    <span class="font-semibold text-red-700">fehlt</span>
                                @else
                                    <span class="text-gray-400">–</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 min-w-[13rem]">
                                @if($draft)
                                    <select wire:change="setRowTarget({{ $row->id }}, $event.target.value)" class="{{ $input }} {{ $row->target ? 'border-fw-navy' : '' }}" aria-label="Wird zu">
                                        @foreach($targets as $value => $text)<option value="{{ $value }}" @selected($rowTarget === $value)>{{ $text }}</option>@endforeach
                                    </select>
                                @else
                                    {{ $targets[$rowTarget] ?? $rowTarget }}
                                @endif
                            </td>
                            <td class="px-3 py-2">
                                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $badge[$row->status] ?? 'bg-gray-100 text-gray-700' }}">{{ \Modules\Kalender\src\Models\ScheduleImportRow::STATUSES[$row->status] ?? $row->status }}</span>
                                @if($row->note)<span class="block text-xs text-gray-500">{{ $row->note }}</span>@endif
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                @if($draft)<button type="button" wire:click="startEdit({{ $row->id }})" class="text-fw-navy underline">Bearbeiten</button>@endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-3 py-4 text-gray-500">Keine Zeilen in dieser Ansicht.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($draft)
        <div class="flex flex-wrap items-center gap-3">
            <button type="button" wire:click="apply" @disabled($included === 0)
                wire:confirm="{{ $included }} Zeilen übernehmen?\nEs geht keine Mail und keine Push-Nachricht raus." data-confirm-button="Zeilen übernehmen"
                class="inline-flex items-center rounded-lg bg-fw-red px-4 py-2 text-sm font-semibold text-white hover:bg-fw-red-dark disabled:opacity-50">{{ $included }} Zeilen übernehmen (ohne Benachrichtigung)</button>
            <button type="button" wire:click="discard" wire:confirm="Entwurf verwerfen?\nEs wurde noch nichts angelegt, nur deine Zuordnungen in diesem Entwurf gehen verloren." data-confirm-button="Entwurf verwerfen" data-confirm-danger class="text-sm text-red-600 underline">Entwurf verwerfen</button>
        </div>
    @elseif($import->status === 'applied')
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 space-y-2 text-sm text-gray-700">
            <p>Die Termine stehen im Kalender. Niemand wurde benachrichtigt.</p>
            @foreach($links as $key => $url)
                <p><a href="{{ $url }}" class="text-fw-navy underline">Zum {{ $targets['target:'.$key] ?? $key }}</a> – dort die neuen Dienste prüfen und gesammelt ankündigen.</p>
            @endforeach
            <button type="button" wire:click="undo" wire:confirm="Import rückgängig machen?\nEntfernt werden nur Termine, die noch nicht begonnen haben und an denen niemand etwas geändert hat." data-confirm-button="Import rückgängig machen" data-confirm-danger class="text-sm text-red-600 underline">Import rückgängig machen</button>
        </div>
    @endif
</div>
