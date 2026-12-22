{{-- One module part of the Eltern-Bereich (ParentRegistry::section) --}}
<section class="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm" wire:key="s-{{ $section['component'] }}">
    <h2 class="mb-3 text-base font-semibold text-gray-900">{{ $section['title'] }}</h2>
    @livewire($section['component'], ['childId' => $child->id], key('p-'.$child->id.'-'.$section['component']))
</section>
