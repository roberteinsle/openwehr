{{-- Demo instance: on every page, also in the admin panel (inline styles, the panel has no app Tailwind) --}}
@if(\App\Support\Demo::enabled())
    <div role="note" style="background:#FDE68A;color:#1B2645;font-size:.8125rem;line-height:1.25rem">
        <div style="max-width:80rem;margin:0 auto;padding:.375rem 1rem;text-align:center">
            <strong>Demo von openwehr</strong> mit erfundenen Daten, jede Nacht zurückgesetzt, ohne Mails und Push. Bitte keine echten Daten eingeben.
            @if(config('demo.legal_url'))
                <a href="{{ config('demo.legal_url') }}" rel="noopener" style="color:#1B2645;text-decoration:underline;white-space:nowrap">Impressum &amp; Datenschutz</a>
            @endif
        </div>
    </div>
@endif
