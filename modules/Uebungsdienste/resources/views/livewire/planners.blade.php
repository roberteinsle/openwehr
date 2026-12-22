<div class="space-y-4">
    <div>
        <h1 class="text-xl font-bold text-gray-900">Planer & @term('abteilungen')</h1>
        <p class="text-sm text-gray-500">Für welche @term('abteilungen') ein Übungsdienstplaner Dienste anlegt, ändert und löscht. Ohne Haken plant er für seine eigenen @term('abteilungen') (aus den Mitgliedsdaten); gehört er keiner an, für alle und die ganze Wehr. Der Vorstand plant immer alles. In der Jugendfeuerwehr plant der Jugendwart mit der Rolle und dem Haken bei der Jugendabteilung; die Betreuer (Funktion „Betreuer“) sehen nur deren Dienste mit Thema und Verantwortlichen, nicht die der Einsatzabteilung, und ändern aber nichts – außer du erlaubst es unten. Wer mehrere @term('abteilungen') hat, wählt beim Anlegen, für welche er gerade plant. Die Rolle „Übungsdienstplaner“ vergibst du unter Admin → Module. Admins dürfen immer alles.</p>
    </div>
    <section class="space-y-2 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
        <label class="flex items-start gap-2 text-sm text-gray-800">
            <input type="checkbox" wire:model.live="betreuerPlan" class="mt-0.5 rounded border-gray-300 text-fw-red focus:ring-fw-red">
            <span><strong>Betreuer dürfen planen</strong> – Betreuer legen ohne die Rolle Dienste ihrer Jugendabteilung an, ändern und löschen sie und tragen Thema und Verantwortliche ein. Ohne Haken sehen sie diese nur.</span>
        </label>
    </section>
    @if($flash)<p class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">{{ $flash }}</p>@endif
    @error('scope')<p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror
    @forelse($planners as $planner)
        <section class="space-y-2 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm" wire:key="p-{{ $planner->id }}">
            <p class="font-semibold text-gray-900">{{ $planner->name }}</p>
            <div class="flex flex-wrap gap-4 text-sm text-gray-700">
                @foreach($groups as $id => $name)
                    <label class="flex items-center gap-2"><input type="checkbox" value="{{ $id }}" wire:model="scopes.{{ $planner->id }}" class="rounded border-gray-300 text-fw-red focus:ring-fw-red"> {{ $name }}</label>
                @endforeach
            </div>
            <button type="button" wire:click="save({{ $planner->id }})" class="rounded-lg bg-fw-navy px-3 py-1.5 text-sm font-semibold text-white">Speichern</button>
        </section>
    @empty
        <p class="rounded-2xl border border-gray-100 bg-white p-4 text-sm text-gray-500">Noch niemand hat die Rolle „Übungsdienstplaner“.</p>
    @endforelse
</div>
