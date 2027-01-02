{{-- Filament has no Tailwind utilities for module views: Filament components plus a few local classes --}}
<x-filament-panels::page>
    <style>
        .wn-stack { display: flex; flex-direction: column; gap: 1rem; }
        .wn-check { display: flex; align-items: center; gap: .75rem; font-size: .875rem; padding: .2rem 0; }
        .wn-label { display: block; font-size: .875rem; font-weight: 500; margin-bottom: .25rem; }
        .wn-hint { font-size: .8rem; color: rgb(107 114 128); }
        .wn-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: .75rem; }
        .wn-ok { border-radius: .5rem; background: rgb(240 253 244); color: rgb(22 101 52); padding: .5rem .75rem; font-size: .875rem; }
        .wn-error { color: rgb(185 28 28); font-size: .875rem; }
        .wn-select { width: 100%; border-radius: .5rem; border: 1px solid rgb(209 213 219); padding: .4rem .6rem; font-size: .875rem; background: transparent; }
        .wn-list > li { padding: .5rem 0; border-top: 1px solid rgb(243 244 246); font-size: .875rem; }
        .wn-funcs { display: grid; grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr)); gap: .1rem .75rem; }
        .wn-table { width: 100%; border-collapse: collapse; font-size: .8rem; }
        .wn-table th { text-align: left; font-weight: 600; padding: .4rem .5rem; border-bottom: 1px solid rgb(229 231 235); white-space: nowrap; }
        .wn-table td { padding: .4rem .5rem; border-top: 1px solid rgb(243 244 246); vertical-align: top; }
        .wn-table td.wn-nowrap { white-space: nowrap; }
        .wn-scroll { overflow-x: auto; }
        .wn-badge { display: inline-block; border-radius: 9999px; padding: .05rem .5rem; font-size: .75rem; font-weight: 500; white-space: nowrap; }
        .wn-shown { background: rgb(220 252 231); color: rgb(22 101 52); }
        .wn-hidden { background: rgb(243 244 246); color: rgb(75 85 99); }
        .wn-muted { color: rgb(107 114 128); }
        .dark .wn-table th { border-color: rgb(255 255 255 / .1); }
        .dark .wn-table td { border-color: rgb(255 255 255 / .06); }
        .dark .wn-shown { background: rgb(20 83 45 / .5); color: rgb(187 247 208); }
        .dark .wn-hidden { background: rgb(255 255 255 / .08); color: rgb(209 213 219); }
        .dark .wn-ok { background: rgb(20 83 45 / .4); color: rgb(187 247 208); }
        .dark .wn-list > li { border-color: rgb(255 255 255 / .08); }
    </style>

    <form wire:submit="save" class="wn-stack">
        @if($flash)<p class="wn-ok">{{ $flash }}</p>@endif

        {{-- NINA --}}
        <x-filament::section heading="NINA (Bundesamt für Bevölkerungsschutz)" description="Alle Warnungen für euren Landkreis: MoWaS, KATWARN, BIWAPP, Polizei, Hochwasser und DWD – die Meldungen der Warn-App NINA. Kostenlos, ohne Anmeldung.">
            <div class="wn-stack">
                <label class="wn-check" style="font-weight: 500"><x-filament::input.checkbox wire:model="form.nina" /> NINA abfragen</label>
                <div class="wn-grid">
                    <label><span class="wn-label">Regionalschlüssel</span>
                        <x-filament::input.wrapper :valid="! $errors->has('form.nina_ars')"><x-filament::input type="text" wire:model="form.nina_ars" inputmode="numeric" maxlength="20" placeholder="z. B. 012340000000" /></x-filament::input.wrapper>
                        @error('form.nina_ars')<span class="wn-error">{{ $message }}</span>@enderror
                    </label>
                    <label><span class="wn-label">Ab Stufe</span>
                        <select wire:model="form.nina_min_level" class="wn-select">
                            @foreach(\Modules\Warnungen\src\Models\Warning::LEVELS as $level => $label)
                                <option value="{{ $level }}">{{ $level }} – {{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <p class="wn-hint">Der Regionalschlüssel steht im Gemeindeverzeichnis des Statistischen Bundesamts (12 Ziffern). Die ersten 5 Ziffern (der Kreis) genügen: NINA liefert nur für ganze Landkreise. Wetterwarnungen des DWD aus NINA kommen erst ab der unten gewählten DWD-Stufe – und gar nicht, solange der DWD direkt abgefragt wird, damit nichts doppelt kommt.</p>
            </div>
        </x-filament::section>

        {{-- DWD --}}
        <x-filament::section heading="Deutscher Wetterdienst (Unwetter)" description="Wetterwarnungen direkt vom DWD für eure Gemeinde – genauer als der Landkreis. Die Kameraden sehen sie ab der gewählten Stufe, üblich ist Stufe 3 (Unwetter).">
            <div class="wn-stack">
                <label class="wn-check" style="font-weight: 500"><x-filament::input.checkbox wire:model="form.dwd" /> DWD direkt abfragen</label>
                <div class="wn-grid">
                    <label><span class="wn-label">Warnzellen-ID</span>
                        <x-filament::input.wrapper :valid="! $errors->has('form.dwd_warncell')"><x-filament::input type="text" wire:model="form.dwd_warncell" inputmode="numeric" maxlength="20" placeholder="z. B. 812345678" /></x-filament::input.wrapper>
                        @error('form.dwd_warncell')<span class="wn-error">{{ $message }}</span>@enderror
                    </label>
                    <label><span class="wn-label">Ab Stufe</span>
                        <select wire:model="form.dwd_min_level" class="wn-select">
                            @foreach(\Modules\Warnungen\src\Models\Warning::DWD_LEVELS as $level => $label)
                                <option value="{{ $level }}">{{ $level }} – {{ $label }}{{ $level === 3 ? ' (Standard)' : '' }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <p class="wn-hint">Die Warnzellen-ID (9 Ziffern) steht in der Liste „cap_warncellids“ auf dwd.de unter Open Data: Gemeinden beginnen mit 8, Landkreise mit 1, geteilte oder zusammengefasste Landkreise mit 9. Die Gemeinde ist am genauesten. Vorabinformationen des DWD und Warnungen unter der gewählten Stufe sehen nur Admins unten unter „Alle Meldungen“.</p>
            </div>
        </x-filament::section>

        {{-- ODL --}}
        <x-filament::section heading="Radioaktivität (BfS-Messnetz)" description="Der Stundenwert einer Messstelle des ODL-Messnetzes (Ortsdosisleistung). Liegt er über eurer Schwelle, entsteht eine Warnung; fällt er wieder darunter, endet sie.">
            <div class="wn-stack">
                <label class="wn-check" style="font-weight: 500"><x-filament::input.checkbox wire:model="form.odl" /> Messstelle abfragen</label>
                <div class="wn-grid">
                    <label><span class="wn-label">Kennung der Messstelle</span>
                        <x-filament::input.wrapper :valid="! $errors->has('form.odl_kenn')"><x-filament::input type="text" wire:model="form.odl_kenn" inputmode="numeric" maxlength="20" placeholder="z. B. 012345678" /></x-filament::input.wrapper>
                        @error('form.odl_kenn')<span class="wn-error">{{ $message }}</span>@enderror
                    </label>
                    <label><span class="wn-label">Schwelle in µSv/h</span>
                        <x-filament::input.wrapper :valid="! $errors->has('form.odl_threshold')"><x-filament::input type="text" wire:model="form.odl_threshold" inputmode="decimal" maxlength="10" placeholder="z. B. 0,3" /></x-filament::input.wrapper>
                        @error('form.odl_threshold')<span class="wn-error">{{ $message }}</span>@enderror
                    </label>
                </div>
                <p class="wn-hint">Die Kennung (9 Ziffern) steht auf odlinfo.bfs.de bei der Messstelle. Der natürliche Wert liegt meist zwischen 0,05 und 0,2 µSv/h; Regen hebt ihn für einige Stunden an. Wählt die Schwelle deutlich über dem üblichen Wert eurer Messstelle, etwa beim Doppelten, sonst gibt es Fehlalarme.</p>
                @if($status['odl']['value'])<p class="wn-hint">Letzter Messwert: {{ $status['odl']['value'] }}</p>@endif
            </div>
        </x-filament::section>

        {{-- Who is told --}}
        <x-filament::section heading="Wer benachrichtigt wird" description="Jede neue Warnung erscheint auf der Startseite unter den Mitteilungen und – wenn ihr das Feld „Warnungen“ wählt – auf dem Wachen-Monitor. Dazu Glocke und Push aufs Handy; jeder Kamerad kann das auf der Seite „Warnungen“ für sich abschalten.">
            <div class="wn-stack">
                <div>
                    <span class="wn-label">Glocke und Push an</span>
                    @foreach(\Modules\Warnungen\src\Services\WarningService::PUSH_MODES as $value => $label)
                        <label class="wn-check"><input type="radio" wire:model.live="form.push" value="{{ $value }}"> {{ $label }}</label>
                    @endforeach
                </div>
                @if(($form['push'] ?? '') === 'functions')
                    <div>
                        <span class="wn-label">Funktionen</span>
                        <div class="wn-funcs">
                            @forelse($functions as $id => $name)
                                <label class="wn-check"><x-filament::input.checkbox wire:model="form.function_ids" value="{{ $id }}" /> {{ $name }}</label>
                            @empty
                                <p class="wn-hint">Noch keine Funktionen angelegt.</p>
                            @endforelse
                        </div>
                    </div>
                @endif
                <label style="max-width: 24rem"><span class="wn-label">Zusätzlich per E-Mail</span>
                    <select wire:model="form.mail_level" class="wn-select">
                        @foreach(\Modules\Warnungen\src\Services\WarningService::MAIL_LEVELS as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="wn-hint">Erreicht gerade: {{ $recipients }} {{ $recipients === 1 ? 'Kamerad' : 'Kameraden' }}. Eine Warnung wird nur einmal gemeldet, erneut nur, wenn sie sich verschärft.</p>
            </div>
        </x-filament::section>

        <div><x-filament::button type="submit">Speichern</x-filament::button></div>
    </form>

    {{-- How the sources are doing --}}
    <x-filament::section heading="Abruf" description="Die eingeschalteten Quellen werden alle {{ \Modules\Warnungen\WarnungenServiceProvider::SCAN_MINUTES }} Minuten abgefragt, wenn der Scheduler läuft. Antwortet eine Quelle eine Stunde lang nicht, bekommen die Admins eine Nachricht.">
        <div class="wn-stack">
            <ul class="wn-list">
                @foreach($sources as $key => $label)
                    @php($s = $status[$key])
                    <li>
                        <strong>{{ $label }}</strong>:
                        @if(! in_array($key, $enabled, true))
                            ausgeschaltet
                        @elseif($s['failing_since'])
                            <span class="wn-error">nicht erreichbar seit {{ \Illuminate\Support\Carbon::parse($s['failing_since'])->timezone('Europe/Berlin')->format('d.m.Y H:i') }} Uhr – {{ $s['error'] }}</span>
                        @elseif($s['ok_at'])
                            zuletzt abgefragt {{ \Illuminate\Support\Carbon::parse($s['ok_at'])->timezone('Europe/Berlin')->format('d.m.Y H:i') }} Uhr
                        @else
                            noch nicht abgefragt
                        @endif
                    </li>
                @endforeach
            </ul>
            <div><x-filament::button color="gray" wire:click="scanNow">Jetzt abfragen</x-filament::button></div>
            @foreach($scanResult as $source => $result)
                <p class="wn-hint">{{ $sources[$source] ?? $source }}: {{ $result }}</p>
            @endforeach
            <p class="wn-hint">Aktuell {{ $current->count() === 1 ? 'gilt 1 Warnung' : 'gelten '.$current->count().' Warnungen' }}. <a href="{{ route('warnungen.index') }}" style="text-decoration: underline">Zur Seite „Warnungen“</a></p>
        </div>
    </x-filament::section>

    {{-- Every message, also those the Kameraden don't see --}}
    <x-filament::section heading="Alle Meldungen" description="Alles, was die Quellen in den letzten 7 Tagen gemeldet haben, auch unter den gewählten Stufen. Nur Admins sehen diese Liste; die Kameraden sehen nur die Meldungen mit „sichtbar“.">
        @if($log->isEmpty())
            <p class="wn-hint">Noch keine Meldungen. {{ $enabled === [] ? 'Schaltet oben eine Quelle ein.' : 'Mit „Jetzt abfragen“ holt ihr den aktuellen Stand.' }}</p>
        @else
            <div class="wn-scroll">
                <table class="wn-table">
                    <thead>
                        <tr><th>Eingegangen</th><th>Gültig</th><th>Quelle</th><th>Stufe</th><th>Meldung</th><th>Kameraden</th></tr>
                    </thead>
                    <tbody>
                        @foreach($log as $warning)
                            <tr>
                                <td class="wn-nowrap">{{ $warning->created_at->timezone('Europe/Berlin')->format('d.m.Y H:i') }}</td>
                                <td class="wn-nowrap">
                                    {{ $warning->starts_at?->timezone('Europe/Berlin')->format('d.m. H:i') ?? '–' }} – {{ $warning->expires_at?->timezone('Europe/Berlin')->format('d.m. H:i') ?? 'offen' }}
                                    @if(! $warning->isCurrent())<br><span class="wn-muted">beendet{{ $warning->ended_at ? ' '.$warning->ended_at->timezone('Europe/Berlin')->format('d.m. H:i') : '' }}</span>@endif
                                </td>
                                <td class="wn-nowrap">{{ $warning->sourceLabel() }}</td>
                                <td class="wn-nowrap">{{ $warning->level }} – {{ $warning->levelLabel() }}</td>
                                <td>{{ $warning->title }}@if($warning->area)<br><span class="wn-muted">{{ \Illuminate\Support\Str::limit($warning->area, 120) }}</span>@endif</td>
                                <td class="wn-nowrap">
                                    @if($warning->isShown())
                                        <span class="wn-badge wn-shown">sichtbar</span>
                                    @else
                                        <span class="wn-badge wn-hidden">ausgeblendet</span><br><span class="wn-muted">{{ $warning->hiddenLabel() }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
