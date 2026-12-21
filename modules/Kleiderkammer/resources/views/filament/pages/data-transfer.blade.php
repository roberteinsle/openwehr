<x-filament-panels::page>
    <div style="display: grid; gap: 1.5rem;">
        {{-- Export --}}
        <x-filament::section>
            <x-slot name="heading">Export</x-slot>
            <x-slot name="description">Wähle aus, was in die JSON-Datei kommen soll.</x-slot>

            <form wire:submit="export" style="display: grid; gap: 1.5rem;">
                {{ $this->exportForm }}

                <div>
                    <x-filament::button type="submit" icon="heroicon-o-arrow-down-tray" wire:loading.attr="disabled" wire:target="export">
                        Exportieren
                    </x-filament::button>
                </div>
            </form>
        </x-filament::section>

        {{-- Import --}}
        <x-filament::section>
            <x-slot name="heading">Import</x-slot>
            <x-slot name="description">
                Daten aus einem früheren Export oder aus dem alten Kleiderkammer-System importieren.
                Bestehende Datensätze werden per Upsert aktualisiert – nichts wird gelöscht.
            </x-slot>

            <form wire:submit="import" style="display: grid; gap: 1.5rem;">
                {{ $this->importForm }}

                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem;">
                    <x-filament::button type="submit" icon="heroicon-o-arrow-up-tray">
                        Jetzt importieren
                    </x-filament::button>
                </div>
            </form>
        </x-filament::section>
    </div>
</x-filament-panels::page>
