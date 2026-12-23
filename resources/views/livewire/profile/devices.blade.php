<div class="space-y-3 rounded-2xl border border-gray-200 bg-white p-5" data-profile-devices>
    <div>
        <p class="text-sm font-semibold text-gray-900">Angemeldete Geräte</p>
        <p class="text-xs text-gray-500">Handy verloren oder verkauft? Hier meldest du dich überall sonst ab – auch Push-Benachrichtigungen gehen dann nur noch an dieses Gerät.</p>
    </div>

    @if($devices->isNotEmpty())
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach($devices as $device)
                <li class="flex items-center justify-between gap-2 py-1.5" wire:key="device-{{ $loop->index }}">
                    <span class="text-gray-700">{{ $device['device'] }}
                        @if($device['current'])<span class="ml-1 inline-flex items-center rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">Dieses Gerät</span>@endif
                    </span>
                    <span class="text-xs text-gray-400">zuletzt {{ $device['last_active']->setTimezone('Europe/Berlin')->format('d.m.Y, H:i') }} Uhr</span>
                </li>
            @endforeach
        </ul>
    @endif

    @if($impersonating)
        <p class="text-xs text-gray-500">In der Ansicht als Kamerad lässt sich das nicht auslösen.</p>
    @else
        <button type="button" wire:click="endOthers" wire:confirm="Auf allen anderen Geräten abmelden?\nDort musst du dich danach neu anmelden." data-confirm-button="Andere abmelden" data-confirm-danger
                class="w-full rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50">
            Auf allen anderen Geräten abmelden
        </button>
    @endif
</div>
