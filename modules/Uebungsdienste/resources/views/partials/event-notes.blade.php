{{--
    Hinweise für Teilnehmer of an Übungsdienst at its Kalender Termin (event detail, Eltern-Bereich): the Markdown text
    and the files. $event = the Termin (managed_by uebungsdienste), $childId set in the Eltern-Bereich (parent file route).
    Without the module or the Dienst the Termin's plain description stays.
--}}
@php($udService = app(\App\Services\ModuleRegistry::class)->isActive('uebungsdienste') ? \Modules\Uebungsdienste\src\Models\Service::with('files')->where('event_id', $event->id)->first() : null)
@if($udService && ($udService->hints || $udService->files->isNotEmpty()))
    <div class="{{ $class ?? 'mt-4' }} space-y-2 rounded-xl bg-amber-50/60 p-3">
        <p class="text-xs font-semibold uppercase tracking-wide text-amber-800">Hinweise für Teilnehmer</p>
        @if($udService->hints)<div class="md text-sm text-gray-800">{{ \App\Support\Markdown::html($udService->hints) }}</div>@endif
        @if($udService->files->isNotEmpty())
            <ul class="space-y-1 text-sm">
                @foreach($udService->files as $file)
                    <li><a href="{{ route(isset($childId) ? 'uebungsdienste.parent-file' : 'uebungsdienste.file', $file) }}" target="_blank" rel="noopener" class="text-fw-navy underline">📎 {{ $file->filename }}</a> <span class="text-xs text-gray-500">{{ $file->sizeLabel() }}</span></li>
                @endforeach
            </ul>
        @endif
    </div>
@elseif($event->description)
    <p class="{{ $class ?? 'mt-4' }} whitespace-pre-line text-sm text-gray-800">{{ $event->description }}</p>
@endif
