<div class="space-y-6">
    @if($flash)
        <p class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">{{ $flash }}</p>
    @endif

    <form wire:submit="send" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 space-y-4">
        @if($groups->count() > 1)
            <div>
                <label for="wash-group" class="block text-sm font-medium text-gray-700">@term('abteilung')</label>
                <select id="wash-group" wire:model.live="groupId" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm sm:w-auto">
                    <option value="">Alle</option>
                    @foreach($groups as $group)
                        <option value="{{ $group->id }}">{{ $group->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <fieldset>
            <div class="flex items-center justify-between gap-3">
                <legend class="text-sm font-medium text-gray-700">Wer</legend>
                @if($candidates->isNotEmpty())
                    <button type="button" wire:click="selectAll" class="text-sm font-semibold text-fw-red hover:underline">Alle auswählen</button>
                @endif
            </div>
            @if($candidates->isEmpty())
                <p class="mt-2 text-sm text-gray-500">Niemandem ist hier Ausrüstung ausgegeben.</p>
            @else
                <div class="mt-2 grid gap-1 sm:grid-cols-2">
                    @foreach($candidates as $member)
                        <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-gray-50" wire:key="wash-m-{{ $member->id }}">
                            <input type="checkbox" wire:model="members" value="{{ $member->id }}" class="rounded border-gray-300 text-fw-red">
                            <span>{{ $member->name }} <span class="text-gray-500">· {{ $issuedCount[$member->id] ?? 0 }} {{ ($issuedCount[$member->id] ?? 0) === 1 ? 'Teil' : 'Teile' }}</span></span>
                        </label>
                    @endforeach
                </div>
            @endif
            @error('members')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </fieldset>

        <fieldset>
            <legend class="text-sm font-medium text-gray-700">Was</legend>
            <div class="mt-2 space-y-1 text-sm">
                <label class="flex items-center gap-2"><input type="radio" wire:model.live="scope" value="all" class="text-fw-red"> Alle ausgegebenen Teile</label>
                <label class="flex items-center gap-2"><input type="radio" wire:model.live="scope" value="types" class="text-fw-red"> Nur bestimmte Artikel</label>
            </div>
            @if($scope === 'types')
                <div class="mt-2 grid gap-1 sm:grid-cols-2">
                    @foreach($itemTypes as $type)
                        <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-gray-50" wire:key="wash-t-{{ $type->id }}">
                            <input type="checkbox" wire:model="types" value="{{ $type->id }}" class="rounded border-gray-300 text-fw-red">
                            {{ $type->name }}
                        </label>
                    @endforeach
                </div>
                @error('types')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            @endif
        </fieldset>

        <div>
            <label for="wash-note" class="block text-sm font-medium text-gray-700">Hinweis (optional)</label>
            <textarea id="wash-note" wire:model="note" rows="2" maxlength="2000" placeholder="z. B. Bitte bis zum nächsten Dienst waschen, nicht in den Trockner."
                      class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-fw-red focus:ring-fw-red"></textarea>
            @error('note')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>

        <button type="submit" class="inline-flex items-center rounded-lg bg-fw-red px-4 py-2 text-sm font-semibold text-white hover:bg-fw-red-dark">
            Zum Waschen auffordern
        </button>
    </form>

    @if($orders->isNotEmpty())
        <section class="bg-white rounded-2xl border border-gray-100 shadow-sm">
            <h2 class="px-5 pt-4 font-semibold text-gray-900">Stand</h2>
            <p class="px-5 text-xs text-gray-500">Offene Aufforderungen und die der letzten 90 Tage</p>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach($candidates->whereIn('id', $orders->keys()) as $member)
                    @php($own = $orders[$member->id])
                    @php($open = $own->whereNull('handled_at')->count())
                    <li class="px-5 py-3" wire:key="wash-s-{{ $member->id }}">
                        <div class="flex items-center justify-between gap-3">
                            <span class="font-medium text-gray-900">{{ $member->name }}</span>
                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $open ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800' }}">
                                {{ $open ? $open.' offen' : 'gewaschen' }}
                            </span>
                        </div>
                        <ul class="mt-1 space-y-0.5 text-xs text-gray-600">
                            @foreach($own as $order)
                                <li>
                                    {{ $order->item_label }}:
                                    @if($order->isHandled())
                                        gewaschen am {{ $order->handled_at->setTimezone('Europe/Berlin')->format('d.m.Y') }}{{ $order->handled_by_name ? ', gemeldet von '.$order->handled_by_name : '' }}
                                    @else
                                        offen seit {{ $order->created_at->setTimezone('Europe/Berlin')->format('d.m.Y') }}
                                    @endif
                                    · aufgefordert von {{ $order->requester?->name ?? '–' }}
                                </li>
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
