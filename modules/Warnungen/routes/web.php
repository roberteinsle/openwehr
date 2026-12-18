<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Warnungen\src\Services\WarningService;

Route::middleware(['auth', 'active', 'module:warnungen'])->prefix('warnungen')->name('warnungen.')->group(function () {
    Route::get('/', fn () => view('warnungen::pages.index', [
        'current' => WarningService::current(),
        'recent' => WarningService::recent(),
        'notifies' => WarningService::notifies(auth()->user()),
        'inAudience' => WarningService::inPushAudience(auth()->user()),
    ]))->name('index');

    // The own choice: bell and push for warnings on or off
    Route::post('/benachrichtigung', function (Request $request) {
        $data = $request->validate(['on' => ['required', 'boolean']]);
        WarningService::setNotifies($request->user(), (bool) $data['on']);

        return redirect()->route('warnungen.index')->with('status', $data['on'] ? 'Du bekommst wieder Benachrichtigungen zu Warnungen.' : 'Du bekommst keine Benachrichtigungen zu Warnungen mehr.');
    })->middleware('throttle:20,1')->name('notifications');
});
