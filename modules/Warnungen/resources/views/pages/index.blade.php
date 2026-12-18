<x-layouts.app title="Warnungen">
    <div class="mx-auto max-w-3xl space-y-6">
        <h1 class="text-2xl font-bold text-gray-900">Warnungen</h1>

        @if(session('status'))
            <p class="rounded-lg bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</p>
        @endif

        <section class="space-y-3">
            @forelse($current as $warning)
                <article class="rounded-2xl border {{ $warning->level >= 3 ? 'border-red-300' : 'border-gray-200' }} bg-white p-4 shadow-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        @include('warnungen::partials.level', ['warning' => $warning])
                        <span class="text-xs text-gray-600">{{ $warning->sourceLabel() }}</span>
                    </div>
                    <h2 class="mt-2 text-lg font-semibold text-gray-900">{{ $warning->title }}</h2>
                    <p class="text-sm text-gray-600">
                        @if($warning->starts_at)ab {{ $warning->starts_at->timezone('Europe/Berlin')->format('d.m.Y H:i') }} Uhr @endif
                        @if($warning->expires_at)bis {{ $warning->expires_at->timezone('Europe/Berlin')->format('d.m.Y H:i') }} Uhr @endif
                        @if($warning->area)· {{ $warning->area }} @endif
                    </p>
                    @if($warning->description)
                        <p class="mt-2 whitespace-pre-line text-sm text-gray-800">{{ $warning->description }}</p>
                    @endif
                    @if($warning->instruction)
                        <p class="mt-2 whitespace-pre-line rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-800"><strong>Hinweise:</strong> {{ $warning->instruction }}</p>
                    @endif
                </article>
            @empty
                <p class="rounded-2xl border border-gray-200 bg-white p-4 text-sm text-gray-700">Zurzeit liegen keine amtlichen Warnungen für euer Gebiet vor.</p>
            @endforelse
        </section>

        <section class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Benachrichtigungen</h2>
            @if(! $inAudience)
                <p class="mt-1 text-sm text-gray-700">Eure Wehr schickt Warnungen gerade nicht an dich per Push. Du siehst sie hier und auf der Startseite.</p>
            @elseif($notifies)
                <p class="mt-1 text-sm text-gray-700">Du bekommst neue Warnungen über die Glocke und als Push aufs Handy.</p>
            @else
                <p class="mt-1 text-sm text-gray-700">Du hast die Benachrichtigungen zu Warnungen abgeschaltet. Du siehst sie weiter hier und auf der Startseite.</p>
            @endif
            @if($inAudience)
                <form method="POST" action="{{ route('warnungen.notifications') }}" class="mt-3">
                    @csrf
                    <input type="hidden" name="on" value="{{ $notifies ? 0 : 1 }}">
                    <button type="submit" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-800 hover:bg-gray-50">{{ $notifies ? 'Benachrichtigungen abschalten' : 'Benachrichtigungen einschalten' }}</button>
                </form>
            @endif
        </section>

        @if($recent->isNotEmpty())
            <section>
                <h2 class="text-base font-semibold text-gray-900">Vergangene Warnungen (30 Tage)</h2>
                <ul class="mt-2 divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white">
                    @foreach($recent as $warning)
                        <li class="px-4 py-2 text-sm">
                            <span class="text-gray-500">{{ ($warning->starts_at ?? $warning->created_at)->timezone('Europe/Berlin')->format('d.m.Y') }} · {{ $warning->sourceLabel() }} · {{ $warning->levelLabel() }}</span><br>
                            <span class="text-gray-900">{{ $warning->title }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <p class="text-xs text-gray-500">Quellen: NINA (Bundesamt für Bevölkerungsschutz und Katastrophenhilfe), Deutscher Wetterdienst, Bundesamt für Strahlenschutz. Die Meldungen werden unverändert übernommen; maßgeblich sind die Originale auf warnung.bund.de, dwd.de und odlinfo.bfs.de.</p>
    </div>
</x-layouts.app>
