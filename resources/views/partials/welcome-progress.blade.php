{{-- "2 von 5 erledigt" with a bar; $welcome = App\Support\WelcomeSteps --}}
<div>
    <p class="text-sm font-semibold text-gray-900">{{ $welcome->label() }}</p>
    <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-gray-200" role="progressbar" aria-label="Erste Schritte" aria-valuemin="0" aria-valuemax="{{ $welcome->total() }}" aria-valuenow="{{ $welcome->done() }}" aria-valuetext="{{ $welcome->label() }}">
        <div class="h-full rounded-full bg-green-700" style="width: {{ round($welcome->done() / max(1, $welcome->total()) * 100) }}%"></div>
    </div>
</div>
