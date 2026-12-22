<?php

use App\Services\ModuleRegistry;
use App\Services\ParentAccess;
use App\Support\FileResponse;
use Illuminate\Support\Facades\Route;
use Modules\Anmeldungen\src\Http\Middleware\EnsureParticipantAccess;
use Modules\Anmeldungen\src\Livewire\FormEditor;
use Modules\Anmeldungen\src\Livewire\FormList;
use Modules\Anmeldungen\src\Livewire\FormView;
use Modules\Anmeldungen\src\Livewire\ParentForm;
use Modules\Anmeldungen\src\Models\Form;
use Modules\Anmeldungen\src\Models\FormFile;
use Modules\Anmeldungen\src\Services\RegistrationService;

// Eltern-Bereich: a file meant for the participants of an Anmeldung one of the parent's children is registered for
Route::get('/eltern/anmeldungen/datei/{file}', function (FormFile $file, RegistrationService $service) {
    abort_unless(app(ModuleRegistry::class)->isActive(RegistrationService::MODULE), 404);
    abort_unless($file->for_participants && $file->form->status !== 'draft'
        && app(ParentAccess::class)->children()->contains(fn ($child) => $service->isRegistered($file->form, $child)), 404);

    return FileResponse::make($file->bytes(), $file->filename);
})->middleware(['parent', 'throttle:60,1'])->whereNumber('file')->name('anmeldungen.parent-file');

// Eltern-Bereich: one Anmeldung of the child, to fill in and sign
Route::get('/eltern/{child}/anmeldungen/{form}', ParentForm::class)->middleware('parent')
    ->whereNumber('child')->whereNumber('form')->name('anmeldungen.parent-form');

// The list and a form: children registered by their parents see them without module access of their own
Route::prefix('anmeldungen')->name('anmeldungen.')->middleware(['auth', 'active', EnsureParticipantAccess::class])->group(function () {
    Route::get('/', FormList::class)->name('index');
    Route::get('/{form}', FormView::class)->whereNumber('form')->name('show');
});

Route::prefix('anmeldungen')->name('anmeldungen.')->middleware(['auth', 'active', 'module:anmeldungen'])->group(function () {
    Route::get('/neu', FormEditor::class)->middleware('can:anmeldungen-manage')->name('create');
    Route::get('/{form}/bearbeiten', FormEditor::class)->whereNumber('form')->middleware('can:anmeldungen-manage')->name('edit');

    // Teilnehmerliste for the folder on the trip: organisers with every field (health answers while they
    // exist), Betreuer with the fields released for them
    Route::get('/{form}/drucken', function (Form $form, RegistrationService $service) {
        return view('anmeldungen::pages.print', [
            'form' => $form,
            'fields' => $service->listFieldsFor($form, auth()->user()),
            'registrations' => $service->participants($form),
            'helpers' => $form->helpers()->orderBy('name')->get(),
        ]);
    })->whereNumber('form')->middleware('can:viewList,form')->name('print');

    // Files at the Anmeldung (Infomappe …), served only through FileResponse
    Route::get('/datei/{file}', fn (FormFile $file) => FileResponse::make($file->bytes(), $file->filename))
        ->whereNumber('file')->middleware(['can:view,file', 'throttle:60,1'])->name('file');
});
