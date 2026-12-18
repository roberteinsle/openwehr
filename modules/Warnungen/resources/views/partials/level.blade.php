{{-- The level of a warning as a coloured chip --}}
<span class="inline-block rounded px-2 py-0.5 text-xs font-semibold uppercase tracking-wide {{ $warning->levelClasses() }}">{{ $warning->levelLabel() }}</span>
