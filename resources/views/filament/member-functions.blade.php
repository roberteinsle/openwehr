{{-- Funktionen of a Kamerad in the list: one line per function, its sub-functions as badges (MemberFunction::byParent) --}}
@php($groups = $getState() ?? [])
<div style="display: grid; gap: .375rem; min-width: 16rem; padding: .75rem; white-space: normal;">
    @forelse ($groups as $parent => $names)
        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: .25rem .375rem;">
            @if ($parent !== '')
                <span style="font-size: .75rem; opacity: .65;">{{ $parent }}:</span>
            @endif
            @foreach ($names as $name)
                <x-filament::badge color="gray" size="sm">{{ $name }}</x-filament::badge>
            @endforeach
        </div>
    @empty
        <span style="opacity: .5;">–</span>
    @endforelse
</div>
