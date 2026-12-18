{{-- Start page, under the Mitteilungen: the warnings in force, the highest first --}}
<section>
    <a href="{{ route('warnungen.index') }}" class="block rounded-2xl border-2 {{ $warnings->first()->level >= 3 ? 'border-red-300 bg-red-50 hover:border-red-400' : 'border-orange-200 bg-orange-50 hover:border-orange-300' }} p-4 shadow-sm">
        <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-red-800">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
            {{ $warnings->count() === 1 ? 'Amtliche Warnung' : $warnings->count().' amtliche Warnungen' }}
        </p>
        <ul class="mt-2 space-y-2">
            @foreach($warnings->take(3) as $warning)
                <li>
                    <div class="flex flex-wrap items-center gap-2">
                        @include('warnungen::partials.level', ['warning' => $warning])
                        <span class="text-xs text-gray-600">{{ $warning->sourceLabel() }}@if($warning->expires_at) · bis {{ $warning->expires_at->timezone('Europe/Berlin')->format('d.m. H:i') }} Uhr @endif</span>
                    </div>
                    <p class="mt-1 text-sm font-semibold text-gray-900">{{ $warning->title }}</p>
                </li>
            @endforeach
        </ul>
        @if($warnings->count() > 3)
            <p class="mt-2 text-sm text-gray-700">und {{ $warnings->count() - 3 }} weitere</p>
        @endif
        <p class="mt-2 text-sm text-red-800 underline">Details und Hinweise</p>
    </a>
</section>
