@php
    $withAudience = \Modules\Kalender\src\Models\Event::showAudienceTo(auth()->user());
    $months = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    $weekdays = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
@endphp
<div class="space-y-6">
    @if(session('kalender.bulk'))<p class="rounded-lg bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('kalender.bulk') }}</p>@endif
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold text-gray-900">Kalender</h1>
        <div class="flex flex-wrap items-center gap-2">
            <input type="search" wire:model.live.debounce.400ms="search" maxlength="{{ \App\Services\SearchRegistry::MAX_LENGTH }}" placeholder="Termine suchen …" aria-label="Termine suchen"
                   class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-fw-red focus:ring-fw-red sm:w-56">
            <select wire:model.live="type" aria-label="Terminart" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-fw-red focus:ring-fw-red">
                <option value="">Alle Terminarten</option>
                @foreach($types as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </select>
            <select wire:model.live="audience" aria-label="Zielgruppe" class="max-w-[16rem] rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-fw-red focus:ring-fw-red">
                <option value="">Alle Zielgruppen</option>
                @foreach($audiences as $heading => $options)
                    <optgroup label="{{ $heading }}">
                        @foreach($options as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </optgroup>
                @endforeach
            </select>
            @if(auth()->user()->is_admin)
                <a href="{{ route('kalender.monitor') }}" target="_blank" rel="noopener" class="text-sm text-fw-navy underline" title="Termin-Monitor für den Bildschirm in der Wache (für den Bildschirm ohne Anmeldung: /kalender/monitor/ + DISPLAY_TOKEN)">Termin-Monitor ↗</a>
            @endif
            @if($manager)
                <x-page-action :href="route('kalender.create')">Termin anlegen</x-page-action>
            @endif
        </div>
    </div>

    @if($searching)
    {{-- Search hits of all months --}}
    <section class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4" wire:key="search">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <p class="font-semibold text-gray-900">Suche nach „{{ $term }}“ <button type="button" wire:click="clearSearch" class="ml-1 text-sm font-normal text-fw-navy underline">Suche beenden</button></p>
            <div class="inline-flex rounded-lg border border-gray-200 p-0.5 text-sm" role="tablist" aria-label="Zeitraum der Suche">
                <button type="button" role="tab" aria-selected="{{ $past ? 'false' : 'true' }}" wire:click="$set('past', false)" class="rounded-md px-3 py-1 {{ $past ? 'text-gray-700 hover:bg-gray-50' : 'bg-fw-navy text-white' }}">Kommende ({{ $counts['coming'] }})</button>
                <button type="button" role="tab" aria-selected="{{ $past ? 'true' : 'false' }}" wire:click="$set('past', true)" class="rounded-md px-3 py-1 {{ $past ? 'bg-fw-navy text-white' : 'text-gray-700 hover:bg-gray-50' }}">Vergangene ({{ $counts['past'] }})</button>
            </div>
        </div>
        @include('kalender::partials.list-selection')
        @if($hits->isEmpty())
            <p class="text-sm text-gray-500">{{ $past ? 'Keine vergangenen Termine gefunden.' : 'Keine kommenden Termine gefunden.' }}@if($type !== '' || $audience !== '') Die gewählten Filter gelten auch für die Suche.@endif</p>
        @else
            <div class="divide-y divide-gray-100">
                @foreach($hits->groupBy(fn ($e) => $e->starts_at->copy()->setTimezone('Europe/Berlin')->toDateString()) as $date => $dayHits)
                    @php($hitDay = \Illuminate\Support\Carbon::parse($date))
                    <div class="py-2 sm:flex sm:gap-4" wire:key="hits-{{ $date }}">
                        <p class="w-28 shrink-0 text-sm font-semibold text-gray-700">{{ $weekdays[$hitDay->dayOfWeekIso - 1] }}, {{ $hitDay->format('d.m.Y') }}</p>
                        <div class="flex-1 space-y-1">
                            @foreach($dayHits as $event)
                                @include('kalender::partials.list-event')
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            @if($counts[$past ? 'past' : 'coming'] > $hits->count())<p class="mt-3 text-sm text-gray-500">Angezeigt werden die ersten {{ $hits->count() }} Treffer. Ein weiteres Suchwort oder ein Filter grenzt sie ein.</p>@endif
        @endif
    </section>
    @else
    {{-- Period: month, week or list --}}
    <section class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4" wire:key="period">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
            <div class="flex items-center gap-2">
                <button type="button" wire:click="shift(-1)" class="h-8 w-8 rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-50" aria-label="Zurück">‹</button>
                <button type="button" wire:click="today" class="h-8 rounded-lg border border-gray-200 px-3 text-sm text-gray-700 hover:bg-gray-50">Heute</button>
                <button type="button" wire:click="shift(1)" class="h-8 w-8 rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-50" aria-label="Weiter">›</button>
                <p class="ml-2 font-semibold text-gray-900">
                    @if($view === 'woche')
                        {{ $from->format('d.m.') }} – {{ $until->format('d.m.Y') }} <span class="font-normal text-gray-500">· KW {{ $from->isoWeek() }}</span>
                    @elseif($view === 'liste' && $span > 1)
                        {{ $months[$from->month] }}{{ $from->year !== $until->year ? ' '.$from->year : '' }} – {{ $months[$until->month] }} {{ $until->year }}
                    @else
                        {{ $months[$anchor->month] }} {{ $anchor->year }}
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($view === 'liste')
                    <select wire:model.live="span" aria-label="Zeitraum der Liste" class="rounded-lg border border-gray-200 py-1.5 pl-3 pr-8 text-sm text-gray-700 focus:border-fw-red focus:ring-fw-red" wire:key="span">
                        @foreach($spans as $length)<option value="{{ $length }}">{{ $length === 1 ? '1 Monat' : $length.' Monate' }}</option>@endforeach
                    </select>
                @endif
                <div class="inline-flex rounded-lg border border-gray-200 p-0.5 text-sm" role="tablist" aria-label="Ansicht">
                    @foreach($views as $value => $label)
                        <button type="button" role="tab" aria-selected="{{ $view === $value ? 'true' : 'false' }}" wire:click="setView('{{ $value }}')"
                                class="rounded-md px-3 py-1 {{ $view === $value ? 'bg-fw-navy text-white' : 'text-gray-700 hover:bg-gray-50' }}">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
        </div>

        @if($view === 'monat')
            <div class="grid grid-cols-7 text-center text-xs font-semibold text-gray-500 mb-1">
                @foreach($weekdays as $wd)<div>{{ $wd }}</div>@endforeach
            </div>
            <div class="grid grid-cols-7 gap-px rounded-lg overflow-hidden bg-gray-100 border border-gray-100">
                @foreach($days as $day)
                    <div class="min-h-[4.5rem] sm:min-h-[6rem] bg-white p-1 {{ $day['inMonth'] ? '' : 'bg-gray-50 text-gray-400' }}">
                        <div class="text-xs mb-0.5 {{ $day['isToday'] ? 'inline-flex h-5 w-5 items-center justify-center rounded-full bg-fw-red font-bold text-white' : 'text-gray-500' }}">{{ $day['date']->day }}</div>
                        <div class="space-y-0.5">
                            @foreach($day['birthdays'] as $name)
                                <p class="truncate rounded bg-amber-50 px-1 text-[11px] leading-4 text-amber-900" title="Geburtstag: {{ $name }}"><span aria-hidden="true">🎂</span> {{ $name }}</p>
                            @endforeach
                            @foreach($day['entries'] as $entry)
                                <a href="{{ $entry['url'] }}" title="{{ $entry['title'] }} – {{ $entry['status'] }}" class="block truncate rounded border border-dashed border-gray-400 bg-white px-1 text-[11px] leading-4 {{ $entry['open'] ? 'text-fw-red' : 'text-gray-800' }}">{{ $entry['title'] }} <span class="opacity-75">· {{ $entry['status'] }}</span></a>
                            @endforeach
                            @foreach($day['events']->take(3) as $event)
                                <a href="{{ route('kalender.show', $event) }}" title="{{ $event->title }}{{ $event->audienceLabel() ? ' ('.$event->audienceLabel().')' : '' }} – {{ $event->timeLabel() }}"
                                   class="block truncate rounded border px-1 text-[11px] leading-4 {{ $event->isCancelled() ? 'line-through opacity-60' : '' }}" style="{{ $event->colorStyle() }}">
                                    @unless($event->all_day){{ $event->starts_at->copy()->setTimezone('Europe/Berlin')->format('H:i') }} @endunless{{ $event->title }}@if($withAudience && $event->audienceLabel()) <span class="opacity-75">· {{ $event->audienceLabel() }}</span>@endif
                                </a>
                            @endforeach
                            @if($day['events']->count() > 3)<button type="button" wire:click="$set('date', '{{ $day['date']->toDateString() }}'); $set('view', 'woche')" class="text-[11px] text-gray-500 hover:underline">+{{ $day['events']->count() - 3 }} weitere</button>@endif
                        </div>
                    </div>
                @endforeach
            </div>
        @elseif($view === 'woche')
            {{-- Seven columns on wide screens, one day under the other on phones --}}
            <div class="grid grid-cols-1 md:grid-cols-7 gap-2">
                @foreach($days as $i => $day)
                    <div class="rounded-lg border p-2 {{ $day['isToday'] ? 'border-fw-red bg-red-50/40' : 'border-gray-100' }}">
                        <p class="text-xs font-semibold {{ $day['isToday'] ? 'text-fw-red' : 'text-gray-500' }}">{{ $weekdays[$i] }} {{ $day['date']->format('d.m.') }}</p>
                        <div class="mt-1 space-y-1">
                            @foreach($day['birthdays'] as $name)
                                <p class="rounded bg-amber-50 px-1.5 py-1 text-xs text-amber-900"><span aria-hidden="true">🎂</span> Geburtstag {{ $name }}</p>
                            @endforeach
                            @foreach($day['entries'] as $entry)
                                <a href="{{ $entry['url'] }}" class="block rounded border border-dashed border-gray-400 bg-white px-1.5 py-1 text-xs text-gray-800">
                                    @if($entry['time'])<span class="block font-semibold">{{ $entry['time'] }}</span>@endif
                                    <span class="block">{{ $entry['title'] }}</span>
                                    <span class="block font-semibold {{ $entry['open'] ? 'text-fw-red' : 'opacity-75' }}">{{ $entry['status'] }}</span>
                                </a>
                            @endforeach
                            @forelse($day['events'] as $event)
                                <a href="{{ route('kalender.show', $event) }}" class="block rounded border px-1.5 py-1 text-xs {{ $event->isCancelled() ? 'line-through opacity-60' : '' }}" style="{{ $event->colorStyle() }}">
                                    <span class="block font-semibold">{{ $event->all_day ? 'ganztägig' : $event->starts_at->copy()->setTimezone('Europe/Berlin')->format('H:i').'–'.$event->ends_at->copy()->setTimezone('Europe/Berlin')->format('H:i') }}</span>
                                    <span class="block">{{ $event->title }}</span>
                                    @if($withAudience && $event->audienceLabel())<span class="block font-semibold opacity-75">{{ $event->audienceLabel() }}</span>@endif
                                    @if($event->location)<span class="block opacity-75">{{ $event->location }}</span>@endif
                                </a>
                            @empty
                                @if($day['birthdays'] === [] && $day['entries'] === [])<p class="text-xs text-gray-300">–</p>@endif
                            @endforelse
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            @php($withEvents = collect($days)->filter(fn ($d) => $d['events']->isNotEmpty() || $d['birthdays'] !== [] || $d['entries'] !== []))
            @include('kalender::partials.list-selection')
            @if($withEvents->isEmpty())
                <p class="text-sm text-gray-500">{{ $span > 1 ? 'In diesem Zeitraum gibt es keine Termine.' : 'In diesem Monat gibt es keine Termine.' }}</p>
            @else
                {{-- Over several months each month has its heading --}}
                @foreach($withEvents->groupBy(fn ($d) => $d['date']->format('Y-m')) as $yearMonth => $monthDays)
                @if($span > 1)<h2 class="mt-4 border-b border-gray-200 pb-1 text-sm font-bold text-gray-900" wire:key="month-{{ $yearMonth }}">{{ $months[$monthDays->first()['date']->month] }} {{ $monthDays->first()['date']->year }}</h2>@endif
                <div class="divide-y divide-gray-100" wire:key="days-{{ $yearMonth }}">
                    @foreach($monthDays as $day)
                        <div class="py-2 sm:flex sm:gap-4" wire:key="day-{{ $day['date']->toDateString() }}">
                            <p class="w-28 shrink-0 text-sm font-semibold {{ $day['isToday'] ? 'text-fw-red' : 'text-gray-700' }}">{{ $weekdays[$day['date']->dayOfWeekIso - 1] }}, {{ $day['date']->format('d.m.') }}</p>
                            <div class="flex-1 space-y-1">
                                @foreach($day['birthdays'] as $name)
                                    <p class="px-2 py-1 text-sm text-amber-900"><span aria-hidden="true">🎂</span> Geburtstag <span class="font-medium">{{ $name }}</span></p>
                                @endforeach
                                @foreach($day['entries'] as $entry)
                                    <a href="{{ $entry['url'] }}" class="flex items-start justify-between gap-3 rounded-lg px-2 py-1 hover:bg-gray-50">
                                        <span class="min-w-0 text-sm">
                                            <span class="text-gray-500">{{ $entry['time'] ?? 'ganztägig' }}</span>
                                            <span class="font-medium text-gray-900">{{ $entry['title'] }}</span>
                                        </span>
                                        <span class="flex shrink-0 items-center gap-2">
                                            <span class="text-xs {{ $entry['open'] ? 'font-semibold text-fw-red' : 'text-gray-500' }}">{{ $entry['status'] }}</span>
                                            @if($entry['label'])<span class="rounded border border-dashed border-gray-400 px-1.5 py-0.5 text-xs text-gray-700">{{ $entry['label'] }}</span>@endif
                                        </span>
                                    </a>
                                @endforeach
                                @foreach($day['events'] as $event)
                                    @include('kalender::partials.list-event')
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                @endforeach
            @endif
        @endif

        <div class="mt-3 flex flex-wrap gap-2 text-xs">
            @foreach($types as $value => $label)<span class="rounded border px-1.5" style="{{ \Modules\Kalender\src\Models\EventType::styleOf($value) }}">{{ $label }}</span>@endforeach
        </div>
    </section>

    {{-- Next events (the list view already is a list) --}}
    @if($view !== 'liste')
    <section>
        <h2 class="text-lg font-semibold text-gray-900 mb-3">Die nächsten Termine</h2>
        @if($upcoming->isEmpty())
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 text-sm text-gray-600">In den nächsten 60 Tagen stehen keine Termine an.</div>
        @else
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm divide-y divide-gray-100">
                @foreach($upcoming as $event)
                    @php($mine = $event->responses->first())
                    <a href="{{ route('kalender.show', $event) }}" class="block p-4 hover:bg-gray-50" wire:key="up-{{ $event->id }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-gray-900 {{ $event->isCancelled() ? 'line-through text-gray-500' : '' }}">{{ $event->title }}@if($withAudience && $event->audienceLabel()) <x-audience-chip :label="$event->audienceLabel()" />@endif</p>
                                <p class="text-sm text-gray-500">{{ $event->timeLabel() }}@if($event->location) · {{ $event->location }}@endif</p>
                            </div>
                            <div class="flex flex-col items-end gap-1 shrink-0">
                                <span class="rounded border px-1.5 py-0.5 text-xs" style="{{ $event->colorStyle() }}">{{ $event->typeLabel() }}</span>
                                @if($event->isCancelled())
                                    <span class="text-xs font-semibold text-red-700">Abgesagt</span>
                                @elseif($event->rsvp)
                                    <span class="text-xs {{ $mine?->status ? 'text-gray-600' : 'font-semibold text-fw-red' }}">{{ $mine?->status ? $mine->label() : 'Rückmeldung offen' }}</span>
                                    @if($manager)
                                        <span class="text-xs {{ $event->min_participants && $event->yes_count < $event->min_participants ? 'font-semibold text-red-700' : 'text-gray-500' }}">{{ $event->yes_count }}{{ $event->min_participants ? ' / '.$event->min_participants : '' }} Zusagen</span>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
    @endif
    @endif

    {{-- Subscription --}}
    <section class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
        <button type="button" wire:click="toggleFeed" class="text-sm font-semibold text-fw-navy underline">{{ $showFeed ? 'Kalender-Abo ausblenden' : 'Im Handy-Kalender abonnieren' }}</button>
        @if($showFeed && $feedUrl)
            <div class="mt-3 space-y-2 text-sm text-gray-700" x-data="{ copied: false }">
                <p>Diese Adresse in Google, Apple oder Outlook als Kalender-Abo hinzufügen. Sie zeigt die Termine, die für dich bestimmt sind – ohne die, bei denen du abgesagt hast – und aktualisiert sich von selbst (Outlook und Google oft nur alle paar Stunden).</p>
                <div class="flex flex-wrap gap-2">
                    <input type="text" readonly value="{{ $feedUrl }}" class="flex-1 min-w-0 rounded-lg border border-gray-300 px-3 py-2 font-mono text-xs" x-ref="feed">
                    <button type="button" x-on:click="navigator.clipboard.writeText($refs.feed.value); copied = true" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50" x-text="copied ? 'Kopiert' : 'Kopieren'"></button>
                </div>
                <p class="text-xs text-gray-500">Die Adresse ist persönlich. Wer sie kennt, sieht deine Termine. <button type="button" wire:click="regenerateFeed" wire:confirm="Neue Adresse erzeugen?\nDie alte funktioniert dann nicht mehr." data-confirm-button="Neue Adresse erzeugen" data-confirm-danger class="underline">Neue Adresse erzeugen</button></p>
            </div>
        @endif
    </section>
</div>
