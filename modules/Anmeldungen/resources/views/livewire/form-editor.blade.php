@php($input = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-fw-red focus:ring-fw-red')
@php($card = 'rounded-2xl border border-gray-100 bg-white p-5 shadow-sm space-y-3')
<form wire:submit="save" class="space-y-4">
    <a href="{{ $editingId ? route('anmeldungen.show', $editingId) : route('anmeldungen.index') }}" class="inline-flex items-center gap-1 text-sm text-fw-navy">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
        Zurück
    </a>
    <h1 class="text-xl font-bold text-gray-900">{{ $editingId ? 'Anmeldung bearbeiten' : 'Neue Anmeldung' }}</h1>

    <section class="{{ $card }}">
        <div>
            <label class="block text-sm font-medium text-gray-700" for="an-title">Titel</label>
            <input id="an-title" type="text" wire:model="title" maxlength="150" placeholder="z. B. Jahresabschlussfahrt der Jugendfeuerwehr" class="{{ $input }} mt-1">
            @error('title')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700" for="an-desc">Beschreibung (Markdown, z. B. Ablauf, Kosten, Packliste)</label>
            <textarea id="an-desc" wire:model="description" rows="5" class="{{ $input }} mt-1"></textarea>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div><label class="block text-sm font-medium text-gray-700">Ort</label><input type="text" wire:model="location" maxlength="200" class="{{ $input }} mt-1"></div>
            <div><label class="block text-sm font-medium text-gray-700">Anmeldeschluss</label><input type="datetime-local" wire:model="deadline" class="{{ $input }} mt-1"></div>
            <div><label class="block text-sm font-medium text-gray-700">Beginn</label>
                <div class="mt-1 flex gap-2"><input type="date" wire:model="startsOn" class="{{ $input }}"><input type="time" wire:model="startTime" aria-label="Uhrzeit Beginn (optional)" class="{{ $input }} max-w-32"></div>
                @error('start_time')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="block text-sm font-medium text-gray-700">Ende</label>
                <div class="mt-1 flex gap-2"><input type="date" wire:model="endsOn" class="{{ $input }}"><input type="time" wire:model="endTime" aria-label="Uhrzeit Ende (optional)" class="{{ $input }} max-w-32"></div>
                @error('ends_on')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                @error('end_time')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="block text-sm font-medium text-gray-700">Höchstzahl Teilnehmer (optional)</label><input type="number" min="1" wire:model="maxParticipants" class="{{ $input }} mt-1"></div>
            <div><label class="block text-sm font-medium text-gray-700">Gesundheitsangaben löschen nach (Tage nach dem Ende)</label><input type="number" min="0" max="365" wire:model="purgeDays" class="{{ $input }} mt-1"></div>
            <div class="sm:col-span-2"><label class="block text-sm font-medium text-gray-700" for="an-card-days">Auf der Startseite zeigen ab (Tage vor Beginn)</label><input id="an-card-days" type="number" min="0" max="30" wire:model="cardDays" class="{{ $input }} mt-1 max-w-32">
                <p class="mt-1 text-xs text-gray-500">Angemeldete, ihre Eltern und die Betreuer sehen die Veranstaltung dann bis zum Ende ganz oben auf der Startseite – mit Ablauf, Ort, Zeiten, Betreuern und Dateien.</p></div>
        </div>
        <fieldset>
            <legend class="text-sm font-medium text-gray-700">Für wen? (keine Auswahl = alle mit Zugang)</legend>
            <div class="mt-1 flex flex-wrap gap-4 text-sm text-gray-700">
                @foreach($groups as $id => $name)
                    <label class="flex items-center gap-2"><input type="checkbox" value="{{ $id }}" wire:model="groupIds" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> {{ $name }}</label>
                @endforeach
            </div>
            @if($functions->isNotEmpty())
                <details class="mt-2 text-sm text-gray-700" @if($functionIds !== []) open @endif><summary class="cursor-pointer text-gray-600">Funktionen (schließen Unterfunktionen ein)</summary>
                    <div class="mt-1 flex flex-wrap gap-4">
                        @foreach($functions as $id => $name)<label class="flex items-center gap-2"><input type="checkbox" value="{{ $id }}" wire:model="functionIds" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> {{ $name }}</label>@endforeach
                    </div>
                </details>
            @endif
            <details class="mt-2 text-sm text-gray-700" @if($userIds !== []) open @endif><summary class="cursor-pointer text-gray-600">Einzelne Kameraden</summary>
                <select multiple size="6" wire:model="userIds" class="{{ $input }} mt-1">
                    @foreach($people as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
                <p class="mt-1 text-xs text-gray-500">Mehrere mit Strg/Cmd.</p>
            </details>
            <div class="mt-2">@include('partials.qualification-fields', ['model' => 'qualifications', 'selected' => $qualifications])</div>
        </fieldset>
        <div>
            <label class="block text-sm font-medium text-gray-700" for="an-helpers">Betreuer</label>
            <select id="an-helpers" multiple size="5" wire:model="helperIds" class="{{ $input }} mt-1">
                @foreach($people as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
            <p class="mt-1 text-xs text-gray-500">Wer mitfährt und betreut (mehrere mit Strg/Cmd). Betreuer sehen die Namensliste mit den Feldern „für Betreuer sichtbar“ und die Dateien der Anmeldung; sie stehen getrennt von den Teilnehmern und werden nicht zur Anmeldung aufgefordert.</p>
        </div>
    </section>

    <section class="{{ $card }}">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-semibold text-gray-900">Felder</h2>
            <button type="button" wire:click="useTemplate" wire:confirm="Felder und Erklärungen durch die Vorlage für Fahrt/Zeltlager ersetzen?" class="text-sm text-fw-navy underline">Vorlage Fahrt/Zeltlager</button>
        </div>
        <p class="text-xs text-gray-500">„Gesundheit“ kennzeichnet Gesundheitsdaten (Allergien, Medikamente …): verschlüsselt und nach der Veranstaltung automatisch gelöscht. „Für Betreuer sichtbar“ nimmt das Feld in die Namensliste der Betreuer und in die verschickte Teilnehmerliste auf – Gesundheitsfelder nur, wenn du es dort ausdrücklich ankreuzt.</p>
        @foreach($fields as $i => $field)
            <div class="space-y-2 rounded-xl border border-gray-100 p-3" wire:key="fe-{{ $i }}">
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-[1fr_12rem]">
                    <input type="text" wire:model="fields.{{ $i }}.label" maxlength="200" placeholder="Frage, z. B. Schwimmer" class="{{ $input }}">
                    <select wire:model.live="fields.{{ $i }}.type" class="{{ $input }}">
                        @foreach(\Modules\Anmeldungen\src\Models\Form::TYPES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select>
                </div>
                @if(($field['type'] ?? '') === 'choice')
                    <textarea wire:model="fields.{{ $i }}.options" rows="3" placeholder="Antworten, eine pro Zeile" class="{{ $input }}"></textarea>
                @endif
                <input type="text" wire:model="fields.{{ $i }}.help" maxlength="300" placeholder="Hinweis (optional)" class="{{ $input }}">
                <div class="flex flex-wrap items-center gap-4 text-sm text-gray-700">
                    <label class="flex items-center gap-1.5"><input type="checkbox" wire:model="fields.{{ $i }}.required" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> Pflicht</label>
                    <label class="flex items-center gap-1.5"><input type="checkbox" wire:model="fields.{{ $i }}.health" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> Gesundheit</label>
                    <label class="flex items-center gap-1.5"><input type="checkbox" wire:model="fields.{{ $i }}.helper" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> Für Betreuer sichtbar</label>
                    <span class="ml-auto flex gap-3 text-xs">
                        <button type="button" wire:click="moveField({{ $i }}, -1)" class="underline" aria-label="Nach oben">hoch</button>
                        <button type="button" wire:click="moveField({{ $i }}, 1)" class="underline" aria-label="Nach unten">runter</button>
                        <button type="button" wire:click="removeField({{ $i }})" class="text-red-700 underline">entfernen</button>
                    </span>
                </div>
                @error('fields.'.$i)<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <button type="button" wire:click="addField" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700">Feld hinzufügen</button>
    </section>

    <section class="{{ $card }}">
        <h2 class="text-base font-semibold text-gray-900">Einverständniserklärung</h2>
        <p class="text-xs text-gray-500">Jede Erklärung wird einzeln bestätigt, z. B. Aufsichtspflicht, Verhalten, Gesundheit, Notfall.</p>
        @foreach($consents as $i => $consent)
            <div class="flex items-start gap-2" wire:key="ce-{{ $i }}">
                <textarea wire:model="consents.{{ $i }}.text" rows="2" maxlength="2000" class="{{ $input }}"></textarea>
                <button type="button" wire:click="removeConsent({{ $i }})" class="mt-2 text-xs text-red-700 underline">entfernen</button>
            </div>
        @endforeach
        <button type="button" wire:click="addConsent" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700">Erklärung hinzufügen</button>
    </section>

    <section class="{{ $card }}">
        <h2 class="text-base font-semibold text-gray-900">Unterschrift</h2>
        <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="requireSignature" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> Am Bildschirm unterschreiben</label>
        <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="guardianRequired" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> Kameraden mit Erziehungsberechtigten werden von diesen angemeldet (Eltern-Bereich)</label>
        <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="memberSignature" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> Der Jugendliche unterschreibt zusätzlich</label>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-fw-red px-4 py-2 text-sm font-semibold text-white">Speichern</button>
        @unless($editingId)<span class="text-sm text-gray-500">Gespeichert wird als Entwurf; geöffnet wird auf der nächsten Seite.</span>@endunless
    </div>
</form>
