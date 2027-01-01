{{-- The Diensthistorie grouped by kind; $edit: the Personalverwaltung corrects it and attaches Nachweise; $fileRoute: download route --}}
@php($edit = $edit ?? false)
@foreach(\Modules\Personalverwaltung\src\Models\HistoryEntry::headings() as $kind => $heading)
    @if(isset($history[$kind]))
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $heading }}</p>
            <ul class="mt-1 divide-y divide-gray-100">
                @foreach($history[$kind] as $entry)
                    <li class="flex flex-wrap items-start justify-between gap-2 py-1.5 text-sm" wire:key="h-{{ $entry->id }}">
                        @if($edit && $editing === $entry->id)
                            <div class="w-full space-y-2">
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-4">
                                    <label class="block text-xs text-gray-600 sm:col-span-2">Bezeichnung<input type="text" wire:model="edit.label" @disabled($entry->isCurrent()) class="mt-1 w-full rounded-lg border border-gray-300 px-2 py-1 text-sm disabled:bg-gray-50"></label>
                                    <label class="block text-xs text-gray-600">seit<input type="date" wire:model="edit.since" class="mt-1 w-full rounded-lg border border-gray-300 px-2 py-1 text-sm"></label>
                                    <label class="block text-xs text-gray-600">bis<input type="date" wire:model="edit.until" @disabled($entry->isCurrent() || $entry->kind === 'event') class="mt-1 w-full rounded-lg border border-gray-300 px-2 py-1 text-sm disabled:bg-gray-50"></label>
                                </div>
                                <label class="block text-xs text-gray-600">Bemerkung <span class="text-gray-500">(optional)</span><input type="text" wire:model="edit.note" maxlength="300" class="mt-1 w-full rounded-lg border border-gray-300 px-2 py-1 text-sm"></label>
                                <div class="flex gap-3"><button type="button" wire:click="saveEdit" class="text-fw-navy underline">Speichern</button><button type="button" wire:click="$set('editing', null)" class="text-gray-500 underline">Abbrechen</button></div>
                            </div>
                        @else
                            <span class="min-w-0"><span class="{{ $entry->isCurrent() ? 'font-semibold text-gray-900' : 'text-gray-700' }}">{{ $entry->label }}</span>
                                @if($entry->note)<span class="block text-xs text-gray-500">{{ $entry->note }}</span>@endif
                                @foreach($entry->files as $file)
                                    <span class="mt-0.5 flex items-center gap-2 text-xs"><a href="{{ route('personalverwaltung.history-file', $file) }}" class="text-fw-navy underline">📎 {{ $file->filename }}</a>
                                        @if($edit)<button type="button" wire:click="deleteFile({{ $file->id }})" wire:confirm="Nachweis löschen?\nDie Datei ist danach weg." data-confirm-button="Nachweis löschen" data-confirm-danger class="text-red-600 underline">entfernen</button>@endif</span>
                                @endforeach
                                @if($edit && $attaching === $entry->id)
                                    <span class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                        <input type="file" wire:model="upload" accept="application/pdf,image/jpeg,image/png" class="text-xs">
                                        <span wire:loading wire:target="upload" class="text-sm text-gray-500">Wird hochgeladen …</span>
                                        <button type="button" wire:click="saveFile" wire:loading.attr="disabled" wire:target="saveFile,upload" class="disabled:opacity-50 rounded border border-gray-300 bg-white px-2 py-0.5 font-semibold text-gray-700">Hochladen</button>
                                        <button type="button" wire:click="$set('attaching', null)" class="text-gray-500 underline">Abbrechen</button>
                                        @error('upload')<span class="block w-full text-red-600">{{ $message }}</span>@enderror
                                    </span>
                                @endif</span>
                            <span class="flex items-center gap-3 text-xs text-gray-500">{{ $entry->period() }}
                                @if($edit)
                                    <button type="button" wire:click="startEdit({{ $entry->id }})" class="text-fw-navy underline">Ändern</button>
                                    <button type="button" wire:click="$set('attaching', {{ $entry->id }})" class="text-fw-navy underline">Nachweis</button>
                                    @unless($entry->isCurrent())<button type="button" wire:click="deleteStage({{ $entry->id }})" wire:confirm="Station löschen?\nSie verschwindet mit ihren Nachweisen aus der Diensthistorie." data-confirm-button="Station löschen" data-confirm-danger class="text-red-600 underline">Löschen</button>@endunless
                                @endif
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
@endforeach
@if($history->isEmpty())<p class="text-sm text-gray-500">Noch keine Laufbahn erfasst.</p>@endif
