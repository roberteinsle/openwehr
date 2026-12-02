<?php

namespace App\Models;

use App\Support\Retention;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** A Content-Security-Policy violation, grouped by directive, blocked source and page (App\Services\CspReports) */
class CspReport extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $fillable = ['directive', 'blocked', 'page', 'disposition', 'count', 'first_seen_at', 'last_seen_at'];

    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'count' => 'integer'];
    }

    public function prunable(): Builder
    {
        return static::where('last_seen_at', '<', now()->subDays(Retention::of('technical')));
    }
}
