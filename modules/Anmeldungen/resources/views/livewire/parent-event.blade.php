<div class="space-y-3">
    @foreach($forms as $form)
        <div class="rounded-xl border border-fw-navy/20 p-3 space-y-3" wire:key="pe-{{ $form->id }}" data-current-event="{{ $form->id }}">
            <div class="flex flex-wrap items-center gap-2">
                <p class="font-semibold text-gray-900">{{ $form->title }}</p>
                @if($form->hasStarted())
                    <span class="inline-block rounded-full bg-fw-red px-2.5 py-0.5 text-xs font-semibold text-white">läuft</span>
                @else
                    <x-countdown :at="$form->startsAt()" :all-day="$form->start_time === null" />
                @endif
            </div>
            <p class="text-sm text-gray-600">{{ $child->name }} ist angemeldet.</p>
            @include('anmeldungen::partials.event-facts', ['form' => $form])
            @if($form->description)<div class="md text-sm text-gray-800">{!! \App\Support\Markdown::html($form->description) !!}</div>@endif
            @if(($files[$form->id] ?? collect())->isNotEmpty())
                <div class="text-sm">
                    <p class="font-medium text-gray-700">Unterlagen</p>
                    <ul class="mt-1 space-y-1">
                        @foreach($files[$form->id] as $file)
                            <li><a href="{{ route('anmeldungen.parent-file', $file->id) }}" target="_blank" rel="noopener" class="text-fw-navy underline">{{ $file->filename }}</a> <span class="text-xs text-gray-500">{{ $file->sizeLabel() }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    @endforeach
</div>
