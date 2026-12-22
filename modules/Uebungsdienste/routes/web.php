<?php

use App\Models\User;
use App\Services\ModuleRegistry;
use App\Services\ParentAccess;
use App\Support\FileResponse;
use Illuminate\Support\Facades\Route;
use Modules\Uebungsdienste\src\Models\Service;
use Modules\Uebungsdienste\src\Models\ServiceFile;
use Modules\Uebungsdienste\src\Services\ServicePlan;

$serveFile = fn (ServiceFile $file) => FileResponse::make(base64_decode((string) ServiceFile::whereKey($file->id)->value('data')), $file->filename);

// A file of the Hinweise für Teilnehmer: for the participants (Kalender Termin), also without access to the plan
Route::get('/uebungsdienste/datei/{file}', function (ServiceFile $file) use ($serveFile) {
    $user = auth()->user();
    abort_unless($user instanceof User && app(ModuleRegistry::class)->isActive('uebungsdienste') && ServicePlan::mayViewFiles($user, $file->service), 404);

    return $serveFile($file);
})->middleware(['auth', 'active', 'throttle:60,1'])->whereNumber('file')->name('uebungsdienste.file');

// Eltern-Bereich: the same file when the Dienst is for one of the parent's children
Route::get('/eltern/uebungsdienste/datei/{file}', function (ServiceFile $file) use ($serveFile) {
    abort_unless(app(ModuleRegistry::class)->isActive('uebungsdienste'), 404);
    abort_unless(app(ParentAccess::class)->children()->contains(fn ($child) => ServicePlan::mayViewFiles($child, $file->service)), 404);

    return $serveFile($file);
})->middleware(['parent', 'throttle:60,1'])->whereNumber('file')->name('uebungsdienste.parent-file');

Route::prefix('uebungsdienste')->name('uebungsdienste.')
    ->middleware(['auth', 'active', 'module:uebungsdienste'])
    ->group(function () {
        Route::get('/', fn () => view('uebungsdienste::pages.index'))->name('index');

        // Printable plan of a year; "Als PDF speichern" in the browser's print dialog
        Route::get('/druck', function () {
            $year = request()->integer('jahr') ?: ServicePlan::today()->year;
            $upcoming = request()->boolean('kommende');
            // The filter of the plan; an unknown Abteilung prints the whole plan, like the list
            $options = ServicePlan::groupOptions(auth()->user());
            $wanted = request()->query('abteilung');
            $group = is_string($wanted) && array_key_exists($wanted, $options) ? $wanted : '';

            return view('uebungsdienste::pages.print', [
                'year' => $year,
                'upcoming' => $upcoming,
                'group' => $group,
                'groupLabel' => $options[$group] ?? null,
                'services' => ServicePlan::visibleTo(auth()->user())->with('responsible')->whereYear('date', $year)
                    ->when($upcoming, fn ($q) => $q->whereDate('date', '>=', ServicePlan::today()))
                    ->orderBy('date')->orderBy('starts_at')->get()
                    ->filter(fn (Service $s) => $s->matchesGroup($group)),
            ]);
        })->name('print');

        // Admins: who plans for which Abteilung
        Route::get('/planer', fn () => view('uebungsdienste::pages.planners'))->name('planners');

        // Admins and Übungsdienstplaner plan the Dienste
        Route::middleware('can:plan-uebungsdienste')->group(function () {
            Route::get('/anlegen', fn () => view('uebungsdienste::pages.form', ['service' => null]))->name('create');
            // Orte & Kleidung: the same lists as in the Kalender and every other module
            Route::get('/orte-kleidung', fn () => view('uebungsdienste::pages.places'))->name('places');
            Route::get('/{service}/bearbeiten', fn (Service $service) => view('uebungsdienste::pages.form', compact('service')))
                ->whereNumber('service')->name('edit');
        });
    });
