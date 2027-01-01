{{-- Answer buttons in the Eltern-Bereich: $method (respond / respondAsParent), $commentKey, $errorKey, $selected, $missing (no answer yet), $withComment (default true) --}}
@if($event->rsvp_deadline)
    <p class="text-xs {{ $event->pastDeadline() && $missing ? 'text-fw-red' : 'text-gray-500' }}">Bitte bis {{ $event->rsvp_deadline->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i') }} Uhr</p>
@endif
@if($event->acceptsResponses())
    @if($withComment ?? true)<label class="block text-sm text-gray-700 mt-2">Bemerkung <span class="text-gray-500">(optional)</span><input type="text" wire:model="comments.{{ $commentKey }}" maxlength="400" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-fw-red focus:ring-fw-red"></label>@endif
    <div class="mt-2 grid grid-cols-3 gap-2">
        @foreach(['yes' => ['Zusage', 'bg-green-700'], 'maybe' => ['Vielleicht', 'bg-amber-700'], 'no' => ['Absage', 'bg-gray-600']] as $status => [$label, $color])
            <button type="button" wire:click="{{ $method }}({{ $event->id }}, '{{ $status }}')"
                    aria-pressed="{{ $selected === $status ? 'true' : 'false' }}"
                    class="min-h-11 rounded-lg px-2 py-2 text-sm font-semibold text-white {{ $color }} {{ $selected === $status ? 'ring-2 ring-offset-2 ring-gray-900' : 'hover:opacity-90' }}">@if($selected === $status)<span aria-hidden="true">✓ </span>@endif{{ $label }}</button>
        @endforeach
    </div>
@else
    <p class="text-xs text-gray-500">Eine Rückmeldung ist nicht mehr möglich.</p>
@endif
@error($errorKey)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
