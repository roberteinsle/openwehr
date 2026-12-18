<?php

namespace Modules\Aufgaben\src\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * A Kamerad assigned to a task, with their own "Erledigt"
 *
 * @property ?Carbon $done_at
 * @property ?string $done_note
 */
class TaskAssignee extends Pivot
{
    protected $table = 'au_task_user';

    public $incrementing = true;

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }
}
