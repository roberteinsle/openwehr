@php($u = auth()->user())
@php($welcome = \App\Support\WelcomeSteps::for($u))
@php($next = $welcome->next())
@php($hasContacts = \App\Support\WelcomeSteps::hasContacts($u))
<x-layouts.app title="Willkommen">
    <div class="mx-auto max-w-lg space-y-4">
        @if($welcome->complete())
            <div class="rounded-2xl border border-green-200 bg-green-50 p-5 text-center" data-welcome-complete>
                <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-green-700 text-2xl font-bold text-white" aria-hidden="true">✓</span>
                <h1 class="mt-3 text-2xl font-bold text-gray-900">Alles eingerichtet, {{ $u->name }}!</h1>
                <p class="mt-1 text-sm text-gray-700">Die App ist startklar. Ändern kannst du alles jederzeit in deinem Profil.</p>
                <a href="{{ route('home') }}" class="mt-4 inline-flex min-h-11 items-center rounded-lg bg-fw-navy px-5 text-sm font-semibold text-white">Zur Startseite</a>
            </div>
        @else
            <h1 class="text-2xl font-bold text-gray-900">Willkommen, {{ $u->name }}!</h1>
            <p class="text-sm text-gray-600">Schön, dass du da bist. Ein paar Schritte, dann ist die App für dich eingerichtet. Du kannst jederzeit aufhören: Den Weg zurück findest du in deinem Profil.</p>
            @include('partials.welcome-progress', ['welcome' => $welcome])
        @endif

        <ol class="space-y-2">
            @foreach($welcome->steps as $i => $step)
                <li class="flex items-start gap-3 rounded-2xl border bg-white p-4 shadow-sm {{ $step['done'] ? 'border-green-200' : ($i === $next ? 'border-2 border-fw-navy' : 'border-gray-100') }}" @if($i === $next) aria-current="step" @endif>
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-sm font-bold {{ $step['done'] ? 'bg-green-700 text-white' : 'bg-fw-navy/10 text-fw-navy' }}">@if($step['done'])<span aria-hidden="true">✓</span><span class="sr-only">Erledigt:</span>@else{{ $i + 1 }}@endif</span>
                    <span class="min-w-0 text-sm"><span class="block font-semibold text-gray-900">{{ $step['title'] }}</span>
                        @unless($step['done'])
                            <span class="block text-gray-600">{{ $step['text'] }}</span>
                            <a href="{{ $step['url'] }}" class="{{ $i === $next ? 'mt-3 inline-flex min-h-11 items-center rounded-lg bg-fw-navy px-4 font-semibold text-white' : 'mt-1 inline-block py-1.5 text-fw-navy underline' }}">{{ $welcome->total() - $welcome->done() === 1 ? 'Letzten Schritt erledigen' : 'Jetzt erledigen' }}<span class="sr-only">: {{ $step['title'] }}</span></a>
                        @endunless
                    </span>
                </li>
            @endforeach
        </ol>

        @if($hasContacts)<p class="text-sm text-gray-600">Fragen? <a href="{{ route('contacts') }}" class="text-fw-navy underline">Ansprechpartner ansehen</a></p>@endif
        @unless($welcome->complete())<a href="{{ route('home') }}" class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-semibold text-gray-700">Später weitermachen</a>@endunless
    </div>
</x-layouts.app>
