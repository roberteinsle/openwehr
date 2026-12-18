<?php

namespace Modules\Aufgaben;

use App\Models\User;
use App\Services\DashboardRegistry;
use App\Services\ModuleRegistry;
use App\Support\ModuleNav;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Modules\Aufgaben\src\Console\Commands\SendTaskReminders;
use Modules\Aufgaben\src\Livewire\MyTasks;
use Modules\Aufgaben\src\Livewire\TaskDetail;
use Modules\Aufgaben\src\Livewire\TaskForm;
use Modules\Aufgaben\src\Livewire\TaskList;
use Modules\Aufgaben\src\Models\Task;
use Modules\Aufgaben\src\Services\TaskService;

/**
 * Aufgaben: Wehrführung, Jugendwart & Co. (role Aufgabenverteiler) hand out tasks with a due date to one or
 * more Kameraden, optionally for an Anlass from the core OccasionRegistry (Kalender Termin, Anmeldung);
 * reminders before and after the due date, "Erledigt" with a note tells the creator.
 */
class AufgabenServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TaskService::class);
    }

    public function boot(): void
    {
        $base = __DIR__;

        $this->loadViewsFrom($base.'/resources/views', 'aufgaben');
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group($base.'/routes/web.php');
        }
        $this->loadMigrationsFrom($base.'/database/migrations');

        $this->commands([SendTaskReminders::class]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $output = is_writable('/proc/1/fd/2') ? '/proc/1/fd/2' : storage_path('logs/schedule.log');

            $schedule->command(SendTaskReminders::class)->dailyAt('07:20')->timezone('Europe/Berlin')->withoutOverlapping()->appendOutputTo($output);
        });

        Gate::define('aufgaben-distribute', fn (User $user) => TaskService::canDistribute($user));

        foreach (['my-tasks' => MyTasks::class, 'task-list' => TaskList::class, 'task-detail' => TaskDetail::class, 'task-form' => TaskForm::class] as $name => $class) {
            Livewire::component('aufgaben.'.$name, $class);
        }

        app(ModuleRegistry::class)->register(
            'aufgaben',
            'Aufgaben',
            'Aufgaben mit Zuständigen und Frist verteilen, z. B. fürs Zeltlager – mit Erinnerung und „Erledigt“-Meldung',
            roles: [TaskService::ROLE],
            provider: self::class,
            route: 'aufgaben.index',
        );

        // Start page: the own open tasks, the next due first; red while one is overdue
        app(DashboardRegistry::class)->register('aufgaben', 'mine', function (User $user) {
            $open = app(TaskService::class)->openFor($user);
            if ($open->isEmpty()) {
                return null;
            }

            return view('aufgaben::cards.mine', [
                'count' => $open->count(),
                'overdue' => $open->filter(fn (Task $t) => $t->isOverdue())->count(),
                'next' => $open->first(),
            ])->render();
        });

        // The Modulleiste: the own tasks for everyone, all tasks for the Aufgabenverteiler
        app(ModuleRegistry::class)->navigation('aufgaben', fn (User $u) => [
            'tabs' => [
                ModuleNav::tab('Meine Aufgaben', 'aufgaben.index', TaskService::canDistribute($u) ? [] : ['aufgaben.show']),
                TaskService::canDistribute($u) ? ModuleNav::tab('Alle Aufgaben', 'aufgaben.manage', ['aufgaben.show', 'aufgaben.create', 'aufgaben.edit'],
                    badge: Task::open()->where('due_on', '<', TaskService::today()->toDateString())->count()) : null,
            ],
        ]);
    }
}
