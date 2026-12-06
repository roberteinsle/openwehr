<?php

namespace Modules\Kleiderkammer\src\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's note to the Kleiderwart about a piece of equipment issued to them: a Mangel (defect) or a
 * Wäsche request (washing, the body is the reason). Handled = erledigt / gewaschen.
 * The other direction is a Wäsche-Aufforderung (wash_order): Betreuer, Jugendwart or Kleiderwart ask the member
 * (or the parents) to wash the item at home; the member or a parent reports it washed (handled_by_name).
 *
 * @property string $kind
 */
class EquipmentMessage extends Model
{
    public const KINDS = ['defect' => 'Mangel', 'washing' => 'Wäsche', 'wash_order' => 'Wäsche-Aufforderung'];

    protected $table = 'kk_equipment_messages';

    protected $fillable = ['user_id', 'issued_item_id', 'item_label', 'body', 'kind', 'handled_at', 'handled_by', 'requested_by', 'handled_by_name'];

    protected $attributes = ['kind' => 'defect'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<IssuedItem, $this> */
    public function issuedItem(): BelongsTo
    {
        return $this->belongsTo(IssuedItem::class);
    }

    /** @return BelongsTo<User, $this> who called for the Wäsche (wash_order) */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isHandled(): bool
    {
        return $this->handled_at !== null;
    }

    public function isWashing(): bool
    {
        return $this->kind === 'washing';
    }

    public function isWashOrder(): bool
    {
        return $this->kind === 'wash_order';
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /** offen/erledigt, for Wäsche angefordert/gewaschen, for a Wäsche-Aufforderung zu waschen/gewaschen */
    public function stateLabel(): string
    {
        if ($this->isWashOrder()) {
            return $this->isHandled() ? 'gewaschen' : 'zu waschen';
        }

        return $this->isWashing() ? ($this->isHandled() ? 'gewaschen' : 'angefordert') : ($this->isHandled() ? 'erledigt' : 'offen');
    }
}
