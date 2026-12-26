{{--
    Picker for several Kameraden: search by name, tick, and the picked ones stand on top as chips.
    Used instead of a select with several choices, where a plain click on a PC drops everyone picked before.
    $model  = Livewire property holding the selected ids (e.g. "inviteeIds", "form.user_ids")
    $people = names by id, in the order to show
    $label  = heading (optional; without one pass $name for screen readers), $hint = small text below (optional)
    The names are read from the rows, not from x-data, so a list that changes after a request stays right.
--}}
@php($pickerId = 'pp-'.str_replace('.', '-', $model))
<div class="text-sm text-gray-700" role="group" aria-label="{{ $label ?? $name ?? 'Kameraden' }}" data-people-picker="{{ $model }}"
     x-data="{
        q: '',
        fold(s) { return String(s ?? '').toLowerCase().replace(/ß/g, 'ss').normalize('NFD').replace(/[\u0300-\u036f]/g, '') },
        hit(name) { return this.fold(this.q).split(/\s+/).every(word => this.fold(name).includes(word)) },
        rows() { return [...this.$root.querySelectorAll('[data-person]')] },
        selected() {
            const ids = (this.$wire.$get('{{ $model }}') ?? []).map(String);
            return this.rows().filter(row => ids.includes(row.dataset.person)).map(row => ({ id: row.dataset.person, name: row.dataset.name }));
        },
        remove(id) { this.$wire.$set('{{ $model }}', (this.$wire.$get('{{ $model }}') ?? []).filter(other => String(other) !== id), false) },
        none() { return this.q.trim() !== '' && ! this.rows().some(row => this.hit(row.dataset.name)) },
     }">
    <div class="mb-1 flex flex-wrap items-center gap-x-3 gap-y-1">
        @isset($label)<p class="font-medium text-gray-700">{{ $label }}</p>@endisset
        <span class="rounded-full bg-fw-red/10 px-2 py-0.5 text-xs font-medium text-fw-red" x-show="selected().length" x-cloak x-text="selected().length + ' ausgewählt'" aria-live="polite"></span>
        <button type="button" class="py-1 text-xs text-gray-500 underline hover:text-gray-700" x-show="selected().length" x-cloak x-on:click="$wire.$set('{{ $model }}', [], false)">Auswahl leeren</button>
    </div>
    <div class="mb-2 flex flex-wrap gap-1.5" x-show="selected().length" x-cloak>
        <template x-for="person in selected()" x-bind:key="person.id">
            <button type="button" x-on:click="remove(person.id)" x-bind:aria-label="person.name + ' entfernen'"
                    class="inline-flex min-h-9 max-w-full items-center gap-1.5 rounded-full bg-fw-navy/10 px-3 py-1 text-left font-medium text-fw-navy hover:bg-fw-navy/20">
                <span class="min-w-0 break-words" x-text="person.name"></span><span aria-hidden="true">×</span>
            </button>
        </template>
    </div>
    <div class="overflow-hidden rounded-lg border border-gray-300 bg-white">
        @if(count($people) > 6)
            <input type="search" id="{{ $pickerId }}-search" x-model="q" x-on:keydown.enter.prevent autocomplete="off" placeholder="Name suchen …" aria-label="Kameraden suchen"
                   class="w-full border-0 border-b border-gray-200 px-3 py-2.5 text-sm focus:ring-2 focus:ring-inset focus:ring-fw-red">
        @endif
        <div class="max-h-60 divide-y divide-gray-100 overflow-y-auto overscroll-contain">
            @forelse($people as $id => $personName)
                <label class="flex min-h-11 cursor-pointer items-center gap-3 px-3 py-2 hover:bg-gray-50" wire:key="{{ $pickerId }}-{{ $id }}"
                       data-person="{{ $id }}" data-name="{{ $personName }}" x-show="hit($el.dataset.name)">
                    <input type="checkbox" value="{{ $id }}" wire:model="{{ $model }}" class="h-5 w-5 shrink-0 rounded border-gray-300 text-fw-red focus:ring-fw-red">
                    <span class="min-w-0 break-words text-gray-900">{{ $personName }}</span>
                </label>
            @empty
                <p class="px-3 py-2.5 text-gray-500">Noch keine Kameraden zur Auswahl.</p>
            @endforelse
            <p class="px-3 py-2.5 text-gray-500" x-show="none()" x-cloak>Niemand mit diesem Namen gefunden.</p>
        </div>
    </div>
    @isset($hint)<p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>@endisset
</div>
