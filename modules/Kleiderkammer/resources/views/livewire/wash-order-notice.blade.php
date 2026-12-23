<div>
    @if($flash)
        <p class="{{ $childId ? 'mb-3' : 'mb-4' }} rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">{{ $flash }}</p>
    @endif
    @if($orders->isNotEmpty())
        <div class="{{ $childId ? '' : 'mb-4 ' }}rounded-2xl border border-amber-200 bg-amber-50 p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="font-semibold text-amber-900">Bitte waschen</h2>
                    <p class="text-sm text-amber-800">
                        {{ $childId ? 'Diese Teile sollen zuhause gewaschen werden. Meldet bitte, wenn es erledigt ist.' : 'Diese Teile sollst du zuhause waschen. Melde bitte, wenn es erledigt ist.' }}
                    </p>
                </div>
                @if($orders->count() > 1)
                    <button type="button" wire:click="washed" class="inline-flex items-center rounded-lg bg-fw-red px-3 py-1.5 text-sm font-semibold text-white hover:bg-fw-red-dark">
                        Alle gewaschen
                    </button>
                @endif
            </div>
            <ul class="mt-3 divide-y divide-amber-200">
                @foreach($orders as $order)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="wash-order-{{ $order->id }}">
                        <span class="min-w-0 text-sm">
                            <span class="block font-medium text-gray-900">{{ $order->item_label }}</span>
                            <span class="block text-xs text-gray-600">
                                {{ $order->requester?->name ?? 'Die Wehr' }} · {{ $order->created_at->setTimezone('Europe/Berlin')->format('d.m.Y') }}
                                @if($order->body !== '') · {{ $order->body }} @endif
                            </span>
                        </span>
                        <button type="button" wire:click="washed({{ $order->id }})" class="inline-flex items-center rounded-lg border border-fw-red px-3 py-1 text-sm font-semibold text-fw-red hover:bg-red-50">
                            Gewaschen
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
