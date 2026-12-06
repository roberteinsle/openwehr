<?php

namespace Modules\Kalender\src\Models;

use App\Models\Guardian;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A parent's own Rückmeldung to a Termin for "Eltern der Abteilung" (they answer for themselves, not for the
 * child). One per address: parent_hash = App\Support\Audience::parentHash, so siblings' parents answer once.
 *
 * @property int $id
 * @property int $event_id
 * @property string $parent_hash
 * @property ?int $guardian_id
 * @property string $name
 * @property string $status
 * @property ?string $comment
 * @property Carbon $updated_at
 */
class ParentResponse extends Model
{
    protected $table = 'kal_parent_responses';

    protected $fillable = ['event_id', 'parent_hash', 'guardian_id', 'name', 'status', 'comment'];

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    /** @return BelongsTo<Guardian, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function label(): string
    {
        return Response::labelOf($this->status);
    }
}
