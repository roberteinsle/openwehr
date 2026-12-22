<x-filament-panels::page>
    <style>
        .pr-list { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .pr-list td { padding: .5rem .25rem; border-top: 1px solid rgb(229 231 235 / .6); vertical-align: middle; }
        .pr-list td.pr-actions { text-align: right; white-space: nowrap; }
        .pr-muted { color: rgb(107 114 128); }
        .pr-name { font-weight: 600; }
        .pr-name a:hover { text-decoration: underline; }
        .pr-figure { font-size: 1.5rem; font-weight: 700; }
    </style>

    <x-filament::section icon="heroicon-o-device-phone-mobile" heading="Erreichbar">
        <p><span class="pr-figure">{{ $summary['reachable'] }} von {{ $summary['total'] }}</span> <span class="pr-muted">aktiven Kameraden mit Login haben Push auf mindestens einem Gerät eingeschaltet.</span></p>
    </x-filament::section>

    <x-filament::section icon="heroicon-o-bell-slash" heading="Ohne Push-Gerät" description="Diese Kameraden sehen Mitteilungen erst, wenn sie die App öffnen oder eine E-Mail bekommen. „Erinnern“ schickt ihnen eine kurze Anleitung (App installieren, Push einschalten) per E-Mail – höchstens einmal in {{ \App\Services\PushReach::REMIND_DAYS }} Tagen. „Blatt“ druckt das persönliche Zugangsblatt mit QR-Code. Wer sich noch nie angemeldet hat, steht oben. Für die Wache gibt es den Aushang mit QR-Code.">
        @if($unreachable->isEmpty())
            <p class="pr-muted">Alle aktiven Kameraden mit Login sind per Push erreichbar.</p>
        @else
            <table class="pr-list">
                @foreach($unreachable as $u)
                    <tr wire:key="u-{{ $u->id }}">
                        <td>
                            <span class="pr-name"><a href="{{ $editUrl($u) }}">{{ $u->name }}</a></span>
                            <span class="pr-muted">· {{ $u->last_login_at ? 'zuletzt angemeldet '.$u->last_login_at->copy()->setTimezone('Europe/Berlin')->format('d.m.Y') : 'noch nie angemeldet' }}@if($u->push_reminded_at) · erinnert am {{ $u->push_reminded_at->copy()->setTimezone('Europe/Berlin')->format('d.m.Y') }}@endif</span>
                        </td>
                        <td class="pr-actions">
                            @if($sheetUrls->has($u->id))
                                <x-filament::button size="sm" color="gray" tag="a" href="{{ $sheetUrls[$u->id] }}" target="_blank" icon="heroicon-o-printer">Blatt</x-filament::button>
                            @endif
                            @if($mayRemind($u))
                                <x-filament::button size="sm" color="gray" wire:click="remind({{ $u->id }})">Erinnern</x-filament::button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </table>
        @endif
    </x-filament::section>
</x-filament-panels::page>
