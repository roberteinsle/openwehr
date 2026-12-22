<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An e-mail address entered after scanning a Zugangsblatt, waiting for its confirmation by mail.
 *
 * @property int $id
 * @property int $access_code_id
 * @property int $user_id
 * @property ?string $name
 * @property string $email
 * @property ?string $token_hash
 * @property Carbon $expires_at
 * @property ?Carbon $confirmed_at
 * @property Carbon $created_at
 */
class AccessRequest extends Model
{
    use MassPrunable;

    public const KEEP_DAYS = 90;

    public $timestamps = false;

    protected $fillable = ['access_code_id', 'user_id', 'name', 'email', 'token_hash', 'expires_at', 'confirmed_at', 'created_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'confirmed_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<AccessCode, $this> */
    public function code(): BelongsTo
    {
        return $this->belongsTo(AccessCode::class, 'access_code_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
