<div class="mx-auto max-w-3xl space-y-4">
    <a href="{{ route('parents.child', $child) }}" class="inline-flex items-center gap-1 text-sm text-fw-navy">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
        Zurück zu {{ $child->name }}
    </a>

    <div class="space-y-2 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
        <h1 class="text-xl font-bold text-gray-900">{{ $form->title }}</h1>
        @include('anmeldungen::partials.event-facts', ['form' => $form])
        @if($form->deadline)<p class="text-sm text-gray-600">Anmeldeschluss: {{ $form->deadline->copy()->setTimezone('Europe/Berlin')->format('d.m.Y H:i') }} Uhr</p>@endif
        @if($form->description)<div class="md text-sm text-gray-800">{!! \App\Support\Markdown::html($form->description) !!}</div>@endif
        @if($form->healthFields() !== [])
            <p class="text-xs text-gray-500">Gesundheitsangaben werden verschlüsselt gespeichert und {{ $form->purgeDate() ? 'am '.$form->purgeDate()->format('d.m.Y') : $form->purge_days.' Tage nach der Veranstaltung' }} gelöscht.@if($form->health_purged_at) Sie sind bereits gelöscht.@endif</p>
        @endif
        @if($files->isNotEmpty())
            <div class="text-sm">
                <p class="font-medium text-gray-700">Unterlagen</p>
                <ul class="mt-1 space-y-1">
                    @foreach($files as $file)
                        <li><a href="{{ route('anmeldungen.parent-file', $file->id) }}" target="_blank" rel="noopener" class="text-fw-navy underline">{{ $file->filename }}</a> <span class="text-xs text-gray-500">{{ $file->sizeLabel() }}</span></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    <section class="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
        <h2 class="mb-3 text-base font-semibold text-gray-900">Anmeldung für {{ $child->name }}</h2>
        <livewire:anmeldungen.registration-form :form-id="$form->id" :child-id="$child->id" :key="'rf-'.$form->id.'-'.$child->id" />
    </section>
</div>
