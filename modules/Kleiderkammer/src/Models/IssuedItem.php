<?php

namespace Modules\Kleiderkammer\src\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Kleiderkammer\src\Concerns\TracksUser;

/** @property ?int $group_id */
class IssuedItem extends Model
{
    use SoftDeletes, TracksUser;

    protected $table = 'kk_issued_items';

    /**
     * What $user has right now; also the relation kleiderkammerItems on the core User (service provider)
     *
     * @return HasMany<self, User>
     */
    public static function openOf(User $user): HasMany
    {
        return $user->hasMany(self::class)->whereNull('returned_at');
    }

    protected $fillable = [
        'store_id',
        'user_id',
        'item_id',
        'item_type_id',
        'size_id',
        'group_id',
        'quantity',
        'issued_at',
        'returned_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    /** @return BelongsTo<ItemType, $this> */
    public function itemType(): BelongsTo
    {
        return $this->belongsTo(ItemType::class, 'item_type_id');
    }

    /** @return BelongsTo<Size, $this> */
    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class, 'size_id');
    }

    /** @return BelongsTo<ItemGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(ItemGroup::class, 'group_id');
    }

    /** @return HasMany<EquipmentMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(EquipmentMessage::class);
    }

    public function isOpen(): bool
    {
        return $this->returned_at === null;
    }

    public function isReturned(): bool
    {
        return $this->returned_at !== null;
    }
}
