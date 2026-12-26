@php($input = 'rounded-lg border border-gray-300 px-2 py-1.5 text-base sm:text-sm focus:border-fw-red focus:ring-fw-red')
@php($cols = 'md:grid md:grid-cols-[9rem_5.5rem_minmax(0,1fr)_8rem_15rem] md:gap-3 md:items-start')
<div class="space-y-4">
    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-900">Übungsdienstplaner</h1>
            <p class="text-sm text-gray-500">{{ $planner ? 'Dienste anlegen, ändern und löschen, Thema und Verantwortliche eintragen und tauschen.' : ($exchanger ? 'Als Vorstand tauschst du Thema und Verantwortliche zweier Dienste mit „Tauschen“ – die Verantwortlichen werden benachrichtigt.' : 'Thema und Verantwortliche tragen die Übungsdienstplaner ein. Für deinen eigenen Dienst kannst du einen Tausch anfragen – der andere muss zustimmen.') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if(count($groupOptions) > 1 || $group !== '')
                <select wire:model.live="group" aria-label="{{ \App\Support\Terms::word('abteilung') }}" class="{{ $input }} max-w-[16rem] {{ $group !== '' ? 'border-fw-navy font-semibold text-fw-navy' : '' }}">
                    <option value="">Alle {{ \App\Support\Terms::word('abteilungen') }}</option>
                    @foreach($groupOptions as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            @endif
            <a href="{{ route('uebungsdienste.print', array_filter(['jahr' => $year, 'abteilung' => $group])) }}" target="_blank" rel="noopener" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Drucken / PDF</a>
            @if($planner)
                <x-page-action :href="route('uebungsdienste.create')">Übungsdienst anlegen</x-page-action>
            @endif
        </div>
    </div>

    @if($flash)<p class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">{{ $flash }}</p>@endif
    @if($betreuerWithoutGroup)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">Als Betreuer siehst du die Dienste deiner Jugendabteilung. In deinen Mitgliedsdaten steht noch keine – bitte einen Admin, sie bei dir einzutragen.</p>@endif
    @error('plan')<p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror

    {{-- Planners: Dienste created without a notification, announced in one message now or at a chosen time --}}
    @if($pending->isNotEmpty())
        <section class="space-y-3 rounded-2xl border-2 border-sky-300 bg-sky-50 p-4" wire:key="announce">
            <div>
                <p class="text-sm font-semibold text-sky-900">{{ $group !== '' ? $groupOptions[$group].': ' : '' }}{{ $pending->count() === 1 ? '1 Dienst ist noch nicht angekündigt' : $pending->count().' Dienste sind noch nicht angekündigt' }}</p>
                <p class="text-sm text-sky-900">{{ $pending->map(fn ($s) => $s->dateLabel())->implode(', ') }}</p>
                <p class="mt-1 text-sm text-sky-900">Benachrichtigt wird: <strong>{{ implode(', ', $pendingAudience) }}</strong></p>
                @if($pendingShared->isNotEmpty())
                    <p class="text-sm text-sky-900">Auch für andere {{ \App\Support\Terms::word('abteilungen') }}: {{ $pendingShared->map(fn ($s) => $s->dateLabel())->implode(', ') }}. Sie bekommen dazu ebenfalls eine Nachricht.</p>
                @endif
                @if($pendingElsewhere > 0)
                    <p class="text-sm text-sky-900">{{ $pendingElsewhere === 1 ? '1 weiterer Dienst außerhalb des Filters ist' : $pendingElsewhere.' weitere Dienste außerhalb des Filters sind' }} auch noch nicht angekündigt und {{ $pendingElsewhere === 1 ? 'bleibt' : 'bleiben' }} es.</p>
                @endif
                <p class="mt-1 text-xs text-sky-800">Im Kalender stehen sie schon, nur wurde noch niemand benachrichtigt. Jeder Kamerad bekommt eine Nachricht mit allen neuen Diensten seiner Zielgruppe.</p>
            </div>
            @if($planned)
                <p class="flex flex-wrap items-center gap-2 text-sm text-sky-900">
                    @foreach($planned as $send)
                        <span>Geplant: <strong>{{ $send['at']->copy()->timezone('Europe/Berlin')->format('d.m.Y, H:i') }} Uhr</strong> ({{ $send['mail'] ? 'Glocke, Push und E-Mail' : 'nur Glocke und Push' }}{{ $send['count'] < $pending->count() ? ', '.$send['count'].' von '.$pending->count().' Diensten' : '' }})</span>
                    @endforeach
                    <button type="button" wire:click="cancelAnnouncement" class="text-sky-900 underline">Planung aufheben</button>
                </p>
            @endif
            <form wire:submit="announce" class="flex flex-wrap items-end gap-3 text-sm text-gray-800">
                <fieldset class="space-y-1">
                    <legend class="font-medium text-gray-700">Wie?</legend>
                    <label class="flex items-center gap-2"><input type="radio" value="1" wire:model="announceMail" class="border-gray-300 text-fw-red focus:ring-fw-red"> Glocke, Push und E-Mail</label>
                    <label class="flex items-center gap-2"><input type="radio" value="0" wire:model="announceMail" class="border-gray-300 text-fw-red focus:ring-fw-red"> Nur Glocke und Push</label>
                </fieldset>
                <fieldset class="space-y-1">
                    <legend class="font-medium text-gray-700">Wann?</legend>
                    <label class="flex items-center gap-2"><input type="radio" value="now" wire:model.live="announceWhen" class="border-gray-300 text-fw-red focus:ring-fw-red"> Jetzt</label>
                    <label class="flex items-center gap-2"><input type="radio" value="later" wire:model.live="announceWhen" class="border-gray-300 text-fw-red focus:ring-fw-red"> Später:
                        <input type="datetime-local" wire:model="announceAt" @disabled($announceWhen !== 'later') class="{{ $input }}"></label>
                </fieldset>
                <button type="submit" class="rounded-lg bg-fw-red px-4 py-2 font-semibold text-white hover:bg-red-700">{{ $announceWhen === 'later' ? 'Ankündigung planen' : 'Neue Dienste ankündigen' }}{{ $group !== '' ? ' ('.$groupOptions[$group].')' : '' }}</button>
            </form>
        </section>
    @endif

    {{-- Swaps waiting for an answer: everyone sees them, the asked Kamerad answers, the requester can take it back --}}
    @if($swaps->isNotEmpty())
        <section class="space-y-2 rounded-2xl border-2 border-amber-300 bg-amber-50 p-4">
            <p class="text-sm font-semibold text-amber-900">Tausch angefragt</p>
            @foreach($swaps as $swap)
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-amber-900" wire:key="swap-{{ $swap->id }}">
                    <span><strong>{{ $swap->requester->name }}</strong> ({{ $swap->service->dateLabel() }}) ⇄ <strong>{{ $swap->targetUser->name }}</strong> ({{ $swap->targetService->dateLabel() }}) – wartet auf {{ $swap->targetUser->name }}</span>
                    <span class="flex flex-wrap gap-2">
                        @if($swap->target_user_id === auth()->id())
                            <button type="button" wire:click="answerSwap({{ $swap->id }}, true)" class="rounded-lg bg-green-700 px-3 py-1.5 font-semibold text-white hover:bg-green-800">Zustimmen</button>
                            <button type="button" wire:click="answerSwap({{ $swap->id }}, false)" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 font-semibold text-gray-700">Ablehnen</button>
                        @elseif($swap->requester_id === auth()->id())
                            <button type="button" wire:click="withdrawSwap({{ $swap->id }})" class="text-gray-600 underline">Zurückziehen</button>
                        @endif
                    </span>
                </div>
            @endforeach
        </section>
    @endif

    {{-- The next Dienst, always on top --}}
    @if($next)
        <section class="rounded-2xl border-2 border-fw-orange bg-orange-50 p-4">
            <p class="text-xs font-bold uppercase tracking-wide text-fw-orange">Nächster Übungsdienst</p>
            <p class="mt-1 flex flex-wrap gap-1">@include('uebungsdienste::partials.group-badges', ['service' => $next])</p>
            <p class="mt-1 text-lg font-bold text-gray-900">{{ $next->dateLabel() }}{{ $next->starts_at ? ' · '.$next->starts_at.' Uhr' : '' }}</p>
            @if($next->location)<p class="text-sm text-gray-600">{{ $next->location }}</p>@endif
            <p class="mt-2 text-base text-gray-900 whitespace-pre-line">{{ $next->topic ?: 'Thema noch offen' }}</p>
            <p class="mt-1 text-sm text-gray-700"><span class="text-gray-500">Verantwortlich:</span> {{ $next->responsible->isNotEmpty() ? $next->responsible->pluck('name')->implode(', ') : 'noch niemand' }}</p>
        </section>
    @endif

    {{-- Year and past Dienste --}}
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap gap-1 text-sm">
            @foreach($years as $y)
                <button type="button" wire:click="$set('year', {{ $y }})" class="rounded-full px-3 py-1.5 {{ $y === $year ? 'bg-fw-navy text-white' : 'bg-white border border-gray-200 text-gray-700 hover:border-fw-navy' }}">{{ $y }}</button>
            @endforeach
        </div>
        @if($pastCount > 0)
            <button type="button" wire:click="$toggle('showPast')" class="text-sm text-fw-navy underline">{{ $showPast ? 'Vergangene Dienste ausblenden' : 'Vergangene Dienste anzeigen ('.$pastCount.')' }}</button>
        @endif
    </div>

    {{-- The list: cards on phones, a table on wide screens --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm">
        <div class="hidden {{ $cols }} border-b border-gray-100 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-gray-500">
            <span>Datum</span><span>Beginn</span><span>Thema</span><span>Ort</span><span>Verantwortlich</span>
        </div>
        <div class="divide-y divide-gray-100">
            @forelse($services as $service)
                @php($past = $service->date->lt($today))
                <div wire:key="s-{{ $service->id }}" class="px-4 py-3 {{ $cols }} {{ $service->id === $next?->id ? 'bg-orange-50/60' : '' }} {{ $past ? 'opacity-60' : '' }}">
                    <div>
                    <p class="mb-1 flex flex-wrap gap-1">@include('uebungsdienste::partials.group-badges')</p>
                    {{-- Date, time, place: one line on phones, own columns on wide screens --}}
                    <div class="flex items-start justify-between gap-2 md:block">
                        <p class="font-semibold text-gray-900">@if(! $past && $service->isPending() && in_array($service->id, $editable, true))<span class="mr-1 inline-block rounded-full bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-800">noch nicht angekündigt</span>@endif{{ $service->dateLabel() }}<span class="font-normal text-gray-600 md:hidden">{{ $service->timeLabel() ? ' · '.$service->timeLabel() : '' }}{{ $service->location ? ' · '.$service->location : '' }}</span></p>
                        @php($canEdit = in_array($service->id, $editable, true))
                        @if($canEdit)<a href="{{ route('uebungsdienste.edit', $service) }}" class="shrink-0 text-sm text-fw-navy underline md:mt-1 md:inline-block md:text-xs">Ändern</a>@endif
                        @php($extras = array_filter([$service->ownerGroup && count($service->groupIds()) > 1 ? 'Geplant von: '.$service->ownerGroup->name : null, $service->organizer ? 'Ausführend: '.$service->organizer : null,
                            \App\Models\DressCode::names($service->dress_code_ids) ? 'Kleidung: '.implode(', ', \App\Models\DressCode::names($service->dress_code_ids)) : null, $service->showsAudience() && $service->audienceLabel() ? 'Für: '.$service->audienceLabel() : null,
                            $service->vehicles->isNotEmpty() ? 'Fahrzeuge: '.$service->vehicles->map(fn ($v) => ($vehicleNames[$v->vehicle_id] ?? 'Fahrzeug').($v->booking_id ? '' : ' (nicht gebucht)'))->implode(', ') : null]))
                        @if($extras)<p class="text-xs text-gray-500">{{ implode(' · ', $extras) }}</p>@endif
                        @if($service->hints || $service->files->isNotEmpty())
                            <details class="text-xs text-gray-600"><summary class="cursor-pointer">Hinweise für Teilnehmer{{ $service->files->isNotEmpty() ? ' · '.$service->files->count().' '.($service->files->count() === 1 ? 'Datei' : 'Dateien') : '' }}</summary>
                                @if($service->hints)<div class="md mt-1 text-gray-800">{{ \App\Support\Markdown::html($service->hints) }}</div>@endif
                                @foreach($service->files as $file)<p><a href="{{ route('uebungsdienste.file', $file) }}" target="_blank" rel="noopener" class="text-fw-navy underline">📎 {{ $file->filename }}</a></p>@endforeach
                            </details>
                        @endif
                    </div>
                    </div>
                    <p class="hidden md:block text-gray-700">{{ $service->timeLabel() ?? '–' }}</p>
                    <div class="mt-2 md:mt-0">
                        @if($canEdit)
                            <label class="sr-only" for="topic-{{ $service->id }}">Thema</label>
                            <textarea id="topic-{{ $service->id }}" rows="2" wire:change="saveTopic({{ $service->id }}, $event.target.value)" maxlength="1000" placeholder="Thema eintragen …"
                                      class="{{ $input }} w-full resize-y">{{ $service->topic }}</textarea>
                        @else
                            <p class="whitespace-pre-line text-gray-900">{{ $service->topic ?: 'Thema noch offen' }}</p>
                        @endif
                    </div>
                    <p class="hidden md:block text-gray-700">{{ $service->location ?: '–' }}</p>
                    <div class="mt-2 md:mt-0">
                        <p class="mb-1 text-xs text-gray-500 md:hidden">Verantwortlich</p>
                        <div class="flex flex-wrap items-center gap-1.5">
                            @foreach($service->responsible as $person)
                                <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 py-1 pl-2.5 {{ $canEdit ? 'pr-1' : 'pr-2.5' }} text-sm text-gray-800" wire:key="r-{{ $service->id }}-{{ $person->id }}">
                                    {{ $person->name }}
                                    @if($canEdit)<button type="button" wire:click="removeResponsible({{ $service->id }}, {{ $person->id }})" class="inline-flex h-6 w-6 items-center justify-center rounded-full text-gray-500 hover:bg-gray-200 hover:text-red-600" aria-label="{{ $person->name }} entfernen">×</button>@endif
                                </span>
                            @endforeach
                            @if(! $canEdit && $service->responsible->isEmpty())<span class="text-sm text-gray-500">noch niemand</span>@endif
                            @if($canEdit)
                            <select wire:change="addResponsible({{ $service->id }}, $event.target.value)" wire:key="add-{{ $service->id }}-{{ $service->responsible->pluck('id')->implode('-') }}" class="{{ $input }} py-1 max-w-full" aria-label="Verantwortliche hinzufügen">
                                <option value="">+ hinzufügen</option>
                                @foreach($people as $id => $name)
                                    @unless($service->responsible->contains('id', $id))<option value="{{ $id }}">{{ $name }}</option>@endunless
                                @endforeach
                            </select>
                            @endif
                        </div>
                        {{-- Vorstand: swap topic and responsible people with another Dienst at once --}}
                        @if(! $past && $exchanger)
                            <button type="button" wire:click="startSwap({{ $service->id }})" class="mt-1 text-sm text-fw-navy underline">{{ $swapFrom === $service->id ? 'Tauschen abbrechen' : 'Tauschen' }}</button>
                            @if($swapFrom === $service->id)
                                <form wire:submit="exchange" class="mt-2 space-y-2">
                                    <select wire:model="swapWith" class="{{ $input }} w-full" aria-label="Tauschen mit">
                                        <option value="">Thema und Verantwortliche tauschen mit …</option>
                                        @foreach($exchangeOptions as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                    </select>
                                    <p class="text-xs text-gray-500">Datum, Zeit und Ort bleiben. Die Verantwortlichen beider Dienste bekommen eine Nachricht.</p>
                                    <button type="submit" class="rounded-lg bg-fw-navy px-3 py-1.5 text-sm font-semibold text-white">Jetzt tauschen</button>
                                </form>
                            @endif
                        {{-- Own coming Dienst: ask someone else to swap --}}
                        @elseif(! $past && $service->responsible->contains('id', auth()->id()))
                            <button type="button" wire:click="startSwap({{ $service->id }})" class="mt-1 text-sm text-fw-navy underline">{{ $swapFrom === $service->id ? 'Tauschen abbrechen' : 'Tauschen' }}</button>
                            @if($swapFrom === $service->id)
                                <form wire:submit="requestSwap" class="mt-2 space-y-2">
                                    <select wire:model="swapWith" class="{{ $input }} w-full" aria-label="Tauschen mit">
                                        <option value="">Tauschen mit …</option>
                                        @foreach($swapOptions as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                    </select>
                                    <button type="submit" class="rounded-lg bg-fw-navy px-3 py-1.5 text-sm font-semibold text-white">Tausch anfragen</button>
                                </form>
                            @endif
                        @endif
                    </div>
                    {{-- Rückmeldungen to the Dienst's Termin: the counts, a tap opens the names (planners, Vorstand, admins, Betreuer) --}}
                    @if($answers = $responses[$service->id] ?? null)
                        <details class="mt-2 md:col-span-5 md:mt-0 text-sm" wire:ignore.self wire:key="rsvp-{{ $service->id }}">
                            <summary class="cursor-pointer select-none text-fw-navy">Rückmeldungen: {{ count($answers['yes']) }} zugesagt · {{ count($answers['no']) }} abgesagt{{ $answers['maybe'] ? ' · '.count($answers['maybe']).' vielleicht' : '' }} · {{ count($answers['open']) }} offen</summary>
                            <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                @foreach(['yes' => 'Zugesagt', 'no' => 'Abgesagt', 'maybe' => 'Vielleicht'] as $key => $title)
                                    <div>
                                        <p class="font-medium text-gray-700">{{ $title }}</p>
                                        <ul class="text-gray-600">
                                            @forelse($answers[$key] as $row)
                                                <li>{{ $row['name'] }}@if($row['parents']) <span class="text-xs text-gray-500">(Eltern{{ $row['own'] ? ', selbst: '.$row['own'] : '' }})</span>@endif @if($row['comment'])<span class="text-gray-400">– {{ $row['comment'] }}</span>@endif</li>
                                            @empty
                                                <li class="text-gray-400">–</li>
                                            @endforelse
                                        </ul>
                                    </div>
                                @endforeach
                                <div>
                                    <p class="font-medium text-gray-700">Noch keine Antwort</p>
                                    <ul class="text-gray-500">
                                        @forelse($answers['open'] as $name)<li>{{ $name }}</li>@empty<li class="text-gray-400">–</li>@endforelse
                                    </ul>
                                </div>
                            </div>
                        </details>
                    @endif
                </div>
            @empty
                <p class="px-4 py-6 text-sm text-gray-500">
                    @if($group !== '')
                        Für {{ $year }} {{ $pastCount > 0 ? 'stehen keine Dienste mehr an' : 'sind keine Dienste geplant' }}: {{ $groupOptions[$group] }}.
                        <button type="button" wire:click="$set('group', '')" class="text-fw-navy underline">Alle {{ \App\Support\Terms::word('abteilungen') }} anzeigen</button>
                    @elseif($pastCount > 0 && ! $showPast)
                        Für {{ $year }} stehen keine Dienste mehr an.
                    @else
                        Für {{ $year }} sind noch keine Dienste geplant.{{ $planner ? ' Mit „Übungsdienst anlegen“ oben anlegen.' : '' }}
                    @endif
                </p>
            @endforelse
        </div>
    </div>
</div>
