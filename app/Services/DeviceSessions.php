<?php

namespace App\Services;

use App\Models\LoginToken;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\DeviceName;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The devices a Kamerad is signed in on (rows of the database session table) and ending them, e.g. after a lost phone.
 * Logins are remembered (magic link with "remember"), so ending a session also renews the remember token:
 * otherwise the old cookie would sign the device in again. The push devices of the ended sessions go too.
 */
class DeviceSessions
{
    /**
     * Newest first; the session id never leaves the server (it would be a login), only "current" says which row is this device.
     *
     * @return Collection<int, array{device: string, last_active: CarbonImmutable, current: bool}>
     */
    public function for(User $user, ?string $currentId = null): Collection
    {
        return DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->get(['id', 'user_agent', 'last_activity'])
            ->map(fn (object $row) => [
                'device' => DeviceName::from($row->user_agent) ?? 'Unbekanntes Gerät',
                'last_active' => CarbonImmutable::createFromTimestamp((int) $row->last_activity),
                'current' => $currentId !== null && hash_equals((string) $row->id, $currentId),
            ]);
    }

    /**
     * "Auf allen anderen Geräten abmelden": every session but the current one, and every push device not switched on in it.
     * The caller has to give this device a new remember cookie (see Livewire\Profile\Devices), because the token changes.
     */
    public function endOthers(User $user, string $currentId): int
    {
        $ended = DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $currentId)->delete();
        PushSubscription::where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('session_id')->orWhere('session_id', '!=', $currentId))
            ->delete();
        $this->renewRememberToken($user);

        app(ActivityRecorder::class)->record('logout_others', User::class, $user->id, $user->name.' – '.$ended.' '.($ended === 1 ? 'Sitzung' : 'Sitzungen'), userId: $user->id);

        return $ended;
    }

    /** Admin: "Alle Sitzungen beenden" – the Kamerad is signed out everywhere and gets no more push until switching it on again */
    public function endAll(User $user, User $by): int
    {
        $ended = DB::table('sessions')->where('user_id', $user->id)->delete();
        PushSubscription::where('user_id', $user->id)->delete();
        $this->renewRememberToken($user);

        app(ActivityRecorder::class)->record('logout_all', User::class, $user->id, $user->name.' – '.$ended.' '.($ended === 1 ? 'Sitzung' : 'Sitzungen'), userId: $by->id);

        return $ended;
    }

    /**
     * Someone else (an admin) gave the Kamerad another address: the login starts anew with it. Whoever signed in with
     * the old one, perhaps not the Kamerad at all, is signed out everywhere, and passkeys and open links stop working.
     */
    public function addressReplaced(User $user): void
    {
        $ended = DB::table('sessions')->where('user_id', $user->id)->delete();
        PushSubscription::where('user_id', $user->id)->delete();
        LoginToken::where('user_id', $user->id)->whereNull('used_at')->delete();
        $passkeys = $user->passkeys()->delete();
        $this->renewRememberToken($user);

        // A Kamerad without any login so far: nothing ended, nothing to tell
        if ($ended + $passkeys > 0) {
            app(ActivityRecorder::class)->record('logout_all', User::class, $user->id, $user->name.' – neue E-Mail-Adresse, '.$ended.' '.($ended === 1 ? 'Sitzung' : 'Sitzungen').', '.$passkeys.' '.($passkeys === 1 ? 'Passkey' : 'Passkeys'), userId: Auth::guard('web')->id());
        }
    }

    /** Written directly: no model events, the activity entry above says what happened */
    private function renewRememberToken(User $user): void
    {
        $token = Str::random(60);
        DB::table('users')->where('id', $user->id)->update(['remember_token' => $token]);
        $user->setRememberToken($token);
    }
}
