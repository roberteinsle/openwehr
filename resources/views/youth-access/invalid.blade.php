<x-youth-access-frame title="Zugang">
    <h1 class="text-xl font-semibold text-gray-900 mb-2">Das hat nicht geklappt</h1>
    <p class="text-sm text-gray-700 mb-5">{{ $message }}</p>
    <a href="{{ route('auth.magic-link.form') }}" class="block w-full rounded-xl border border-gray-300 px-4 py-3 text-center text-sm font-semibold text-gray-700 hover:bg-gray-50">Zur Anmeldung</a>
</x-youth-access-frame>
