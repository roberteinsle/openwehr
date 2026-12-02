{{-- Start page, on top: the Veranstaltungen the Kamerad is registered for or looks after, from some days before the start until the end --}}
@foreach($forms as $form)
    <a href="{{ route('anmeldungen.show', $form) }}" class="block rounded-2xl border border-fw-navy/20 bg-white p-4 shadow-sm hover:bg-gray-50" data-current-event="{{ $form->id }}">
        <div class="flex flex-wrap items-center gap-2">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $form->hasStarted() ? 'Veranstaltung läuft' : 'Bald geht es los' }}</p>
            @if($form->hasStarted())
                <span class="inline-block rounded-full bg-fw-red px-2.5 py-0.5 text-xs font-semibold text-white">läuft</span>
            @else
                <x-countdown :at="$form->startsAt()" :all-day="$form->start_time === null" />
            @endif
            @if(in_array($form->id, $helping, true))<span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-700">Du bist Betreuer</span>@endif
        </div>
        <p class="mt-1 text-base font-semibold text-gray-900">{{ $form->title }}</p>
        <p class="text-sm text-gray-600">{{ collect([$form->scheduleLabel(), $form->location])->filter()->implode(' · ') }}</p>
        <p class="mt-1 text-sm text-fw-navy underline">{{ in_array($form->id, $helping, true) ? 'Alle Infos und die Teilnehmerliste' : 'Alle Infos zur Veranstaltung' }}</p>
    </a>
@endforeach
