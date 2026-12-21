{{--
    Function picker, grouped by function with its sub-functions indented below.
    $model    = Livewire property holding the selected ids (e.g. "functionIds", "form.function_ids")
    $label    = heading (optional), $hint = small text below (optional)
    $children = false for pickers that offer top-level functions only (Mitteilungen, Unterweisungen)
    A ticked function includes its sub-functions (Audience / MemberFunction::idsWithChildren), so their boxes are
    shown as included and can't be ticked on their own while it is ticked.
--}}
@php
    $functionTree = \App\Models\MemberFunction::tree($children ?? true);
    $functionCount = collect($functionTree)->sum(fn ($f) => 1 + count($f['children']));
    $functionNames = array_map(fn ($f) => [$f['name'], ...array_column($f['children'], 'name')], $functionTree);
@endphp
@if($functionTree !== [])
    <div class="text-sm text-gray-700"
         x-data="{
            q: '',
            groups: @js($functionNames),
            fold(s) { return String(s ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '') },
            hit(names) { const q = this.fold(this.q).trim(); return q === '' || names.some(n => this.fold(n).includes(q)) },
            selected() { return (this.$wire.$get('{{ $model }}') ?? []).map(String) },
            on(id) { return this.selected().includes(String(id)) },
            none() { return ! this.groups.some(g => this.hit(g)) },
         }">
        <div class="mb-1 flex flex-wrap items-center gap-x-3 gap-y-1">
            @isset($label)<p class="font-medium text-gray-700">{{ $label }}</p>@endisset
            <span class="rounded-full bg-fw-red/10 px-2 py-0.5 text-xs font-medium text-fw-red" x-show="selected().length" x-cloak x-text="selected().length === 1 ? '1 ausgewählt' : selected().length + ' ausgewählt'"></span>
            <button type="button" class="text-xs text-gray-500 underline hover:text-gray-700" x-show="selected().length" x-cloak x-on:click="$wire.$set('{{ $model }}', [], false)">Auswahl leeren</button>
        </div>
        @if($functionCount > 8)
            <input type="search" x-model="q" placeholder="Funktion suchen …" aria-label="Funktion suchen" class="mb-2 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-fw-red focus:ring-fw-red sm:max-w-xs">
        @endif
        <div class="gap-2 sm:columns-2">
            @foreach($functionTree as $function)
                <div class="mb-2 break-inside-avoid rounded-lg border border-gray-200 bg-white px-3 py-2" x-show="hit(groups[{{ $loop->index }}])" wire:key="fp-{{ $model }}-{{ $function['id'] }}">
                    <label class="flex items-center gap-2 font-medium text-gray-900">
                        <input type="checkbox" value="{{ $function['id'] }}" wire:model="{{ $model }}" class="rounded border-gray-300 text-fw-red focus:ring-fw-red">
                        <span class="min-w-0 break-words">{{ $function['name'] }}</span>
                    </label>
                    @if($function['children'] !== [])
                        <p class="ml-6 text-xs text-gray-500" x-show="on({{ $function['id'] }})" x-cloak>mit allen Unterfunktionen</p>
                        <div class="mt-1 ml-2 space-y-1 border-l-2 border-gray-100 pl-4">
                            @foreach($function['children'] as $child)
                                <label class="flex items-center gap-2 text-gray-700" wire:key="fp-{{ $model }}-{{ $child['id'] }}"
                                       x-show="hit(@js([$function['name'], $child['name']]))"
                                       x-bind:class="on({{ $function['id'] }}) && 'opacity-50'">
                                    <input type="checkbox" value="{{ $child['id'] }}" wire:model="{{ $model }}" x-bind:disabled="on({{ $function['id'] }})" class="rounded border-gray-300 text-fw-red focus:ring-fw-red">
                                    <span class="min-w-0 break-words">{{ $child['name'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
        <p class="mt-2 text-sm text-gray-500" x-show="none()" x-cloak>Keine Funktion gefunden.</p>
        @isset($hint)<p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>@endisset
    </div>
@endif
