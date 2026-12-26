@php
    $item = $this->item;
    $issuance = $this->issuance();
    $view = match (true) { $item !== null => 'item', $this->unknown !== null => 'unknown', default => 'scan' };
    $date = fn ($at) => $at->setTimezone('Europe/Berlin')->format('d.m.Y');
@endphp
<x-filament-panels::page>
    {{-- The panel has no Tailwind of the app: everything here is local CSS --}}
    <style>
        .kk { max-width: 32rem; width: 100%; margin: 0 auto; display: flex; flex-direction: column; gap: 1rem; }
        .kk [hidden] { display: none !important; }
        .kk-muted { color: #6b7280; font-size: .875rem; }
        .kk-error { color: #b91c1c; font-size: .875rem; }
        .kk-btn { display: flex; align-items: center; justify-content: center; gap: .5rem; width: 100%; min-height: 3.25rem; padding: .75rem 1rem; border-radius: .75rem; border: 1px solid transparent; font-size: 1.0625rem; font-weight: 600; text-align: center; cursor: pointer; }
        .kk-btn:disabled { opacity: .6; cursor: default; }
        .kk-btn:focus-visible, .kk-field:focus-visible { outline: 3px solid #1B2645; outline-offset: 2px; }
        .kk-main { background: #C82408; color: #fff; }
        .kk-second { background: #fff; color: #1B2645; border-color: #9ca3af; }
        .kk-more { display: flex; flex-wrap: wrap; gap: .25rem 1.5rem; align-items: center; }
        .kk .kk-more a, .kk .kk-more .fi-link { margin: 0; min-height: 2.75rem; display: inline-flex; align-items: center; font-size: .9375rem; font-weight: 500; }
        .kk .kk-more .fi-link-label { align-self: center; }
        .kk-more > a { color: #1B2645; text-decoration: underline; }
        .kk .fi-select-input-btn { min-height: 3rem; font-size: 1rem; }

        /* Camera: the whole picture fits on the screen of a phone, below the heading */
        #kk-camera { position: relative; height: clamp(15rem, 48svh, 26rem); border-radius: 1rem; overflow: hidden; background: #1B2645; color: #fff; }
        .kk:not([data-view='scan']) .kk-scan-only { display: none; }
        #kk-video { width: 100%; height: 100%; object-fit: cover; display: block; }
        .kk-frame { position: absolute; inset: 14% 8%; border: 3px solid rgb(255 255 255 / .9); border-radius: 1rem; pointer-events: none; }
        .kk-over { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .75rem; padding: 1.5rem; text-align: center; background: #1B2645; }
        .kk-tools { position: absolute; left: .75rem; right: .75rem; bottom: .75rem; display: flex; justify-content: space-between; gap: .75rem; }
        .kk-tool { min-height: 2.75rem; padding: 0 1rem; border-radius: 9999px; background: rgb(0 0 0 / .65); color: #fff; font-weight: 600; font-size: .9375rem; }
        .kk-tool[aria-pressed='true'] { background: #fff; color: #1B2645; }
        #kk-camera:not([data-state='running']) :is(.kk-frame, .kk-tools) { display: none; }
        #kk-camera[data-state='running'] .kk-over { display: none; }
        #kk-camera:not([data-state='idle']) [data-kk-start], #kk-camera:not([data-state='starting']) .kk-starting { display: none; }

        .kk-typed { display: flex; gap: .5rem; }
        .kk-label { display: block; font-size: .875rem; font-weight: 500; margin-bottom: .35rem; }
        .kk-field { flex: 1; min-width: 0; height: 3rem; padding: 0 .75rem; border: 1px solid #9ca3af; border-radius: .75rem; background: #fff; color: #111827; font-size: 1rem; }
        .kk-typed .kk-btn { width: auto; min-height: 3rem; padding: 0 1.25rem; font-size: 1rem; }

        /* The piece: what matters is big and on top */
        .kk-card { border-radius: 1rem; padding: 1.25rem; background: #1B2645; color: #fff; }
        .kk-card.is-out { background: #4b5563; }
        .kk-card p { margin: 0; }
        .kk-card .kk-state { font-size: 1.75rem; line-height: 1.2; font-weight: 700; margin: .25rem 0; overflow-wrap: anywhere; }
        .kk-code { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline; gap: .25rem 1rem; padding: .85rem 1.25rem; border-radius: 1rem; background: #fff; border: 1px solid rgb(0 0 0 / .08); }
        .kk-code b { font-family: ui-monospace, monospace; font-size: 1.375rem; overflow-wrap: anywhere; }
        .kk-done { display: flex; align-items: center; gap: .5rem; padding: .75rem 1rem; border-radius: .75rem; background: #dcfce7; color: #14532d; font-weight: 600; }
        .kk-list { margin: 0; padding: 0 1.25rem; list-style: none; border-radius: 1rem; background: #fff; border: 1px solid rgb(0 0 0 / .08); }
        .kk-list li { padding: .75rem 0; border-top: 1px solid rgb(0 0 0 / .08); }
        .kk-list li:first-child { border-top: 0; }
        .kk-h { font-weight: 600; margin: .5rem 0 0; }
        .kk-stack { display: flex; flex-direction: column; gap: .75rem; }
        .dark .kk-muted { color: #9ca3af; }
        .dark .kk-error { color: #fca5a5; }
        .dark .kk-second, .dark .kk-field, .dark .kk-code, .dark .kk-list { background: #18181b; color: #f9fafb; border-color: rgb(255 255 255 / .2); }
        .dark .kk-list li { border-color: rgb(255 255 255 / .1); }
        .dark .kk-more > a { color: #e5e7eb; }
    </style>

    <div class="kk" id="kk-scan" data-view="{{ $view }}">
        {{-- Stays in the page all the time: the camera restarts without a new page and a new permission prompt --}}
        <div class="kk-scan-only kk-stack" wire:ignore>
            <div id="kk-camera" data-state="idle">
                <video id="kk-video" playsinline muted aria-label="Kamerabild"></video>
                <div class="kk-frame"></div>
                <div class="kk-over">
                    <p>QR-Code oder Strichcode vom Etikett ins Bild halten.</p>
                    <button type="button" class="kk-btn kk-main" data-kk-start>
                        <x-filament::icon icon="heroicon-o-camera" style="width:1.5rem;height:1.5rem" /> Kamera starten
                    </button>
                    <p class="kk-starting">Kamera startet …</p>
                    <p id="kk-scan-status" role="status" hidden></p>
                </div>
                <div class="kk-tools">
                    <button type="button" class="kk-tool" data-kk-stop>Kamera aus</button>
                    <button type="button" class="kk-tool" id="kk-torch" aria-pressed="false" hidden>Licht</button>
                </div>
            </div>
            <p id="kk-scan-error" class="kk-error" role="alert" hidden></p>
        </div>

        @if($view === 'scan')
            <form wire:submit="openTyped" class="kk-scan-only" wire:key="typed">
                <label for="kk-typed" class="kk-label">Oder Code eintippen</label>
                <div class="kk-typed">
                    <input type="text" id="kk-typed" class="kk-field" wire:model="typed" maxlength="200" autocomplete="off" autocapitalize="characters" spellcheck="false"
                           placeholder="z. B. WEHREJA0001" @error('typed') aria-invalid="true" aria-describedby="kk-typed-error" @enderror>
                    <button type="submit" class="kk-btn kk-second" wire:loading.attr="disabled" wire:target="openTyped">Öffnen</button>
                </div>
                @error('typed')<p id="kk-typed-error" class="kk-error">{{ $message }}</p>@enderror
            </form>
        @elseif($view === 'unknown')
            <div class="kk-stack" wire:key="unknown">
                <div class="kk-card is-out">
                    <p>Unbekannter Code</p>
                    <p class="kk-state">{{ \Illuminate\Support\Str::limit($this->unknown, 60) }}</p>
                    <p>{{ $this->canCreateUnknown() ? 'Dazu gibt es noch kein Teil. Vergleiche den Code mit dem Etikett.' : 'Das ist kein Code der Kleiderkammer.' }}</p>
                </div>
                <button type="button" class="kk-btn kk-main" data-kk-next wire:click="next">Noch einmal scannen</button>
                @if($this->canCreateUnknown())
                    <a href="{{ $this->createUrl() }}" class="kk-btn kk-second">Als neues Teil anlegen</a>
                @endif
            </div>
        @else
            <div class="kk-stack" wire:key="item-{{ $item->id }}">
                @if($this->done)
                    <p class="kk-done" role="status"><x-filament::icon icon="heroicon-o-check-circle" style="width:1.5rem;height:1.5rem;flex:none" /> {{ $this->done }}</p>
                @endif

                <div @class(['kk-card', 'is-out' => $item->trashed() || $item->isRetired()])>
                    <p>{{ collect([$item->itemType?->name ?? 'Unbekannter Artikel', $item->group?->name, $item->size ? 'Größe '.$item->size->name : null])->filter()->implode(' · ') }}</p>
                    <p class="kk-state">{{ $item->trashed() ? 'Archiviert' : ($issuance ? 'Bei '.($issuance->user->name ?? 'unbekannt') : $item->status->label()) }}</p>
                    @if($item->trashed())<p>Zählt nicht mehr zum Bestand. Wiederherstellen geht unter „Bearbeiten“.</p>
                    @elseif($item->isRetired())<p>Kann nicht mehr ausgegeben werden.</p>
                    @elseif($issuance)<p>seit {{ $date($issuance->issued_at) }}</p>
                    @elseif($item->isIssued())<p>Als ausgegeben geführt, aber bei keinem Kameraden eingetragen. Bitte einem Admin melden.</p>
                    @elseif($item->store)<p>{{ $item->store->name }}</p>@endif
                </div>

                <p class="kk-code"><span class="kk-muted">Code</span> <b>{{ $item->code }}</b></p>

                @if(! $item->trashed() && $item->isAvailable() && ! $this->done)
                    <form wire:submit="issue" class="kk-stack">
                        {{ $this->form }}
                        <button type="submit" class="kk-btn kk-main" wire:loading.attr="disabled" wire:target="issue">
                            <span wire:loading.remove wire:target="issue">{{ $this->chosenName() ? 'An '.$this->chosenName().' ausgeben' : 'Ausgeben' }}</span>
                            <span wire:loading wire:target="issue">Wird ausgegeben …</span>
                        </button>
                    </form>
                @elseif($issuance && ! $item->trashed() && ! $this->done)
                    <button type="button" class="kk-btn kk-main" wire:click="takeBack" wire:loading.attr="disabled" wire:target="takeBack">
                        <span wire:loading.remove wire:target="takeBack">Zurücknehmen</span>
                        <span wire:loading wire:target="takeBack">Wird zurückgenommen …</span>
                    </button>
                @endif

                <button type="button" @class(['kk-btn', 'kk-main' => $this->done, 'kk-second' => ! $this->done]) data-kk-next wire:click="next">
                    <x-filament::icon icon="heroicon-o-qr-code" style="width:1.5rem;height:1.5rem" /> Nächstes Teil
                </button>
                @if($this->done && $issuance)
                    <button type="button" class="kk-btn kk-second" wire:click="takeBack" wire:loading.attr="disabled" wire:target="takeBack">Doch zurücknehmen</button>
                @elseif($this->done && ! $item->trashed() && $item->isAvailable())
                    <button type="button" class="kk-btn kk-second" wire:click="again">Wieder ausgeben</button>
                @endif

                <div class="kk-more">
                    @if($issuance?->user)
                        <a href="{{ \Modules\Kleiderkammer\src\Filament\Resources\MemberResource::getUrl('edit', ['record' => $issuance->user]) }}">Zum Kameraden</a>
                    @endif
                    <a href="{{ \Modules\Kleiderkammer\src\Filament\Resources\ItemResource::getUrl('edit', ['record' => $item]) }}">Bearbeiten</a>
                    {{ $this->retireAction }}
                </div>

                @if(($movements = $this->movements())->isNotEmpty())
                    <h2 class="kk-h">Letzte Bewegungen</h2>
                    <ul class="kk-list">
                        @foreach($movements as $m)
                            <li wire:key="m-{{ $m->id }}">
                                {{ match ($m->kind) {
                                    'ausgabe' => 'Ausgegeben an '.($m->user_name ?? 'unbekannt'),
                                    'ruecknahme' => 'Zurückgenommen'.($m->user_name ? ' von '.$m->user_name : ''),
                                    'abgang' => 'Ausgemustert'.($m->user_name ? ' bei '.$m->user_name : ''),
                                    default => $m->kindLabel(),
                                } }}
                                <br><span class="kk-muted">{{ $date($m->created_at) }}{{ $m->by_name ? ' · gebucht von '.$m->by_name : '' }}{{ $m->reason ? ' · '.$m->reason : '' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
    </div>
</x-filament-panels::page>
