{{-- Impressum and Datenschutzhinweise of the Wehr (Admin → Einstellungen); nothing while neither is entered.
     Without Tailwind classes, because pages with their own small stylesheet include it too. --}}
@php($legalLinks = app(\App\Services\OrganizationSettings::class)->legalLinks())
@if($legalLinks !== [])
    <p data-legal-links style="margin:1rem 0 0;text-align:center;font-size:.75rem;line-height:1.5;color:#4b5563">
        @foreach($legalLinks as $label => $url)
            <a href="{{ $url }}" target="_blank" rel="noopener" style="display:inline-block;padding:.25rem .5rem;color:inherit;text-decoration:underline">{{ $label }}</a>
        @endforeach
    </p>
@endif
