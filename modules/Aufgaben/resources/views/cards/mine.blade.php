<a href="{{ route('aufgaben.index') }}" class="block rounded-2xl border {{ $overdue ? 'border-red-200 bg-red-50 hover:border-red-300' : 'border-gray-200 bg-white hover:border-gray-300' }} p-4 shadow-sm">
    <p class="text-xs font-semibold uppercase tracking-wide {{ $overdue ? 'text-red-700' : 'text-gray-500' }}">Meine Aufgaben</p>
    <p class="mt-1 text-sm font-semibold text-gray-900">{{ $count === 1 ? '1 offene Aufgabe' : $count.' offene Aufgaben' }}@if($overdue), {{ $overdue }} überfällig @endif</p>
    <p class="text-sm text-gray-700">Als Nächstes: {{ $next->title }} · bis {{ $next->due_on->format('d.m.Y') }}</p>
</a>
