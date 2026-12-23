<div>
    @if($rows->isEmpty())
        <p class="text-sm text-gray-500">In den nächsten sechs Monaten stehen für {{ $child->name }} keine Termine an.</p>
    @else
        <div class="divide-y divide-gray-100">
            @foreach($rows as $row)
                @php($event = $row['event'])
                <a href="{{ route('kalender.parent-events', $child) }}#termin-{{ $event->id }}" class="-mx-2 flex items-center gap-3 rounded-lg px-2 py-3 hover:bg-gray-50" wire:key="pn-{{ $event->id }}" data-next-event>
                    <span class="min-w-0 flex-1">
                        @unless($row['forChild'])<span class="block text-xs font-semibold uppercase tracking-wide text-fw-navy">Für euch Eltern</span>@endunless
                        <span class="block font-medium text-gray-900">{{ $event->title }}</span>
                        <span class="block text-sm text-gray-600">{{ $event->timeLabel() }}</span>
                        @if($event->place || $event->location)<span class="block truncate text-sm text-gray-500">{{ $event->place ? $event->place->label() : $event->location }}</span>@endif
                        @if($row['state'])<span class="mt-1 inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $row['state']['open'] ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-700' }}">{{ $row['state']['label'] }}</span>@endif
                    </span>
                    <svg class="h-4 w-4 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                </a>
            @endforeach
        </div>
        <a href="{{ route('kalender.parent-events', $child) }}" class="mt-3 block rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-center text-sm font-semibold text-fw-navy hover:bg-gray-50">{{ $total > $rows->count() ? 'Alle '.$total.' Termine' : 'Alle Termine' }}</a>
    @endif
    <p class="mt-3 text-center text-sm"><a href="{{ route('kalender.parent-events', $child) }}#abo" class="text-gray-600 underline">Im Handy-Kalender abonnieren</a></p>
</div>
