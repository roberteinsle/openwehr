<x-youth-access-frame title="Zugang bestätigen">
    <h1 class="text-xl font-semibold text-gray-900 mb-2">{{ $forParents ? 'Eltern-Zugang für '.$child : 'Hallo '.$child.'!' }}</h1>
    <p class="text-sm text-gray-700 mb-5">Bestätige deine E-Mail-Adresse <strong class="break-all">{{ $email }}</strong>. Danach bist du angemeldet.</p>
    <form method="POST" action="{{ route('youth-access.consume', ['token' => $token]) }}">
        @csrf
        <button type="submit" class="w-full bg-fw-red text-white font-semibold py-3 px-4 rounded-xl hover:bg-fw-red-dark transition-colors">Bestätigen und anmelden</button>
    </form>
</x-youth-access-frame>
