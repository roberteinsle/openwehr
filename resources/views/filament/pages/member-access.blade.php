<x-filament-panels::page>
    @include('filament.partials.access-list-styles')

    <x-filament::section icon="heroicon-o-information-circle" heading="So funktioniert es">
        <p>Ist noch keine E-Mail-Adresse eingetragen, tippt der Kamerad sie nach dem Scannen selbst ein; gespeichert wird sie erst nach dem Klick in der Mail, ein Tippfehler ist also kein Problem. Steht hier schon eine Adresse, geht der Link nur dorthin: Ändern kann sie der QR-Code nicht. Stimmt sie nicht, korrigiere sie beim Kameraden.</p>
        <p class="ya-muted" style="margin-top:.5rem">Das Blatt ist wie ein Schlüssel: Gib es persönlich weiter. Die Admins bekommen bei jeder neu eingetragenen Adresse eine E-Mail. Codes gelten {{ \App\Services\YouthAccess::CODE_DAYS }} Tage ab dem letzten Druck. Admins bekommen kein Blatt, Kinder und Jugendliche haben ein eigenes unter „Zugang Jugend“.</p>
    </x-filament::section>

    @include('filament.partials.access-list-filter', ['placeholder' => 'Name oder E-Mail-Adresse'])
    @if($filtered && $found === 0)
        <p class="ya-muted">Niemand gefunden. Ändere die Suche oder setz die Filter zurück.</p>
    @endif

    {{-- Sorted by who needs the sheet most --}}
    @foreach($sections as [$heading, $icon, $members, $empty])
        @continue($filtered && $members->isEmpty())
        {{-- The key changes with the filter, so that every section with a hit opens --}}
        <x-filament::section wire:key="section-{{ $loop->index }}-{{ $filtered ? 'filtered' : 'all' }}" :icon="$icon" :heading="$heading.' ('.$members->count().')'" collapsible :collapsed="! $filtered && ! $loop->first">
            @if($members->isEmpty())
                <p class="ya-muted">{{ $empty }}</p>
            @else
                <table class="ya-list">
                    <thead><tr><th>Name</th><th>Zugang</th><th></th></tr></thead>
                    <tbody>
                    @foreach($members as $member)
                        <tr wire:key="member-{{ $member->id }}">
                            <td>
                                <span class="ya-name"><a href="{{ $editUrl($member) }}">{{ $member->name }}</a></span><br>
                                <span class="ya-muted">{{ $member->groups->pluck('name')->implode(', ') }}</span>
                            </td>
                            <td data-label="Zugang">
                                <div class="ya-line">{{ \App\Services\YouthAccess::stateLabel($member->last_login_at, $member->hasLogin()) }}</div>
                                @if($member->last_login_at)<div class="ya-line ya-muted">zuletzt angemeldet {{ $member->last_login_at->copy()->setTimezone('Europe/Berlin')->format('d.m.Y') }}</div>@endif
                                @if($member->hasLogin() && ! $member->last_login_at)<div class="ya-line ya-muted">{{ $member->email }}</div>@endif
                                @foreach($openFor($member) as $request)
                                    <div class="ya-line ya-muted">{{ $request->email }} – {{ $request->token_hash ? 'wartet auf Bestätigung' : 'Adresse schon vergeben' }}</div>
                                @endforeach
                            </td>
                            <td>
                                <div class="ya-actions">
                                    <x-filament::button size="sm" color="gray" tag="a" href="{{ $sheetUrl($member) }}" target="_blank" icon="heroicon-o-printer">Blatt</x-filament::button>
                                    {{ ($this->revokeAction)(['user' => $member->id]) }}
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
