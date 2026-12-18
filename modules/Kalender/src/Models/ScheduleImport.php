<?php

namespace Modules\Kalender\src\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An uploaded Dienstplan (Kalender\…\ScheduleImportService): a draft until it is applied, then undoable.
 *
 * @property int $id
 * @property string $filename
 * @property string $status draft | applied | undone
 * @property ?array $mappings
 * @property ?array $sheets
 * @property ?int $created_by
 * @property ?Carbon $applied_at
 * @property ?Carbon $undone_at
 * @property Carbon $created_at
 * @property-read ?User $creator
 */
class ScheduleImport extends Model
{
    protected $table = 'kal_imports';

    protected $fillable = ['filename', 'status', 'mappings', 'sheets', 'created_by', 'applied_at', 'applied_by', 'undone_at'];

    protected function casts(): array
    {
        return ['mappings' => 'array', 'sheets' => 'array', 'applied_at' => 'datetime', 'undone_at' => 'datetime'];
    }

    /** @return HasMany<ScheduleImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ScheduleImportRow::class, 'import_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function statusLabel(): string
    {
        return ['draft' => 'Entwurf, noch nicht übernommen', 'applied' => 'Übernommen', 'undone' => 'Rückgängig gemacht'][$this->status] ?? $this->status;
    }
}
