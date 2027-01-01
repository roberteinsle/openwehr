<div class="space-y-4">
    <a href="{{ route('anmeldungen.index') }}" class="inline-flex items-center gap-1 text-sm text-fw-navy">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
        Alle Anmeldungen
    </a>
    <x-flash :text="$flash" />
    @error('status')<p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror

    <div class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm space-y-2">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <h1 class="text-xl font-bold text-gray-900">{{ $form->title }}</h1>
            <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ ['open' => 'bg-green-100 text-green-800', 'draft' => 'bg-gray-100 text-gray-700', 'closed' => 'bg-gray-200 text-gray-700'][$form->status] }}">{{ \Modules\Anmeldungen\src\Models\Form::STATUSES[$form->status] }}</span>
        </div>
        @include('anmeldungen::partials.event-facts', ['form' => $form, 'helpers' => $helpers])
        @if($form->deadline)<p class="text-sm text-gray-600">Anmeldeschluss: {{ $form->deadline->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i') }} Uhr</p>@endif
        @if($form->description)<div class="md text-sm text-gray-800">{!! \App\Support\Markdown::html($form->description) !!}</div>@endif
        @if($form->healthFields() !== [])
            <p class="text-xs text-gray-500">Gesundheitsangaben werden verschlüsselt gespeichert und {{ $form->purgeDate() ? 'am '.$form->purgeDate()->format('d.m.Y') : $form->purge_days.' Tage nach der Veranstaltung' }} gelöscht.@if($form->health_purged_at) Sie sind bereits gelöscht.@endif</p>
        @endif
    </div>

    @if($files->isNotEmpty() || $manager)
        <section class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm space-y-3">
            <h2 class="text-base font-semibold text-gray-900">Dateien</h2>
            @if($files->isEmpty())
                <p class="text-sm text-gray-500">Noch keine Dateien – z. B. die Infomappe der Veranstaltung.</p>
            @else
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach($files as $file)
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2" wire:key="file-{{ $file->id }}">
                            <a href="{{ route('anmeldungen.file', $file->id) }}" target="_blank" rel="noopener" class="font-medium text-fw-navy underline">{{ $file->filename }}</a>
                            <span class="text-xs text-gray-500">{{ $file->sizeLabel() }}@if($manager || $helperView) · {{ $file->for_participants ? 'für Betreuer und Teilnehmer' : 'nur für Betreuer' }}@endif</span>
                            @if($manager)
                                <span class="ml-auto flex gap-3 text-xs">
                                    <button type="button" wire:click="toggleFileForParticipants({{ $file->id }})" class="text-fw-navy underline">{{ $file->for_participants ? 'Nur für Betreuer' : 'Auch für Teilnehmer' }}</button>
                                    <button type="button" wire:click="deleteFile({{ $file->id }})" wire:confirm="Datei löschen?\n„{{ $file->filename }}“ ist danach weg." data-confirm-button="Datei löschen" data-confirm-danger class="text-red-700 underline">Löschen</button>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            @if($manager)
                <form wire:submit="uploadFile" class="flex flex-wrap items-center gap-3 text-sm">
                    <input type="file" wire:model="upload" class="text-sm">
                    <span wire:loading wire:target="upload" class="text-sm text-gray-500">Wird hochgeladen …</span>
                    <label class="flex items-center gap-2 text-gray-700"><input type="checkbox" wire:model="uploadForParticipants" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> Auch für Teilnehmer (und deren Eltern)</label>
                    <button type="submit" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700" wire:loading.attr="disabled" wire:target="uploadFile,upload">Hochladen</button>
                </form>
                @error('upload')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            @endif
        </section>
    @endif

    @if($helperView)
        <section class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-semibold text-gray-900">Namensliste: {{ $participants->count() }} Teilnehmer</h2>
                <a href="{{ route('anmeldungen.print', $form) }}" target="_blank" rel="noopener" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700">Drucken</a>
            </div>
            <p class="text-xs text-gray-500">Du bist Betreuer. Du siehst die Felder, die der Organisator für Betreuer freigegeben hat. Vertraulich behandeln.</p>
            <div class="divide-y divide-gray-100">
                @forelse($participants as $r)
                    <div class="py-2 text-sm" wire:key="hp-{{ $r->id }}">
                        <p class="font-medium text-gray-900">{{ $r->user->name }}</p>
                        @if($helperFields !== [])
                            <dl class="mt-1 grid grid-cols-1 gap-x-4 gap-y-1 sm:grid-cols-2">
                                @foreach($helperFields as $f)
                                    <div><dt class="text-xs text-gray-500">{{ $f['label'] }}</dt><dd class="text-gray-900 whitespace-pre-line">{{ $r->answerLabel($f) }}</dd></div>
                                @endforeach
                            </dl>
                        @endif
                    </div>
                @empty
                    <p class="py-2 text-sm text-gray-500">Noch keine Anmeldungen.</p>
                @endforelse
            </div>
        </section>
    @endif

    @if($canRegister)
        <section class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-base font-semibold text-gray-900">Deine Anmeldung</h2>
            <livewire:anmeldungen.registration-form :form-id="$form->id" :key="'own-'.$form->id" />
        </section>
    @endif

    @if($manager)
        <section class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm space-y-3">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('anmeldungen.edit', $form) }}" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700">Bearbeiten</a>
                @if($form->status !== 'open')
                    <button type="button" wire:click="open" wire:confirm="{{ $form->opened_at ? 'Anmeldung wieder öffnen?' : 'Anmeldung öffnen?\nDie Kameraden und ihre Erziehungsberechtigten werden benachrichtigt.' }}" data-confirm-button="Anmeldung öffnen" class="rounded-lg bg-fw-red px-3 py-1.5 text-sm font-semibold text-white">{{ $form->opened_at ? 'Wieder öffnen' : 'Öffnen und benachrichtigen' }}</button>
                @else
                    <button type="button" wire:click="remind" wire:confirm="Erinnerung senden?\nSie geht an alle, die noch nicht geantwortet haben." data-confirm-button="Erinnerung senden" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700">Erinnern</button>
                    <button type="button" wire:click="close" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700">Schließen</button>
                @endif
                <a href="{{ route('anmeldungen.print', $form) }}" target="_blank" rel="noopener" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700">Drucken</a>
                <button type="button" wire:click="duplicate" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700">Kopieren</button>
                <button type="button" wire:click="delete" wire:confirm="Anmeldung löschen?\nAlle Antworten und Unterschriften gehen verloren." data-confirm-button="Anmeldung löschen" data-confirm-danger class="ml-auto text-sm text-red-700 underline">Löschen</button>
            </div>

            <h2 class="text-base font-semibold text-gray-900">Teilnehmer: {{ $registrations->where('status', 'registered')->count() }}{{ $form->max_participants ? ' von '.$form->max_participants : '' }} angemeldet{{ $declined > 0 ? ', '.$declined.($declined === 1 ? ' kommt nicht' : ' kommen nicht') : '' }}</h2>
            <div class="divide-y divide-gray-100">
                @forelse($registrations as $r)
                    @if($r->isDeclined())
                        <p class="py-2 text-sm" wire:key="r-{{ $r->id }}"><span class="font-medium text-gray-400 line-through">{{ $r->user->name }}</span>
                            <span class="text-gray-500">· kommt nicht (angegeben von {{ $r->signer_name }} am {{ $r->signed_at->copy()->setTimezone('Europe/Berlin')->format('d.m.Y') }})</span></p>
                        @continue
                    @endif
                    <div class="py-2" wire:key="r-{{ $r->id }}">
                        <button type="button" wire:click="$set('showId', {{ $showId === $r->id ? 'null' : $r->id }})" class="flex w-full items-center justify-between gap-3 text-left text-sm">
                            <span><span class="font-medium {{ $r->isActive() ? 'text-gray-900' : 'text-gray-400 line-through' }}">{{ $r->user->name }}</span>
                                <span class="text-gray-500">· {{ $r->isActive() ? 'unterschrieben von '.$r->signer_name.' am '.$r->signed_at->copy()->setTimezone('Europe/Berlin')->format('d.m.Y') : 'abgemeldet' }}</span></span>
                            <span class="text-xs text-fw-navy underline">{{ $showId === $r->id ? 'Zuklappen' : 'Angaben' }}</span>
                        </button>
                        @if($showId === $r->id)
                            <div class="mt-2 rounded-xl bg-gray-50 p-3 text-sm">
                                <dl class="grid grid-cols-1 gap-x-4 gap-y-1 sm:grid-cols-2">
                                    @foreach($form->fields as $f)
                                        <div><dt class="text-xs text-gray-500">{{ $f['label'] }}</dt><dd class="text-gray-900 whitespace-pre-line">{{ $r->answerLabel($f) }}</dd></div>
                                    @endforeach
                                </dl>
                                @if($form->consents !== [])<p class="mt-2 text-xs text-gray-600">Alle {{ count($form->consents) }} Erklärungen bestätigt.</p>@endif
                                <div class="mt-2 flex flex-wrap gap-4">
                                    @if($r->signature)<figure><img src="data:image/png;base64,{{ $r->signature }}" alt="Unterschrift {{ $r->signer_name }}" class="h-16 rounded border border-gray-200 bg-white"><figcaption class="text-xs text-gray-500">{{ $r->signer_name }}</figcaption></figure>@endif
                                    @if($r->member_signature)<figure><img src="data:image/png;base64,{{ $r->member_signature }}" alt="Unterschrift {{ $r->user->name }}" class="h-16 rounded border border-gray-200 bg-white"><figcaption class="text-xs text-gray-500">{{ $r->user->name }}</figcaption></figure>@endif
                                </div>
                                @if($r->isActive())<button type="button" wire:click="cancelFor({{ $r->id }})" wire:confirm="{{ $r->user->name }} abmelden?\nGesundheitsangaben werden dabei gelöscht." data-confirm-button="Abmelden" data-confirm-danger class="mt-2 text-xs text-red-700 underline">Abmelden</button>@endif
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="py-2 text-sm text-gray-500">Noch keine Anmeldungen.</p>
                @endforelse
            </div>
            @if($missing->isNotEmpty())
                <details class="text-sm">
                    <summary class="cursor-pointer text-gray-600">Noch keine Antwort ({{ $missing->count() }})</summary>
                    <p class="mt-1 text-gray-500">{{ $missing->pluck('name')->implode(', ') }}</p>
                </details>
            @endif
        </section>

        <section class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm space-y-3">
            <h2 class="text-base font-semibold text-gray-900">Teilnehmerliste senden</h2>
            <p class="text-xs text-gray-500">Verschickt die Liste als PDF – mit den Feldern „für Betreuer sichtbar“{{ $helperFields === [] ? ' (zurzeit keins, also nur Namen)' : ': '.collect($helperFields)->pluck('label')->implode(', ') }}. Das PDF wird nicht gespeichert; der Versand wird protokolliert.</p>
            <form wire:submit="sendList" wire:confirm="Teilnehmerliste senden?\nSie geht jetzt als PDF an die gewählten Empfänger." data-confirm-button="Liste senden" class="space-y-2">
                <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="sendToHelpers" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> An die Betreuer{{ $helpers->isNotEmpty() ? ' ('.$helpers->pluck('name')->implode(', ').')' : ' (keine eingetragen)' }}</label>
                <label class="block text-sm text-gray-700" for="an-send-to">Weitere Adressen (z. B. eine Behörde, die die Liste verlangt; mehrere mit Komma)</label>
                <textarea id="an-send-to" wire:model="sendTo" rows="2" maxlength="2000" placeholder="jugendamt@example.com" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-fw-red focus:ring-fw-red"></textarea>
                @error('sendTo')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                <button type="submit" class="rounded-lg bg-fw-red px-3 py-1.5 text-sm font-semibold text-white">Teilnehmerliste senden</button>
            </form>
            @if($sends->isNotEmpty())
                <div class="text-sm">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Zuletzt verschickt</h3>
                    <ul class="mt-1 space-y-1 text-gray-700">
                        @foreach($sends as $send)
                            <li wire:key="send-{{ $send->id }}">{{ $send->sent_at->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i') }} Uhr von {{ $send->sent_by_name }} an {{ implode(', ', $send->recipients) }} ({{ $send->participants }} Teilnehmer)</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endif
</div>
