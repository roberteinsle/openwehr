<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One of the two QR codes on the Zugangsblatt of a child in the Jugendfeuerwehr (App\Services\YouthAccess).
 *
 * @property int $id
 * @property int $user_id
 * @property string $kind
 * @property string $token
 * @property Carbon $expires_at
 */
class AccessCode extends Model
{
    public const CHILD = 'child';

    public const PARENT = 'parent';

    protected $fillable = ['user_id', 'kind', 'token', 'token_hash', 'expires_at'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<AccessRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(AccessRequest::class);
    }

    public function isForParents(): bool
    {
        return $this->kind === self::PARENT;
    }

    public function url(): string
    {
        return route('youth-access.show', ['code' => $this->token]);
    }
}
