<div id="passkeys" class="scroll-mt-24 space-y-3 rounded-2xl border border-gray-200 bg-white p-5" data-profile-passkeys x-data="passkeyRegister">
    <div>
        <p class="text-sm font-semibold text-gray-900">Passkeys</p>
        <p class="text-xs text-gray-500">Mit einem Passkey meldest du dich per Fingerabdruck, Gesicht oder Geräte-PIN an – ohne Login-Link aus dem Postfach. Der Login-Link und der Code funktionieren weiterhin.</p>
    </div>

    @if(session('passkey_status'))<p class="text-xs text-green-700">{{ session('passkey_status') }}</p>@endif
    @error('passkey')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
    <p x-show="error" x-text="error" x-cloak class="text-xs text-red-600"></p>

    @if($passkeys->isNotEmpty())
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach($passkeys as $passkey)
                <li class="flex items-center justify-between gap-2 py-1.5" wire:key="passkey-{{ $passkey->id }}">
                    <span class="text-gray-700">{{ $passkey->name }}
                        <span class="block text-xs text-gray-400">
                            @if($passkey->authenticator && $passkey->authenticator !== $passkey->name){{ $passkey->authenticator }} · @endif
                            seit {{ $passkey->created_at->setTimezone('Europe/Berlin')->format('d.m.Y') }}@if($passkey->last_used_at), zuletzt {{ $passkey->last_used_at->setTimezone('Europe/Berlin')->format('d.m.Y, H:i') }} Uhr @endif
                        </span>
                    </span>
                    @unless($impersonating)
                        <button type="button" wire:click="remove({{ $passkey->id }})" wire:confirm="Passkey entfernen?\nMit „{{ $passkey->name }}“ geht das Anmelden dann nicht mehr. Per Login-Link oder mit einem anderen Passkey schon." data-confirm-button="Passkey entfernen" data-confirm-danger
                                class="text-xs text-red-600 underline">Entfernen</button>
                    @endunless
                </li>
            @endforeach
        </ul>
    @endif

    @if($impersonating)
        <p class="text-xs text-gray-500">In der Ansicht als Kamerad lassen sich keine Passkeys einrichten oder entfernen.</p>
    @elseif($available)
        <div x-show="supported" class="space-y-2">
            <label for="passkey-name" class="block text-xs font-medium text-gray-700">Name (z. B. „Handy“ oder „Laptop“)</label>
            <input wire:model="name" id="passkey-name" type="text" maxlength="{{ \App\Services\PasskeyService::NAME_MAX }}" placeholder="Handy"
                   class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm focus:border-transparent focus:outline-none focus:ring-2 focus:ring-fw-red">
            @error('name')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            <button type="button" @click="add()" :disabled="busy"
                    class="w-full rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50 disabled:opacity-50">
                Passkey auf diesem Gerät einrichten
            </button>
        </div>
        <p x-show="!supported" x-cloak class="text-xs text-gray-500">Dieser Browser kann keine Passkeys.</p>
    @endif
</div>
