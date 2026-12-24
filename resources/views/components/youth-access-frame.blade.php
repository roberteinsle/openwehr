@props(['title'])
@inject('org', \App\Services\OrganizationSettings::class)
{{-- The pages behind a Zugangsblatt: no login yet, so only logo, name of the Wehr and one card --}}
<x-layouts.app :title="$title">
    <div class="min-h-screen flex items-center justify-center bg-fw-grey-bg px-4 py-8">
        <div class="w-full max-w-sm">
            <div class="text-center mb-6">
                <img src="{{ $org->logoUrl() ?? asset('images/openwehr-logo.svg') }}" alt="{{ $org->shortName() }}" class="h-24 w-auto mx-auto mb-3">
                <p class="text-lg font-bold text-fw-grey-dark">{{ $org->shortName() }}</p>
            </div>
            <div class="bg-white rounded-2xl shadow-sm border border-fw-grey-light p-6">{{ $slot }}</div>
            @include('partials.legal-links')
        </div>
    </div>
</x-layouts.app>
