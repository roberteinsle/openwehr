<?php

namespace Modules\Kleiderkammer\src\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A member's clothing size for one item type ("Konfektionsgröße"). */
class MemberSize extends Model
{
    protected $table = 'kk_member_sizes';

    /**
     * The sizes of $user; also the relation kleiderkammerSizes on the core User (service provider)
     *
     * @return HasMany<self, User>
     */
    public static function of(User $user): HasMany
    {
        return $user->hasMany(self::class);
    }

    protected $fillable = [
        'user_id',
        'item_type_id',
        'group_id',
        'size_id',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ItemType, $this> */
    public function itemType(): BelongsTo
    {
        return $this->belongsTo(ItemType::class, 'item_type_id');
    }

    /** @return BelongsTo<ItemGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(ItemGroup::class, 'group_id');
    }

    /** @return BelongsTo<Size, $this> */
    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class, 'size_id');
    }
}
