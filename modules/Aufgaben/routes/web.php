<?php

use Illuminate\Support\Facades\Route;
use Modules\Aufgaben\src\Models\Task;
use Modules\Aufgaben\src\Services\TaskService;

Route::middleware(['auth', 'active', 'module:aufgaben'])->prefix('aufgaben')->name('aufgaben.')->group(function () {
    $page = fn (string $component, string $title, array $params = []) => view('aufgaben::pages.page', ['livewireComponent' => $component, 'title' => $title, 'params' => $params]);

    Route::get('/', fn () => $page('aufgaben.my-tasks', 'Meine Aufgaben'))->name('index');

    // The task itself: for the assigned Kameraden and the Aufgabenverteiler (the component checks it again)
    Route::get('/{task}', function (Task $task) use ($page) {
        abort_unless(TaskService::mayView(auth()->user(), $task), 403);

        return $page('aufgaben.task-detail', $task->title, ['item' => $task]);
    })->whereNumber('task')->name('show');

    Route::middleware('can:aufgaben-distribute')->group(function () use ($page) {
        Route::get('/verwalten', fn () => $page('aufgaben.task-list', 'Alle Aufgaben'))->name('manage');
        Route::get('/neu', fn () => $page('aufgaben.task-form', 'Neue Aufgabe'))->name('create');
        Route::get('/{task}/bearbeiten', fn (Task $task) => $page('aufgaben.task-form', $task->title.' bearbeiten', ['item' => $task]))->whereNumber('task')->name('edit');
    });
});
