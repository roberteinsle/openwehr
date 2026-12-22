{{-- The parent is a Kamerad of the Wehr with the same address: the own login shows the Eltern-Bereich too --}}
<x-youth-access-frame title="Eltern-Zugang">
    <h1 class="text-xl font-semibold text-gray-900 mb-2">Du bist als Elternteil eingetragen</h1>
    <p class="text-sm text-gray-700 mb-5">Mit dieser E-Mail-Adresse hast du schon einen eigenen Zugang. Melde dich wie gewohnt an: Den Eltern-Bereich findest du dann auf der Startseite.</p>
    <a href="{{ route('parents.index') }}" class="block w-full bg-fw-red text-white text-center font-semibold py-3 px-4 rounded-xl hover:bg-fw-red-dark transition-colors">Zum Eltern-Bereich</a>
</x-youth-access-frame>
