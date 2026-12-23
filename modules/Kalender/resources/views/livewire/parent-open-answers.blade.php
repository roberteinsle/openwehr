<div class="space-y-3">
    @if($flash)<p class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800" role="status">{{ $flash }}</p>@endif
    @foreach($rows as $row)
        @php(['event' => $event, 'forChild' => $forChild] = $row)
        @php($key = ($forChild ? '' : 'p').$event->id)
        <div class="rounded-xl border border-gray-100 p-3" wire:key="po-{{ $key }}" data-open-answer="{{ $key }}">
            <p class="text-xs font-semibold uppercase tracking-wide text-fw-navy">{{ $forChild ? 'Kommt '.$child->name.'?' : 'Kommt ihr Eltern?' }}</p>
            <p class="font-medium text-gray-900">{{ $event->title }}</p>
            <p class="text-sm text-gray-600">{{ $event->timeLabel() }}</p>
            @include('kalender::partials.parent-answer', ['method' => $forChild ? 'respond' : 'respondAsParent', 'commentKey' => $key, 'errorKey' => $forChild ? 'e'.$event->id : 'p'.$event->id, 'selected' => null, 'missing' => true, 'withComment' => false])
            <a href="{{ route('kalender.parent-events', $child) }}#termin-{{ $event->id }}" class="mt-2 inline-block py-1 text-sm text-fw-navy underline">Details und Bemerkung</a>
        </div>
    @endforeach
    @if($more > 0)
        <a href="{{ route('kalender.parent-events', $child) }}" class="block text-sm font-medium text-fw-navy underline">{{ $more === 1 ? 'Noch eine weitere Rückmeldung' : 'Noch '.$more.' weitere Rückmeldungen' }} offen</a>
    @endif
</div>
