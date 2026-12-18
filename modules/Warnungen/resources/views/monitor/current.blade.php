{{-- Wachen-Monitor: the warnings in force, the highest first --}}
@php($count = ['full' => 6, 'half' => 4, 'third' => 4, 'quarter' => 2][$size] ?? 2)
@forelse($warnings->take($count) as $warning)
    <div @class(['mt-3 first:mt-0 rounded-xl px-4 py-3', 'bg-[#ed1c1c]/25 border border-[#ed1c1c]/60' => $warning->level >= 3, 'bg-white/5' => $warning->level < 3])>
        <p class="text-sm font-semibold uppercase text-white/70">{{ $warning->levelLabel() }} · {{ $warning->sourceLabel() }}@if($warning->expires_at) · bis {{ $warning->expires_at->timezone('Europe/Berlin')->format('d.m. H:i') }} Uhr @endif</p>
        <p class="mt-1 text-xl font-bold">{{ $warning->title }}</p>
        @if($size !== 'quarter' && $warning->instruction)
            <p class="mt-1 text-lg text-white/80">{{ \Illuminate\Support\Str::limit($warning->instruction, $size === 'full' ? 300 : 160) }}</p>
        @endif
    </div>
@empty
    <p class="text-xl text-white/60">Keine amtlichen Warnungen.</p>
@endforelse
