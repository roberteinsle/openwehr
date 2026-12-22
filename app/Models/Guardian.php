<?php

namespace App\Models;

use App\Services\MagicLinkService;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An Erziehungsberechtigte(r) of a Kamerad, e.g. in the Jugendfeuerwehr. They get the Kalender mails of
 * the child and answer for it with a signed link, or sign in with their address (guard "guardian") to the
 * Eltern-Bereich. One row per child: siblings share the address, App\Services\ParentAccess joins them.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $email
 * @property ?string $phone
 * @property ?Carbon $last_login_at
 */
class Guardian extends Model implements AuthenticatableContract
{
    use Authenticatable, Notifiable;

    protected $fillable = ['user_id', 'name', 'email', 'phone'];

    protected $hidden = ['remember_token'];

    protected function casts(): array
    {
        return ['last_login_at' => 'datetime'];
    }

    /** Another address is another person's login: open links and remembered logins of the old one end (sessions: ParentAccess) */
    protected static function booted(): void
    {
        static::updated(function (Guardian $guardian) {
            if ($guardian->wasChanged('email') && MagicLinkService::normalize((string) $guardian->getOriginal('email')) !== MagicLinkService::normalize($guardian->email)) {
                LoginToken::where('guardian_id', $guardian->id)->whereNull('used_at')->delete();
                DB::table('guardians')->where('id', $guardian->id)->update(['remember_token' => Str::random(60)]);
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
