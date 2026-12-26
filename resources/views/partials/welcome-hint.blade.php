{{-- The way back to /willkommen while steps are open: on the Profil, and on the start page after a visit to /willkommen --}}
@php($welcome = \App\Support\WelcomeSteps::for(auth()->user()))
@unless($welcome->complete())
    <a href="{{ route('welcome') }}" class="block rounded-2xl border border-gray-200 bg-white p-4 shadow-sm hover:border-fw-navy" data-welcome-hint>
        <span class="mb-2 flex items-center justify-between gap-3 text-sm"><span class="font-semibold text-gray-900">Erste Schritte</span><span class="text-fw-navy underline">Weiter einrichten</span></span>
        @include('partials.welcome-progress', ['welcome' => $welcome])
    </a>
@endunless
