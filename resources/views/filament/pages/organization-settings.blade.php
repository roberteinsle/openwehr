<x-filament-panels::page>
    <form wire:submit="save" style="display: grid; gap: 1.5rem;">
        {{ $this->form }}

        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem;">
            <x-filament::button type="submit">
                Speichern
            </x-filament::button>

            @if(app(\App\Services\OrganizationSettings::class)->logoUrl())
                <x-filament::button
                    wire:click="deleteLogo"
                    color="danger"
                    outlined
                >
                    Logo entfernen
                </x-filament::button>
            @endif
        </div>
    </form>

    @if(app(\App\Services\OrganizationSettings::class)->logoUrl())
        <div style="margin-top: 1.5rem;">
            <p style="font-size: 0.875rem; opacity: 0.7; margin-bottom: 0.5rem;">Aktuelles Logo:</p>
            <img src="{{ app(\App\Services\OrganizationSettings::class)->logoUrl() }}"
                 alt="Wehr-Logo"
                 style="height: 4rem; width: auto; object-fit: contain;" />
        </div>
    @endif

    {{-- Dienste: API keys for Google Maps and OpenRouter --}}
    <div style="margin-top: 2.5rem;">
        <h2 style="font-size: 1.125rem; font-weight: 600; margin-bottom: 1rem;">Dienste</h2>
        <form wire:submit="saveServices" style="display: grid; gap: 1.5rem;">
            {{ $this->servicesForm }}

            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem;">
                <x-filament::button type="submit">
                    Dienste speichern
                </x-filament::button>

                <x-filament::button type="button" color="gray" wire:click="testGoogleMaps" wire:loading.attr="disabled" wire:target="testGoogleMaps">
                    Google Maps testen
                </x-filament::button>

                <x-filament::button type="button" color="gray" wire:click="testOpenRouter" wire:loading.attr="disabled" wire:target="testOpenRouter">
                    OpenRouter testen
                </x-filament::button>
            </div>
        </form>
    </div>
</x-filament-panels::page>
