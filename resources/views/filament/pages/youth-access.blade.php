<x-filament-panels::page>
    @include('filament.partials.access-list-styles')

    <x-filament::section icon="heroicon-o-information-circle" heading="So funktioniert es">
        <p>Ein Tippfehler ist kein Problem: Der Code lässt sich mehrmals scannen, gespeichert wird eine Adresse erst nach dem Klick in der Mail. Hat sich ein Kind einmal angemeldet, ändert sein Code nichts mehr. Über den Eltern-Code können sich bis zu {{ \App\Services\YouthAccess::MAX_GUARDIANS }} Erziehungsberechtigte je Kind eintragen.</p>
        <p class="ya-muted" style="margin-top:.5rem">Das Blatt ist wie ein Schlüssel: Gib es persönlich weiter. Die Admins bekommen bei jeder eingetragenen Adresse eine E-Mail. Codes gelten {{ \App\Services\YouthAccess::CODE_DAYS }} Tage ab dem letzten Druck.</p>
    </x-filament::section>

    <x-filament::section icon="heroicon-o-user-group" heading="Kinder und Jugendliche ({{ $filtered ? $children->count().' von '.$total : $total }})">
        @if($total === 0)
            <p class="ya-muted">In den Jugendabteilungen gibt es keine aktiven Mitglieder unter 18.</p>
        @else
            @include('filament.partials.access-list-filter', ['placeholder' => 'Kind, Eltern oder E-Mail'])
            @if($children->isEmpty())
                <p class="ya-muted" style="margin-top:1rem">Kein Kind gefunden. Ändere die Suche oder setz die Filter zurück.</p>
            @else
            <table class="ya-list">
                <thead><tr><th>Name</th><th>Zugang Kind</th><th>Zugang Eltern</th><th></th></tr></thead>
                <tbody>
                @foreach($children as $child)
                    <tr wire:key="child-{{ $child->id }}">
                        <td>
                            <span class="ya-name"><a href="{{ $editUrl($child) }}">{{ $child->name }}</a></span><br>
                            <span class="ya-muted">{{ $child->groups->pluck('name')->implode(', ') }}</span>
                        </td>
                        <td data-label="Kind">
                            <div class="ya-line">{{ \App\Services\YouthAccess::stateLabel($child->last_login_at, $child->hasLogin()) }}</div>
                            @foreach($openFor($child, 'child') as $request)
                                <div class="ya-line ya-muted">{{ $request->email }} – {{ $request->token_hash ? 'wartet auf Bestätigung' : 'Adresse schon vergeben' }}</div>
                            @endforeach
                        </td>
                        <td data-label="Eltern">
                            @forelse($child->guardians as $guardian)
                                <div class="ya-line">{{ $guardian->name }} – {{ \App\Services\YouthAccess::stateLabel($guardian->last_login_at, true) }}</div>
                            @empty
                                <div>noch kein Zugang</div>
                            @endforelse
                            @foreach($openFor($child, 'parent') as $request)
                                <div class="ya-line ya-muted">{{ $request->name }}, {{ $request->email }} – {{ $request->token_hash ? 'wartet auf Bestätigung' : 'Adresse schon vergeben' }}</div>
                            @endforeach
                        </td>
                        <td>
                            <div class="ya-actions">
                                <x-filament::button size="sm" color="gray" tag="a" href="{{ $sheetUrl($child) }}" target="_blank" icon="heroicon-o-printer">Blatt</x-filament::button>
                                {{ ($this->revokeAction)(['user' => $child->id]) }}
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @endif
        @endif
    </x-filament::section>
</x-filament-panels::page>
