{{-- Demo instance: sign in as a sample account by button, no mail needed (App\Support\Demo::ACCOUNTS) --}}
<div class="space-y-3">
    <p class="text-sm text-gray-600">Wähle eine Rolle und sieh dir openwehr mit den Beispieldaten der FF Musterstadt an. Eine E-Mail-Adresse brauchst du nicht.</p>
    @error('demo')
        <p class="text-sm text-fw-red">{{ $message }}</p>
    @enderror
    @foreach(\App\Support\Demo::ACCOUNTS as $key => $account)
        <form method="POST" action="{{ route('auth.demo.login', $key) }}">
            @csrf
            <button type="submit" class="w-full text-left rounded-xl border border-fw-grey-light px-4 py-3 hover:border-fw-red hover:bg-red-50 transition-colors">
                <span class="block font-semibold text-fw-grey-dark">Als {{ $account['label'] }} ansehen</span>
                <span class="block text-xs text-gray-500">{{ $account['description'] }}</span>
            </button>
        </form>
    @endforeach
</div>
