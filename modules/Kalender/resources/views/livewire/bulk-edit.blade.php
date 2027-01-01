@php
    $input = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-fw-red focus:ring-fw-red';
    $box = 'rounded border-gray-300 text-fw-red focus:ring-fw-red';
    $weekdays = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    $shownDiffers = array_values(array_intersect(array_keys($fields), $differs));
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold text-gray-900">{{ $events->count() === 1 ? '1 Termin' : $events->count().' Termine' }} gemeinsam ändern</h1>
        <a href="{{ $back }}" class="inline-flex items-center text-sm font-semibold text-fw-navy hover:underline">‹ Zurück zum Kalender</a>
    </div>

    @if($done)
        <p class="rounded-lg bg-green-50 px-4 py-2 text-sm text-green-800">{{ $done }}</p>
    @endif

    @if($events->isEmpty())
        <p class="rounded-2xl border border-gray-100 bg-white p-4 text-sm text-gray-500 shadow-sm">Keine Termine ausgewählt. Wähle sie im Kalender in der Ansicht „Liste“ mit den Häkchen aus.</p>
    @else
        {{-- The chosen Termine, with every field that differs between them --}}
        <section class="overflow-x-auto rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
            <h2 class="mb-2 text-sm font-semibold text-gray-900">Ausgewählte Termine</h2>
            @if($shownDiffers !== [])
                <p class="mb-2 text-xs text-gray-500">Die Spalten zeigen die Felder, die bei den Terminen unterschiedlich sind.</p>
            @else
                <p class="mb-2 text-xs text-gray-500">Alle Felder sind bei diesen Terminen gleich.</p>
            @endif
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-left text-xs text-gray-500">
                        <th class="py-1 pr-4 font-medium">Datum</th>
                        @unless(in_array('title', $shownDiffers, true))<th class="py-1 pr-4 font-medium">Titel</th>@endunless
                        @foreach($shownDiffers as $key)<th class="py-1 pr-4 font-medium text-amber-800">{{ $fields[$key] }}</th>@endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($events as $event)
                        @php($start = $event->starts_at->copy()->setTimezone('Europe/Berlin'))
                        <tr wire:key="row-{{ $event->id }}">
                            <td class="whitespace-nowrap py-1 pr-4 text-gray-700">{{ $weekdays[$start->dayOfWeekIso - 1] }}, {{ $start->format('d.m.Y') }}@unless($event->all_day) {{ $start->format('H:i') }}@endunless</td>
                            @unless(in_array('title', $shownDiffers, true))<td class="py-1 pr-4 text-gray-900 {{ $event->isCancelled() ? 'line-through text-gray-500' : '' }}">{{ $event->title }}</td>@endunless
                            @foreach($shownDiffers as $key)<td class="py-1 pr-4 text-gray-900">{{ $labels[$key][$event->id] }}</td>@endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <form wire:submit="save" class="space-y-4 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
            <p class="text-sm text-gray-600">Hake an, was du ändern willst. Nur diese Felder bekommen bei allen ausgewählten Terminen den neuen Wert; Datum, Uhrzeit und alles andere bleiben, wie sie sind.</p>
            @error('change')<p class="text-sm text-red-600">{{ $message }}</p>@enderror

            @foreach($fields as $key => $label)
                <div wire:key="field-{{ $key }}" class="rounded-lg border {{ ($change[$key] ?? false) ? 'border-fw-red/40 bg-red-50/30' : 'border-gray-100' }} p-3">
                    <label class="flex flex-wrap items-center gap-2 text-sm font-medium text-gray-800">
                        <input type="checkbox" wire:model.live="change.{{ $key }}" class="{{ $box }}"> {{ $label }} ändern
                        @if(in_array($key, $differs, true))
                            <span class="rounded bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-800">unterschiedlich</span>
                        @else
                            <span class="text-xs font-normal text-gray-500">bei allen: {{ $labels[$key][$events->first()->id] }}</span>
                        @endif
                    </label>
                    @if(in_array($key, $differs, true) && ! ($change[$key] ?? false))
                        <p class="mt-1 text-xs text-gray-500">Bisher: {{ collect($labels[$key])->countBy()->map(fn ($n, $v) => $v.' ('.$n.'×)')->implode(' · ') }}</p>
                    @endif

                    @if($change[$key] ?? false)
                        <div class="mt-2">
                            @switch($key)
                                @case('title')
                                    <input type="text" wire:model="title" maxlength="150" class="{{ $input }}">
                                    @error('title')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                    @break
                                @case('type')
                                    <select wire:model="type" class="{{ $input }}"><option value="">– wählen –</option>@foreach($types as $value => $name)<option value="{{ $value }}">{{ $name }}</option>@endforeach</select>
                                    @error('type')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                    @break
                                @case('place')
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <label class="block text-sm text-gray-700">Ort<select wire:model.live="placeId" class="mt-1 w-full {{ $input }}"><option value="">– frei eingeben –</option>@foreach($places as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                                        <label class="block text-sm text-gray-700">Ort (frei)<input type="text" wire:model="location" maxlength="150" placeholder="z. B. Gerätehaus" class="mt-1 w-full {{ $input }}"></label>
                                    </div>
                                    @break
                                @case('organizer')
                                    <label class="block text-sm text-gray-700">Ausführend (leer = ohne)<input type="text" wire:model="organizer" maxlength="100" class="mt-1 {{ $input }}"></label>
                                    @break
                                @case('dress_code_ids')
                                    <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-700">
                                        @forelse($dressCodes as $id => $name)
                                            <label class="flex items-center gap-2"><input type="checkbox" value="{{ $id }}" wire:model="dressCodeIds" class="{{ $box }}"> {{ $name }}</label>
                                        @empty
                                            <span class="text-gray-500">Noch keine Kleidung angelegt.</span>
                                        @endforelse
                                    </div>
                                    @break
                                @case('groups')
                                    <div class="flex flex-wrap gap-x-4 gap-y-1">
                                        @foreach($groups as $id => $name)<label class="inline-flex items-center gap-1.5 text-sm text-gray-700"><input type="checkbox" value="{{ $id }}" wire:model="groupIds" class="{{ $box }}"> {{ $name }}</label>@endforeach
                                    </div>
                                    <p class="mt-1 text-xs text-gray-500">Ersetzt die Abteilungen der Termine; keine angehakt = für die ganze Wehr (sofern keine Funktion gewählt ist).</p>
                                    @break
                                @case('functions')
                                    <div class="flex flex-wrap gap-x-4 gap-y-1">
                                        @foreach($functions as $id => $name)<label class="inline-flex items-center gap-1.5 text-sm text-gray-700"><input type="checkbox" value="{{ $id }}" wire:model="functionIds" class="{{ $box }}"> {{ $name }}</label>@endforeach
                                    </div>
                                    <p class="mt-1 text-xs text-gray-500">Ersetzt die Funktionen der Termine; eine Funktion umfasst ihre Unterfunktionen.</p>
                                    @break
                                @case('qualifications')
                                    <div class="flex flex-wrap gap-x-4 gap-y-1">
                                        @forelse($qualificationCodes as $code)
                                            <label class="inline-flex items-center gap-1.5 text-sm text-gray-700" wire:key="q-{{ $code }}"><input type="checkbox" value="{{ $code }}" wire:model="qualifications" class="{{ $box }}"> {{ $code }}</label>
                                        @empty
                                            <span class="text-sm text-gray-500">Zurzeit hat kein Kamerad eine Qualifikation.</span>
                                        @endforelse
                                    </div>
                                    @error('qualifications')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                    @error('qualifications.*')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                    <p class="mt-1 text-xs text-gray-500">Ersetzt „Nur mit Qualifikation“ der Termine: Von den Abteilungen und Funktionen (oder der ganzen Wehr) nur, wer heute mindestens eine der angehakten hat; keine angehakt = ohne Einschränkung. „Anwärter“ kommt aus dem Dienstgrad oder dem Häkchen in den Mitgliedsdaten. Namentlich Eingeladene sind immer dabei.</p>
                                    @break
                                @case('rsvp')
                                    <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="rsvp" class="{{ $box }}"> Rückmeldung erwünscht (zusagen, absagen, vielleicht)</label>
                                    @break
                                @case('is_public')
                                    <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="isPublic" class="{{ $box }}"> Öffentlich – erscheint auch auf der Website der Wehr</label>
                                    @break
                            @endswitch
                        </div>
                    @endif
                </div>
            @endforeach

            <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="notify" class="{{ $box }}"> Änderung an alle der Zielgruppe per E-Mail schicken</label>
            <p class="text-xs text-gray-500">Ohne Häkchen erfahren nur Kameraden mit Zusage oder Vielleicht von einem neuen Ort, wie bei einer einzelnen Änderung.</p>

            <div class="flex flex-wrap items-center gap-3 border-t border-gray-100 pt-4">
                <button type="submit" class="rounded-lg bg-fw-red px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Änderungen übernehmen</button>
                <button type="button" wire:click="cancelAll" wire:confirm="Alle ausgewählten Termine absagen?\nWer zugesagt hat, wird informiert." data-confirm-button="Termine absagen" data-confirm-danger class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Alle absagen</button>
                <button type="button" wire:click="deleteAll" wire:confirm="Alle ausgewählten Termine löschen?\nDie Rückmeldungen gehen verloren und niemand wird informiert." data-confirm-button="Termine löschen" data-confirm-danger class="rounded-lg border border-red-200 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Alle löschen</button>
            </div>
        </form>
    @endif
</div>
