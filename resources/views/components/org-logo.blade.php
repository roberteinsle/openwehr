@props(['alt' => ''])
@php($logoUrl = app(\App\Services\OrganizationSettings::class)->logoUrl())
{{-- Logo of the Wehr on a dark background: an uploaded logo keeps its colours (a coloured coat of arms
     must not turn into a white shape), only the openwehr fallback is turned white. --}}
@if($logoUrl)
    <img src="{{ $logoUrl }}" alt="{{ $alt }}" {{ $attributes->class(['object-contain']) }}>
@else
    <img src="{{ asset('images/openwehr-logo.svg') }}" alt="{{ $alt }}" {{ $attributes->class(['object-contain', 'brightness-0', 'invert']) }}>
@endif
