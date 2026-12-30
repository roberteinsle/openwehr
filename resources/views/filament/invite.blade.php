{{-- Inline styles: the panel has no Tailwind classes of the app. The link is one long word, so it has to
     break anywhere, otherwise it widens the window beyond the phone's screen. --}}
<div style="display:grid;gap:.75rem;min-width:0;text-align:center">
    <img src="{{ \App\Support\QrCode::dataUri($invite['url'], 240) }}" alt="QR-Code der Einladung" style="margin:0 auto;width:16rem;max-width:100%;height:auto;aspect-ratio:1">
    <p style="font-size:.875rem">Mit dem Handy scannen – {{ $user->name }} ist angemeldet, ohne Passwort. Gilt bis {{ $invite['expires_at']->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i') }} Uhr und nur einmal.</p>
    <p style="font-size:.75rem;opacity:.7;overflow-wrap:anywhere">{{ $invite['url'] }}</p>
</div>
