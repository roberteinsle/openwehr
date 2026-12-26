@php($select = 'rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-fw-red focus:ring-fw-red')
@php($n = fn ($v) => number_format((int) $v, 0, ',', '.'))
@php($when = fn ($t) => $t->started_at->setTimezone('Europe/Berlin')->format('d.m. H:i').($t->ended_at ? '–'.$t->ended_at->setTimezone('Europe/Berlin')->format($t->ended_at->isSameDay($t->started_at) ? 'H:i' : 'd.m. H:i') : ''))
@php($why = fn ($t) => $t->purposeLabel().($t->purpose_note ? ': '.$t->purpose_note : '').($t->report ? ' · Einsatz '.$t->report->number : ''))
<div class="space-y-4">
    <h1 class="text-xl font-bold text-gray-900">Fahrtenbuch {{ $vehicle->name }}</h1>
    <section class="flex flex-wrap items-end justify-between gap-4 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
        <div>
            <p class="text-sm text-gray-600">Kilometerstand</p>
            @if($lastKm !== null)
                <p class="text-4xl font-bold tabular-nums text-gray-900">{{ $n($lastKm) }} <span class="text-xl font-semibold text-gray-600">km</span></p>
            @else
                <p class="text-lg font-semibold text-gray-900">Noch nicht eingetragen</p>
            @endif
            <p class="mt-1 text-sm text-gray-600">{{ $year }}: {{ $n($km) }} km gefahren{{ $per100 ? ' · Ø '.str_replace('.', ',', (string) $per100).' l/100 km' : '' }}</p>
        </div>
        <div class="flex w-full items-center gap-2 text-sm sm:w-auto">
            @if($vehicle->is_active)<a href="{{ route('fahrtenbuch.trip', ['fahrzeug' => $vehicle->id]) }}" class="flex-1 rounded-lg bg-fw-navy px-4 py-3 text-center font-semibold text-white sm:flex-none sm:py-2">Fahrt beginnen</a>@endif
            <a href="{{ route('fahrtenbuch.fuel', ['fahrzeug' => $vehicle->id]) }}" class="rounded-lg border border-gray-300 bg-white px-4 py-3 text-center font-semibold text-gray-700 sm:py-2">Tanken</a>
        </div>
    </section>
    @if($flash)<p class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">{{ $flash }}</p>@endif
    @if($canManage)
        <p class="flex flex-wrap gap-3 text-xs">
            <a href="{{ route('fahrtenbuch.export.trips', [$vehicle, $year]) }}" class="text-fw-navy underline">Fahrten als CSV</a>
            <a href="{{ route('fahrtenbuch.export.fuel', [$vehicle, $year]) }}" class="text-fw-navy underline">Tanken als CSV</a>
            <a href="{{ route('fahrtenbuch.export.print', [$vehicle, $year]) }}" target="_blank" class="text-fw-navy underline">Drucken / PDF</a>
        </p>
    @endif

    <div class="flex items-center justify-between gap-3">
        <h2 class="text-sm font-semibold text-gray-900">Fahrten {{ $year }}</h2>
        <select wire:model.live="year" class="{{ $select }}" aria-label="Jahr">@foreach($years as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select>
    </div>

    {{-- Phones: one entry per trip that opens it as a whole (correcting is offered there); from md on the table --}}
    <ul class="divide-y divide-gray-100 overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm md:hidden">
        @forelse($trips as $t)
            <li wire:key="m-{{ $t->id }}">
                <a href="{{ route('fahrtenbuch.trip', ['fahrt' => $t->id]) }}" class="block space-y-1 p-4 text-sm active:bg-gray-50 {{ $t->isOpen() ? 'bg-amber-50' : '' }}">
                    <span class="flex items-start justify-between gap-3">
                        <span class="min-w-0 break-words text-base font-semibold {{ $t->voided_at ? 'text-gray-500 line-through' : 'text-gray-900' }}">{{ $t->origin }} → {{ $t->destination ?? '…' }}</span>
                        <span class="shrink-0 whitespace-nowrap text-base font-bold tabular-nums {{ $t->voided_at ? 'text-gray-500 line-through' : 'text-gray-900' }}">{{ $t->distance() !== null ? $n($t->distance()).' km' : 'unterwegs' }}</span>
                    </span>
                    <span class="block text-gray-600">{{ $when($t) }} · {{ $t->driver->name }}</span>
                    <span class="block break-words text-gray-600">{{ $why($t) }}</span>
                    <span class="block tabular-nums text-gray-600">Stand {{ $n($t->start_km) }} – {{ $t->end_km !== null ? $n($t->end_km) : '…' }} km</span>
                    @if(isset($gaps[$t->id]))<span class="block font-semibold text-amber-700">Lücke {{ $n($gaps[$t->id]) }} km davor</span>@endif
                    @if($t->voided_at)<span class="block font-semibold text-gray-700">Storniert{{ $t->void_reason ? ': '.$t->void_reason : '' }}</span>@endif
                    @if($t->isOpen())<span class="mt-2 block rounded-lg bg-fw-red px-4 py-3 text-center font-semibold text-white">Fahrt beenden</span>@endif
                </a>
            </li>
        @empty
            <li class="p-4 text-sm text-gray-500">Keine Fahrten in {{ $year }}.</li>
        @endforelse
    </ul>

    <div class="hidden overflow-x-auto rounded-2xl border border-gray-100 bg-white shadow-sm md:block">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-left text-xs text-gray-500">
                <tr><th class="p-2">Datum</th><th class="p-2">km</th><th class="p-2">Strecke</th><th class="p-2">Start → Ziel</th><th class="p-2">Zweck</th><th class="p-2">Fahrer</th><th class="p-2"></th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($trips as $t)
                    <tr wire:key="t-{{ $t->id }}" class="{{ $t->voided_at ? 'text-gray-400 line-through' : '' }}">
                        <td class="whitespace-nowrap p-2">{{ $when($t) }}</td>
                        <td class="whitespace-nowrap p-2">{{ $n($t->start_km) }} – {{ $t->end_km !== null ? $n($t->end_km) : '…' }}
                            @if(isset($gaps[$t->id]))<span class="block text-xs font-semibold text-amber-700 no-underline">Lücke {{ $n($gaps[$t->id]) }} km davor</span>@endif</td>
                        <td class="whitespace-nowrap p-2 font-semibold">{{ $t->distance() !== null ? $n($t->distance()).' km' : 'unterwegs' }}</td>
                        <td class="p-2">{{ $t->origin }} → {{ $t->destination ?? '…' }}</td>
                        <td class="p-2">{{ $why($t) }}</td>
                        <td class="p-2">{{ $t->driver->name }}</td>
                        <td class="whitespace-nowrap p-2 text-xs">
                            @if($t->isOpen())<a href="{{ route('fahrtenbuch.trip', ['fahrt' => $t->id]) }}" class="font-semibold text-fw-red underline">beenden</a>
                            @elseif($canManage)<a href="{{ route('fahrtenbuch.trip', ['fahrt' => $t->id, 'korrigieren' => 1]) }}" class="text-fw-navy underline">korrigieren</a>
                            @else<a href="{{ route('fahrtenbuch.trip', ['fahrt' => $t->id]) }}" class="text-gray-500 underline">ansehen</a>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-4 text-gray-500">Keine Fahrten in {{ $year }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <section class="space-y-2">
        <p class="text-sm font-semibold text-gray-900">Tanken {{ $year }}</p>
        <div class="divide-y divide-gray-100 rounded-2xl border border-gray-100 bg-white shadow-sm">
            @forelse($fuel as $f)
                <div class="flex flex-wrap items-center justify-between gap-2 p-3 text-sm" wire:key="f-{{ $f->id }}">
                    <span>{{ $f->fueled_at->setTimezone('Europe/Berlin')->format('d.m.Y') }} · {{ $f->fuelLabel() }} {{ $f->liters() }}{{ $f->full_tank ? ' (voll)' : '' }}{{ $f->km ? ' · '.$n($f->km).' km' : '' }}<span class="text-xs text-gray-500"> · {{ $f->user?->name }}{{ $f->station ? ' · '.$f->station : '' }}</span></span>
                    <span class="flex items-center gap-3">{{ $f->cost() }}@if($f->receipt_mime)<a href="{{ route('fahrtenbuch.receipt', $f) }}" target="_blank" class="text-xs text-fw-navy underline">Beleg</a>@endif</span>
                </div>
            @empty
                <p class="p-3 text-sm text-gray-500">Kein Tanken eingetragen.</p>
            @endforelse
        </div>
        @if($consumption->isNotEmpty())
            <p class="text-xs text-gray-500">Verbrauch (voll bis voll): @foreach($consumption as $c){{ $c['to']->fueled_at->setTimezone('Europe/Berlin')->format('d.m.') }} {{ str_replace('.', ',', (string) $c['per100']) }} l/100 km{{ $loop->last ? '' : ' · ' }}@endforeach</p>
        @endif
    </section>
</div>
