<?php

namespace Modules\Personalverwaltung\src\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An Ehrung a Kamerad received
 *
 * @property Carbon $awarded_on
 */
class Honor extends Model
{
    protected $table = 'pm_honors';

    protected $fillable = ['user_id', 'honor_type_id', 'title', 'awarded_on', 'awarded_by', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['awarded_on' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<HonorType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(HonorType::class, 'honor_type_id');
    }
}
