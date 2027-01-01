@php($input = 'mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-base sm:text-sm focus:border-fw-red focus:ring-fw-red')
<div class="mx-auto max-w-xl space-y-4">
    <div>
        <a href="{{ route('uebungsdienste.index') }}" class="inline-flex items-center gap-1 rounded-lg py-1.5 pr-2 text-sm font-medium text-fw-navy hover:text-fw-red">← Übungsdienstplaner</a>
        <h1 class="mt-1 text-xl font-bold text-gray-900">{{ $service ? 'Dienst am '.$service->dateLabel().' ändern' : 'Übungsdienst anlegen' }}</h1>
        <p class="text-sm text-gray-500">{{ $service ? 'Datum, Zeit, Ort, Kleidung, Teilnehmer und Fahrzeuge. Thema und Verantwortliche stehen direkt im Plan.' : 'Einzeln oder als Serie, z. B. alle zwei Wochen bis Jahresende. Thema und Verantwortliche danach direkt im Plan eintragen.' }}</p>
    </div>

    @error('plan')<p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror

    <form wire:submit="save" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 space-y-4">
        @unless($service)
            <div class="grid grid-cols-2 gap-2 rounded-lg bg-gray-100 p-1 text-sm font-semibold">
                <button type="button" wire:click="$set('series', false)" class="rounded-md py-2 {{ $series ? 'text-gray-600' : 'bg-white shadow-sm text-gray-900' }}">Einzelner Dienst</button>
                <button type="button" wire:click="$set('series', true)" class="rounded-md py-2 {{ $series ? 'bg-white shadow-sm text-gray-900' : 'text-gray-600' }}">Serie</button>
            </div>
        @endunless

        @if(count($owners) > 1)
            <label class="block text-sm font-medium text-gray-700">Du planst für
                <select wire:model.live="ownerGroupId" class="{{ $input }}">@foreach($owners as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                <span class="mt-1 block text-xs font-normal text-gray-500">Dienste für @term('abteilungen') sehen im Plan nur deren Mitglieder und ihre Planer; „Für wen?“ unten folgt der Auswahl und lässt sich anpassen.</span>
            </label>
        @elseif(count($owners) === 1)
            <p class="text-sm text-gray-700">Du planst für <strong>{{ reset($owners) }}</strong>.</p>
        @endif

        <label class="block text-sm font-medium text-gray-700">{{ $series ? 'Erster Dienst' : 'Datum' }}
            <input type="date" wire:model="date" required class="{{ $input }}">
        </label>

        @if($series && ! $service)
            <div class="grid grid-cols-2 gap-3">
                <label class="block text-sm font-medium text-gray-700">Alle … Wochen
                    <input type="number" min="1" max="8" wire:model="every" class="{{ $input }}">
                </label>
                <label class="block text-sm font-medium text-gray-700">Letzter Dienst
                    <input type="date" wire:model="until" required class="{{ $input }}">
                </label>
            </div>
        @endif

        <div class="grid grid-cols-2 gap-3">
            <label class="block text-sm font-medium text-gray-700">Beginn
                <input type="time" wire:model="time" class="{{ $input }}">
            </label>
            <label class="block text-sm font-medium text-gray-700">Ende
                <input type="time" wire:model="endTime" class="{{ $input }}">
            </label>
        </div>

        @include('partials.place-dress-fields', ['input' => $input, 'places' => $places, 'dressCodes' => $dressCodes, 'placeId' => $placeId, 'manageUrl' => route('uebungsdienste.places')])

        <div class="space-y-2">
            <p class="text-sm font-medium text-gray-700">Für wen? <span class="font-normal text-gray-500">(leer = alle Kameraden)</span></p>
            @if($groups->isNotEmpty())
                <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-700">
                    @foreach($groups as $id => $name)<label class="flex items-center gap-2"><input type="checkbox" value="{{ $id }}" wire:model="groupIds" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> {{ $name }}</label>@endforeach
                </div>
            @endif
            @if($functions->isNotEmpty())
                <details class="text-sm text-gray-700" @if($functionIds !== []) open @endif><summary class="cursor-pointer text-gray-600">Funktionen (schließen Unterfunktionen ein)</summary>
                    <div class="mt-2">@include('partials.function-picker', ['model' => 'functionIds'])</div>
                </details>
            @endif
            <details class="text-sm text-gray-700" @if($userIds !== []) open @endif><summary class="cursor-pointer text-gray-600">Einzelne Kameraden (z. B. Wettkampfgruppe)</summary>
                <div class="mt-2">@include('partials.people-picker', ['model' => 'userIds', 'people' => $people, 'name' => 'Einzelne Kameraden'])</div>
            </details>
            @include('partials.qualification-fields', ['model' => 'qualifications', 'selected' => $qualifications])
        </div>

        <label class="block text-sm font-medium text-gray-700">Ausführend <span class="font-normal text-gray-500">(optional, z. B. Vorstand, Wehrführung, Jugendwart – steht im Dienstplan)</span>
            <input type="text" wire:model="organizer" maxlength="100" class="{{ $input }}">
        </label>

        <div class="space-y-2 rounded-lg border border-amber-100 bg-amber-50/40 p-3">
            <label class="block text-sm font-medium text-gray-700">Hinweise für Teilnehmer <span class="font-normal text-gray-500">(optional, z. B. Regeln des Wettkampfs, was mitzubringen ist)</span>
                <textarea wire:model="hints" rows="4" maxlength="{{ \Modules\Uebungsdienste\src\Services\ServicePlan::HINTS_MAX }}" class="{{ $input }}"></textarea>
                <span class="mt-1 block text-xs font-normal text-gray-500">Für die Teilnehmer gedacht: steht beim Termin im Kalender, in der Mail zum Dienst und im Eltern-Bereich. **fett**, Listen mit „- “ und Links gehen. Thema und Verantwortliche bleiben intern.</span>
            </label>
            @error('hints')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            @if($series && ! $service)
                <p class="text-xs text-gray-500">Dateien hängst du danach beim einzelnen Dienst an („Ändern“) – der Text gilt für alle Dienste der Serie.</p>
            @else
                <div class="space-y-1">
                    <p class="text-sm font-medium text-gray-700">Dateien <span class="font-normal text-gray-500">(PDF, Bilder, Office; je bis 10 MB)</span></p>
                    @foreach($files as $f)
                        <p class="text-xs text-gray-600" wire:key="f-{{ $f->id }}">📎 <a href="{{ route('uebungsdienste.file', $f) }}" target="_blank" rel="noopener" class="underline">{{ $f->filename }}</a> {{ $f->sizeLabel() }}
                            <button type="button" wire:click="removeFile({{ $f->id }})" wire:confirm="Datei entfernen?\nDie Teilnehmer sehen sie dann nicht mehr." data-confirm-button="Datei entfernen" data-confirm-danger class="text-red-600 underline">entfernen</button></p>
                    @endforeach
                    <input type="file" wire:model="uploads" multiple class="text-sm">
                    <span wire:loading wire:target="uploads" class="text-sm text-gray-500">Wird hochgeladen …</span>
                    @error('uploads')<p class="text-sm text-red-600">{{ $message }}</p>@enderror @error('uploads.*')<p class="text-sm text-red-600">{{ $message }}</p>@enderror @error('files')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            @endif
        </div>

        @if($inCalendar)
            <div class="space-y-2 rounded-lg border border-gray-100 p-3">
                <label class="flex items-center gap-2 text-sm font-medium text-gray-700"><input type="checkbox" wire:model.live="rsvp" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> Rückmeldung erwünscht (zusagen, absagen, vielleicht)</label>
                @if($rsvp)
                    <label class="block text-sm text-gray-700">Frist: Rückmeldung bis
                        <span class="flex items-center gap-2"><input type="number" min="0" max="60" wire:model="rsvpDays" class="{{ $input }} w-24"> Tage vorher <span class="text-xs text-gray-500">(leer = bis zum Beginn)</span></span>
                    </label>
                    <p class="text-xs text-gray-500">Die Kameraden antworten im Kalender und können ihre Antwort bis zum Beginn ändern. Die Verantwortlichen des Dienstes sind automatisch zugesagt.</p>
                @endif
                <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="notify" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> {{ $service ? 'Änderung von Zeit oder Ort an die Kameraden per E-Mail schicken' : 'Kameraden per E-Mail informieren (bei einer Serie eine Mail für alle Dienste)' }}</label>
                @unless($service)<p class="text-xs text-gray-500">Ohne Haken bleibt der Dienst „noch nicht angekündigt“: Im Plan kündigst du alle neuen Dienste später mit einer Nachricht an – sofort oder zu einem gewählten Zeitpunkt.</p>@endunless
            </div>
        @endif

        @if($vehicles->isNotEmpty())
            <div class="space-y-1">
                <p class="text-sm font-medium text-gray-700">Fahrzeuge mitbuchen <span class="font-normal text-gray-500">(30 Minuten vor Beginn bis 30 Minuten nach Ende)</span></p>
                <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-700">
                    @foreach($vehicles as $id => $name)<label class="flex items-center gap-2"><input type="checkbox" value="{{ $id }}" wire:model="vehicleIds" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> {{ $name }}</label>@endforeach
                </div>
                <p class="text-xs text-gray-500">Die Buchung steht in der Fahrzeugbuchung auf deinen Namen. Ist ein Fahrzeug schon belegt oder in der Werkstatt, wird es nicht gebucht – du bekommst einen Hinweis. Ändern verschiebt die Buchungen, Löschen gibt sie frei.</p>
            </div>
        @endif

        @if($inCalendar)
            <p class="rounded-lg bg-blue-50 px-3 py-2 text-xs text-blue-900">Der Dienst erscheint als „Übungsdienst“ im Kalender der gewählten Kameraden – mit Zeit, Ort und Kleidung, <strong>ohne Thema und Verantwortliche</strong>.</p>
        @endif

        <div class="flex flex-wrap items-center gap-3 pt-2">
            <button type="submit" wire:loading.attr="disabled" wire:target="save,uploads" class="inline-flex items-center rounded-lg bg-fw-red px-4 py-2.5 text-sm font-semibold text-white hover:bg-fw-red-dark disabled:opacity-50">{{ $service ? 'Speichern' : 'Anlegen' }}</button>
            <a href="{{ route('uebungsdienste.index') }}" class="text-sm text-gray-500 underline">Abbrechen</a>
            @if($service)
                <button type="button" wire:click="delete" wire:confirm="Dienst löschen?\nDer Dienst am {{ $service->dateLabel() }} verschwindet mit seinem Termin im Kalender und den gebuchten Fahrzeugen." data-confirm-button="Dienst löschen" data-confirm-danger class="ml-auto text-sm text-red-600 underline">Dienst löschen</button>
            @endif
        </div>
    </form>
</div>
