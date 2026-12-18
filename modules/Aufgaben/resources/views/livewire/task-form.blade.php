@php($input = 'mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-base sm:text-sm focus:border-fw-red focus:ring-fw-red')
<form wire:submit="save" class="mx-auto max-w-2xl space-y-4 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
    <h1 class="text-xl font-bold text-gray-900">{{ $task ? $task->title.' bearbeiten' : 'Neue Aufgabe' }}</h1>
    @error('task')<p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror
    <label class="block text-sm text-gray-700">Was ist zu tun?<input type="text" wire:model="form.title" maxlength="150" placeholder="z. B. Zelte aus dem Lager holen" class="{{ $input }}"></label>
    @error('title')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
    <label class="block text-sm text-gray-700">Beschreibung (optional)<textarea wire:model="form.description" rows="3" maxlength="2000" class="{{ $input }}"></textarea></label>
    @error('description')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <label class="block text-sm text-gray-700">Fällig bis<input type="date" wire:model="form.due_on" class="{{ $input }}"></label>
        <label class="block text-sm text-gray-700">Anlass (optional)
            <select wire:model="form.occasion" class="{{ $input }}">
                <option value="">– kein Anlass –</option>
                @foreach($occasions as $ref => $label)<option value="{{ $ref }}">{{ $label }}</option>@endforeach
            </select>
        </label>
    </div>
    @error('due_on')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
    @error('occasion')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
    <label class="block text-sm text-gray-700">Zuständig
        <select multiple size="8" wire:model="form.user_ids" class="{{ $input }}">
            @foreach($people as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
        </select>
        <span class="mt-1 block text-xs text-gray-500">Eine oder mehrere Personen, mehrere mit Strg/Cmd. Sie bekommen Glocke, Push und Mail; jede Person meldet ihren Teil als erledigt.</span>
    </label>
    @error('user_ids')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
    <div class="flex gap-2">
        <button type="submit" class="rounded-lg bg-fw-red px-4 py-2 text-sm font-semibold text-white">Speichern</button>
        <a href="{{ $task ? route('aufgaben.show', $task) : route('aufgaben.manage') }}" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm text-gray-700">Abbrechen</a>
    </div>
</form>
