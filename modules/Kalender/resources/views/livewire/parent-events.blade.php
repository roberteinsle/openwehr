<div class="space-y-3">
    @if($flash)<p class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">{{ $flash }}</p>@endif

    {{-- One card per Termin. A Termin for the child and for "Eltern der Abteilung" asks both questions on the same
         card: the answer for the child (counts for the child) and the parent's own (kal_parent_responses). --}}
    @forelse($cards as $card)
        @php(['event' => $event, 'forChild' => $forChild, 'parent' => $parentEvent] = $card)
        @php($r = $forChild ? $event->responses->first() : null)
        @php($pr = $parentEvent?->parentResponses->first())
        <div id="termin-{{ $event->id }}" class="scroll-mt-20 rounded-xl border p-3 target:ring-2 target:ring-fw-navy {{ $forChild ? 'border-gray-100 bg-white' : 'border-fw-navy/20 bg-blue-50' }}" wire:key="pe-{{ $event->id }}">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    @unless($forChild)<p class="text-xs font-semibold uppercase tracking-wide text-fw-navy">Für euch Eltern</p>@endunless
                    <p class="font-medium text-gray-900">{{ $event->title }}</p>
                    <p class="text-sm text-gray-600">{{ $event->timeLabel() }}</p>
                    @if($event->place)<p class="text-sm text-gray-500">{{ $event->place->label() }}</p>@elseif($event->location)<p class="text-sm text-gray-500">{{ $event->location }}</p>@endif
                </div>
                <span class="rounded px-2 py-0.5 text-xs font-medium" style="{{ $event->colorStyle() }}">{{ $event->typeLabel() }}</span>
            </div>
            @if($forChild && $event->managed_by === 'uebungsdienste' && view()->exists('uebungsdienste::partials.event-notes'))
                {{-- An Übungsdienst: the Hinweise für Teilnehmer with the files (parent download route) --}}
                @include('uebungsdienste::partials.event-notes', ['event' => $event, 'childId' => $childId, 'class' => 'mt-2'])
            @elseif($event->description)
                <p class="mt-2 whitespace-pre-line text-sm text-gray-700">{{ $event->description }}</p>
            @endif

            @if($event->rsvp && $forChild)
                <div class="mt-3" data-answer="child">
                    @if($parentEvent)<p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Kommt {{ $child->name }}?</p>@endif
                    <p class="text-sm text-gray-700">
                        @if($r?->guardian_status)
                            Eure Rückmeldung: <strong>{{ \Modules\Kalender\src\Models\Response::labelOf($r->guardian_status) }}</strong> ({{ $r->guardian_name }})
                        @elseif($r?->status)
                            Rückmeldung: <strong>{{ $r->label() }}</strong>
                        @else
                            Noch keine Rückmeldung.
                        @endif
                        @if($r?->own_status) · {{ $child->name }} selbst: {{ \Modules\Kalender\src\Models\Response::labelOf($r->own_status) }}@endif
                        @if($r?->mismatch())<span class="ml-1 rounded bg-red-50 px-1.5 py-0.5 text-xs font-semibold text-red-700">passt nicht zusammen</span>@endif
                    </p>
                    @include('kalender::partials.parent-answer', ['method' => 'respond', 'commentKey' => $event->id, 'errorKey' => 'e'.$event->id, 'selected' => $r?->guardian_status, 'missing' => ! $r?->status])
                </div>
            @endif

            @if($parentEvent?->rsvp)
                <div class="mt-3 {{ $forChild ? 'border-t border-gray-100 pt-3' : '' }}" data-answer="parent">
                    @if($forChild)<p class="text-xs font-semibold uppercase tracking-wide text-fw-navy">Kommt ihr Eltern auch?</p>@endif
                    <p class="text-sm text-gray-700">
                        @if($pr)Deine Rückmeldung: <strong>{{ $pr->label() }}</strong>@else Noch keine Rückmeldung von dir.@endif
                    </p>
                    @include('kalender::partials.parent-answer', ['event' => $parentEvent, 'method' => 'respondAsParent', 'commentKey' => 'p'.$event->id, 'errorKey' => 'p'.$event->id, 'selected' => $pr?->status, 'missing' => ! $pr])
                </div>
            @endif
        </div>
    @empty
        <p class="text-sm text-gray-500">In den nächsten sechs Monaten stehen für {{ $child->name }} keine Termine an.</p>
    @endforelse

    <div id="abo" class="scroll-mt-20 rounded-xl border border-gray-100 bg-white p-3 text-sm">
        <p class="font-medium text-gray-900">Im Handy-Kalender abonnieren</p>
        <p class="text-gray-600">Eine Adresse für Google, Apple oder Outlook mit den Terminen all deiner Kinder – Änderungen kommen automatisch, abgesagte Termine verschwinden daraus.</p>
        @if($feedUrl)
            <input type="text" readonly value="{{ $feedUrl }}" onclick="this.select()" class="mt-2 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 font-mono text-xs">
            <div class="mt-2 flex flex-wrap gap-3">
                <a href="{{ str_replace(['https://', 'http://'], 'webcal://', $feedUrl) }}" class="text-fw-navy underline">Im Kalender öffnen</a>
                <button type="button" wire:click="newFeed" wire:confirm="Neue Adresse erzeugen?\nDie alte funktioniert dann nicht mehr." data-confirm-button="Neue Adresse erzeugen" data-confirm-danger class="text-gray-600 underline">Neue Adresse erzeugen</button>
            </div>
        @else
            <button type="button" wire:click="$set('showFeed', true)" class="mt-2 rounded-lg border border-gray-300 bg-white px-3 py-1.5 font-semibold text-gray-700">Abo-Adresse anzeigen</button>
        @endif
    </div>
</div>
