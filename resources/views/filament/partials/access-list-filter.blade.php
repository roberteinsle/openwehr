{{-- Search and filters above the lists of App\Filament\Concerns\FiltersAccessList; $states only on the page of the Jugend --}}
<div class="ya-filter" role="search">
    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass" class="ya-filter-search">
        <x-filament::input type="search" wire:model.live.debounce.300ms="search" maxlength="100" :placeholder="$placeholder" :aria-label="$placeholder" />
    </x-filament::input.wrapper>
    @isset($states)
        <x-filament::input.wrapper>
            <x-filament::input.select wire:model.live="state" aria-label="Stand">
                <option value="">Jeder Stand</option>
                @foreach($states as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    @endisset
    @if($groupOptions->count() > 1)
        <x-filament::input.wrapper>
            <x-filament::input.select wire:model.live="group" aria-label="{{ \App\Support\Terms::word('abteilung') }}">
                <option value="">Alle @term('abteilungen')</option>
                @foreach($groupOptions as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    @endif
    @if($filtered)
        <x-filament::button color="gray" wire:click="resetFilters">Zurücksetzen</x-filament::button>
    @endif
</div>
