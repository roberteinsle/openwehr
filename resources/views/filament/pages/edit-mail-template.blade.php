<x-filament-panels::page>
    <style>
        .mt-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; align-items: start; }
        .mt-form { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; }
        .mt-label { font-size: .8rem; color: #6b7280; }
        .mt-subject { font-weight: 600; overflow-wrap: anywhere; }
        .mt-frame { width: 100%; height: 34rem; border: 1px solid rgb(0 0 0 / .1); border-radius: .6rem; background: #fff; margin-top: .75rem; }
        .mt-bell { margin-top: 1rem; font-size: .9rem; overflow-wrap: anywhere; }
        .dark .mt-label { color: #a1a1aa; }
        @media (min-width: 1280px) {
            .mt-grid { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
            .mt-preview { position: sticky; top: 5rem; }
        }
    </style>
    <div class="mt-grid">
        <form wire:submit="save" class="mt-form">
            {{ $this->form }}

            <div>
                <x-filament::button type="submit">Speichern</x-filament::button>
            </div>
        </form>

        <div class="mt-preview">
            <x-filament::section heading="Vorschau" description="Mit Musterdaten, auch bevor du speicherst.{{ $fixed ? ' Hinweise unter dem Button sind fest.' : '' }}">
                <p class="mt-label">Betreff</p>
                <p class="mt-subject">{{ $subject }}</p>
                <iframe class="mt-frame" sandbox="" title="Vorschau der E-Mail" srcdoc="{{ $html }}"></iframe>
                @if($bell !== null)
                    <div class="mt-bell">
                        <p class="mt-label">In der Glocke und als Push</p>
                        <p class="mt-subject">{{ $subject }}</p>
                        <p>{{ $bell }}</p>
                    </div>
                @endif
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
