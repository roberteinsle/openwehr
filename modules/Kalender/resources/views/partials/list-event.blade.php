{{-- One Termin in the list: $event with the viewer's own response loaded, $manager, $withAudience --}}
@php($mine = $event->responses->first())
<div class="flex items-start gap-1" wire:key="list-{{ $event->id }}{{ isset($day) ? '-'.$day['date']->toDateString() : '' }}">
@if($manager && ! $event->isExternal())
    <input type="checkbox" value="{{ $event->id }}" wire:model.live="selected" aria-label="{{ $event->title }} auswählen" class="mt-1.5 rounded border-gray-300 text-fw-red focus:ring-fw-red">
@endif
<a href="{{ route('kalender.show', $event) }}" class="flex min-w-0 flex-1 items-start justify-between gap-3 rounded-lg px-2 py-1 hover:bg-gray-50">
    <span class="min-w-0 text-sm">
        <span class="text-gray-500">{{ $event->all_day ? 'ganztägig' : $event->starts_at->copy()->setTimezone('Europe/Berlin')->format('H:i').'–'.$event->ends_at->copy()->setTimezone('Europe/Berlin')->format('H:i') }}</span>
        <span class="font-medium text-gray-900 {{ $event->isCancelled() ? 'line-through text-gray-500' : '' }}">{{ $event->title }}</span>
        @if($withAudience && $event->audienceLabel())<x-audience-chip :label="$event->audienceLabel()" />@endif
        @if($event->location)<span class="text-gray-500"> · {{ $event->location }}</span>@endif
    </span>
    <span class="flex shrink-0 items-center gap-2">
        @if($event->rsvp && ! $event->isCancelled())<span class="text-xs {{ $mine?->status ? 'text-gray-500' : 'font-semibold text-fw-red' }}">{{ $mine?->status ? $mine->label() : 'Rückmeldung offen' }}</span>@endif
        <span class="rounded border px-1.5 py-0.5 text-xs" style="{{ $event->colorStyle() }}">{{ $event->typeLabel() }}</span>
    </span>
</a>
</div>
