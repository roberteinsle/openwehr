{{--
    Camera button and picture for QR codes and barcodes (resources/js/camera-scanner.js).
    $method: Livewire method of the page that takes the code; $continuous: the camera stays on, code after code.
--}}
@php($continuous ??= false)
<div wire:ignore x-data="cameraScanner({ continuous: @js($continuous), send: (code) => $wire.{{ $method }}(code) })" class="scroll-mt-20 space-y-2">
    <button type="button" x-show="state === 'idle'" x-on:click="start()"
            class="flex min-h-12 w-full items-center justify-center gap-2 rounded-lg bg-fw-navy px-4 py-2 text-base font-semibold text-white">
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z"/></svg>
        Mit der Kamera scannen
    </button>
    <div x-show="state !== 'idle'" x-cloak class="relative h-[clamp(13rem,36svh,22rem)] overflow-hidden rounded-xl bg-fw-navy text-white">
        <video x-ref="video" playsinline muted aria-label="Kamerabild" class="h-full w-full object-cover"></video>
        <div x-show="state === 'running'" class="pointer-events-none absolute inset-x-[8%] inset-y-[14%] rounded-xl border-4 transition-colors"
             x-bind:class="{ found: 'border-green-400', again: 'border-amber-400', unknown: 'border-red-500' }[result] ?? 'border-white/90'"></div>
        <p x-show="state !== 'running'" class="absolute inset-0 flex items-center justify-center bg-fw-navy p-4 text-center" role="status"
           x-text="state === 'found' ? 'Code erkannt, wird geöffnet …' : 'Kamera startet …'"></p>
        <div class="absolute inset-x-3 bottom-3 flex justify-between gap-3">
            <button type="button" x-show="state !== 'found'" x-on:click="stop()" class="min-h-11 rounded-full bg-black/65 px-4 text-sm font-semibold">Kamera aus</button>
            <button type="button" x-show="torch" x-on:click="toggleTorch()" x-bind:aria-pressed="torchOn" class="min-h-11 rounded-full px-4 text-sm font-semibold"
                    x-bind:class="torchOn ? 'bg-white text-fw-navy' : 'bg-black/65'">Licht</button>
        </div>
    </div>
    <p x-show="error" x-cloak x-text="error" role="alert" class="text-sm text-red-700"></p>
</div>
