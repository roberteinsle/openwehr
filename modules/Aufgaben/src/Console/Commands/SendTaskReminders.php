<?php

namespace Modules\Aufgaben\src\Console\Commands;

use Illuminate\Console\Command;
use Modules\Aufgaben\src\Services\TaskService;

class SendTaskReminders extends Command
{
    protected $signature = 'aufgaben:remind';

    protected $description = 'Remind assigned Kameraden of open tasks before and after the due date (once each)';

    public function handle(TaskService $tasks): int
    {
        $this->info('Erinnert: '.$tasks->remind());

        return self::SUCCESS;
    }
}
