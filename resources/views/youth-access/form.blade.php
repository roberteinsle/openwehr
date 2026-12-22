@php($sent = session('youth_access_sent'))
@php($input = 'w-full px-3 py-3 border border-gray-300 rounded-xl text-base focus:outline-none focus:ring-2 focus:ring-fw-red focus:border-transparent')
@php($button = 'block w-full bg-fw-red text-white text-center font-semibold py-3 px-4 rounded-xl hover:bg-fw-red-dark transition-colors')
<x-youth-access-frame :title="$forParents ? 'Zugang für Eltern' : 'Dein Zugang'">
    @if($sent)
        <h1 class="text-xl font-semibold text-gray-900 mb-2">Schau in dein Postfach</h1>
        <p class="text-sm text-gray-700">Wir haben eine E-Mail an <strong class="break-all">{{ $sent }}</strong> geschickt. Tippe dort auf „Bestätigen und anmelden“ – fertig.</p>
        <p class="mt-4 text-sm text-gray-600"><strong>Keine Mail da?</strong> Warte ein paar Minuten und sieh im Spam-Ordner nach. {{ $known ? 'Ist das nicht deine Adresse, sprich bitte einen Admin deiner Feuerwehr an.' : 'Stimmt die Adresse nicht, trag sie einfach noch einmal ein.' }}</p>
        <a href="{{ route('youth-access.show', ['code' => $code]) }}" class="mt-5 block w-full rounded-xl border border-gray-300 px-4 py-3 text-center text-sm font-semibold text-gray-700 hover:bg-gray-50">{{ $known ? 'Noch einmal schicken' : 'Adresse korrigieren' }}</a>
    @elseif($done)
        <h1 class="text-xl font-semibold text-gray-900 mb-2">Hallo {{ $child }}!</h1>
        <p class="text-sm text-gray-700 mb-5">Dein Zugang ist schon eingerichtet. Melde dich mit deiner E-Mail-Adresse an. Hast du eine neue Adresse und kommst nicht mehr rein, sprich {{ $forMember ? 'einen Admin deiner Feuerwehr' : 'die Jugendfeuerwehr' }} an.</p>
        <a href="{{ route('auth.magic-link.form') }}" class="{{ $button }}">Zur Anmeldung</a>
    @elseif($known)
        <h1 class="text-xl font-semibold text-gray-900 mb-2">Hallo {{ $child }}!</h1>
        <p class="text-sm text-gray-700 mb-5">Deine E-Mail-Adresse kennen wir schon: <strong class="break-all">{{ $known }}</strong>. Wir schicken dir dorthin einen Link, mit dem du dich anmeldest – ohne Passwort.</p>
        <form method="POST" action="{{ route('youth-access.store', ['code' => $code]) }}">
            @csrf
            <button type="submit" class="{{ $button }}">Link schicken</button>
            @error('email')<p class="mt-2 text-sm text-fw-red">{{ $message }}</p>@enderror
        </form>
        <p class="mt-4 text-xs text-gray-500">Nicht deine Adresse? Sprich bitte einen Admin deiner Feuerwehr an, dann wird sie geändert.</p>
    @else
        <h1 class="text-xl font-semibold text-gray-900 mb-2">{{ $forParents ? 'Eltern-Zugang für '.$child : 'Hallo '.$child.'!' }}</h1>
        <p class="text-sm text-gray-700 mb-5">{{ $forParents
            ? 'Trag deinen Namen und deine eigene E-Mail-Adresse ein. Du bekommst einen Link, mit dem du in den Eltern-Bereich kommst – ohne Passwort. Weitere Elternteile scannen den Code einfach auch.'
            : 'Trag deine eigene E-Mail-Adresse ein. Du bekommst einen Link, mit dem du dich anmeldest – ohne Passwort.' }}</p>
        <form method="POST" action="{{ route('youth-access.store', ['code' => $code]) }}" class="space-y-4">
            @csrf
            @if($forParents)
                <div>
                    <label for="name" class="block text-sm font-medium text-gray-700 mb-1">Dein Vor- und Nachname</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" maxlength="150" required class="{{ $input }}">
                    @error('name')<p class="mt-1 text-sm text-fw-red">{{ $message }}</p>@enderror
                </div>
            @endif
            <div>
                <label for="email" class="block text-sm font-medium text-gray-700 mb-1">E-Mail-Adresse</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" inputmode="email" autocomplete="email" autocapitalize="none" maxlength="254" required class="{{ $input }}">
                @error('email')<p class="mt-1 text-sm text-fw-red">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="email_confirmation" class="block text-sm font-medium text-gray-700 mb-1">E-Mail-Adresse wiederholen</label>
                <input id="email_confirmation" name="email_confirmation" type="email" value="{{ old('email_confirmation') }}" inputmode="email" autocomplete="off" autocapitalize="none" maxlength="254" required class="{{ $input }}">
                @error('email_confirmation')<p class="mt-1 text-sm text-fw-red">{{ $message }}</p>@enderror
            </div>
            @unless($forParents || $forMember)
                <div>
                    <label class="flex items-start gap-3 text-sm text-gray-700">
                        <input type="checkbox" name="consent" value="1" @checked(old('consent')) required class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-300">
                        <span>Meine Eltern sind einverstanden, dass ich einen eigenen Zugang bekomme.</span>
                    </label>
                    @error('consent')<p class="mt-1 text-sm text-fw-red">{{ $message }}</p>@enderror
                </div>
            @endunless
            <button type="submit" class="{{ $button }}">Link anfordern</button>
        </form>
        @unless($forMember)
            <p class="mt-4 text-xs text-gray-500">{{ $forParents ? 'Dein Kind möchte einen eigenen Zugang? Dafür ist der andere QR-Code auf dem Blatt.' : 'Keine eigene E-Mail-Adresse? Dann reicht der Zugang deiner Eltern: Dafür ist der andere QR-Code auf dem Blatt.' }}</p>
        @endunless
    @endif
</x-youth-access-frame>
