{{-- The issued items with Wäsche and Mängel: "Meine Ausrüstung" of the Kamerad, and the child's in the Eltern-Bereich ($childId) --}}
@php($childId ??= null)
    @if($items->isEmpty())
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 text-sm text-gray-600">
            {{ $childId ? 'Zurzeit ist keine Ausrüstung ausgegeben.' : 'Dir ist zurzeit keine Ausrüstung ausgegeben.' }}
        </div>
    @else
        {{-- Parents have it on top of the page in "Zu erledigen" --}}
        @if($childId === null)
            <livewire:kleiderkammer.wash-order-notice key="wash-order-own" />
        @endif

        <livewire:kleiderkammer.washing-request-form :child-id="$childId" :key="'wash-'.($childId ?? 'own')" />

        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm divide-y divide-gray-100">
            @foreach($items as $issued)
                @php($type = $issued->item?->itemType ?? $issued->itemType)
                @php($size = $issued->item?->size ?? $issued->size)
                @php($group = $issued->item?->group ?? $issued->group)
                <div class="p-4" x-data="{ open: false }">
                    <button type="button" class="flex w-full items-start justify-between gap-4 text-left"
                            x-on:click="open = ! open" x-bind:aria-expanded="open">
                        <span class="min-w-0">
                            <span class="block font-semibold text-gray-900">
                                {{ $type?->name ?? 'Unbekannter Artikel' }}
                                @if($issued->quantity > 1)<span class="text-gray-500 font-normal">× {{ $issued->quantity }}</span>@endif
                            </span>
                            <span class="block text-sm text-gray-500 mt-0.5">
                                {{ collect([$group?->name, $size ? 'Größe '.$size->name : null])->filter()->implode(' · ') }}
                                @if(($size || $group) && $issued->item) · @endif
                                @if($issued->item)<span class="font-mono">{{ $issued->item->code }}</span>@endif
                            </span>
                        </span>
                        <span class="shrink-0 text-right text-sm text-gray-500 whitespace-nowrap">
                            <span class="block">seit {{ $issued->issued_at->setTimezone('Europe/Berlin')->format('d.m.Y') }}</span>
                            @if($issued->messages->contains(fn ($m) => $m->isWashOrder() && ! $m->isHandled()))<span class="block text-xs font-semibold text-amber-700">Bitte waschen</span>
                            @elseif($issued->messages->contains(fn ($m) => $m->isWashing() && ! $m->isHandled()))<span class="block text-xs text-amber-700">Wäsche angefordert</span>@endif
                            <span class="mt-1 inline-flex items-center gap-1 rounded-lg border border-fw-red px-2 py-1 text-xs font-semibold text-fw-red">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 6a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 6Zm0 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"/></svg>
                                Mangel melden
                            </span>
                        </span>
                    </button>
                    <div x-show="open" x-cloak>
                        <livewire:kleiderkammer.equipment-message-form :issued-item-id="$issued->id" :child-id="$childId" :key="'msg-'.$issued->id" />
                    </div>
                </div>
            @endforeach
        </div>
    @endif

