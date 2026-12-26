{{-- Start page: the Kamerad's open Rückmeldungen with Zusagen/Absagen right here (given answers stand on "Nächster Termin") --}}
<section class="rounded-2xl border border-fw-red/40 bg-white p-4 shadow-sm" data-rsvp-card>
    <div class="flex items-center justify-between gap-3">
        <p class="text-xs font-bold uppercase tracking-wide text-fw-red">Rückmeldung offen</p>
        <span class="rounded-full bg-fw-red px-2 py-0.5 text-xs font-semibold text-white">{{ $rows->count() }} offen</span>
    </div>
    <ul class="mt-2 divide-y divide-gray-100">
        @foreach($rows->take(6) as $row)
            @php($event = $row['event'])
            <li class="gap-3 py-3 sm:flex sm:items-center sm:justify-between">
                <a href="{{ route('kalender.show', $event) }}" class="block min-w-0 sm:flex-1">
                    <span class="block truncate text-sm font-semibold text-gray-900">{{ $event->title }}</span>
                    <span class="block text-xs text-gray-500">{{ $event->timeLabel() }}@if($event->pastDeadline()) · Frist vorbei@elseif($event->rsvp_deadline) · bitte bis {{ $event->rsvp_deadline->copy()->setTimezone('Europe/Berlin')->format('d.m.') }}@endif</span>
                </a>
                <span class="mt-2 grid grid-cols-2 gap-2 sm:mt-0 sm:shrink-0">
                        @foreach(['yes' => ['Zusagen', 'bg-green-700 text-white hover:bg-green-800'], 'no' => ['Absagen', 'border border-gray-400 bg-white text-gray-900 hover:bg-gray-50']] as $status => [$label, $class])
                            <form method="POST" action="{{ route('kalender.respond', $event) }}">
                                @csrf
                                <input type="hidden" name="status" value="{{ $status }}">
                                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-lg px-4 text-sm font-semibold {{ $class }}">{{ $label }}</button>
                            </form>
                        @endforeach
                </span>
            </li>
        @endforeach
    </ul>
    @if($rows->count() > 6)<a href="{{ route('kalender.index', ['ansicht' => 'liste']) }}" class="text-xs text-fw-navy underline">{{ $rows->count() - 6 }} weitere im Kalender</a>@endif
    @if(session('kalender.rsvp_error'))<p class="mt-1 text-sm text-red-600">{{ session('kalender.rsvp_error') }}</p>@endif
</section>
