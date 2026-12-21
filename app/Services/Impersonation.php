<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * An admin sees the app exactly as a Kamerad does: logged in as the Kamerad, with the admin's id
 * kept in the session for "Zurück zum Admin". Admins and inactive Kameraden can't be taken over.
 * "Als Elternteil ansehen" does the same for an Erziehungsberechtigte(r): the admin's own login is set
 * aside and the guardian row signs in with the guard "guardian", so the Eltern-Bereich looks exactly as the
 * parent sees it (only their children, no Kamerad pages).
 */
class Impersonation
{
    public const SESSION_KEY = 'impersonator_id';

    /** Set while the admin looks through a guardian's eyes (guard "guardian" instead of "web") */
    public const PARENT_KEY = 'impersonating_parent';

    public function start(User $admin, User $member): void
    {
        if (! $admin->is_admin || $this->active()) {
            throw ValidationException::withMessages(['user' => 'Nur Admins können die App als Kamerad ansehen.']);
        }

        if ($member->is($admin) || $member->is_admin || ! $member->is_active) {
            throw ValidationException::withMessages(['user' => 'Admins und inaktive Kameraden lassen sich nicht übernehmen.']);
        }

        Log::info('Admin views the app as Kamerad', ['admin' => $admin->id, 'member' => $member->id]);
        app(ActivityRecorder::class)->record('impersonate', User::class, $member->id, $member->name, userId: $admin->id);
        session()->put(self::SESSION_KEY, $admin->id);
        Auth::guard('web')->login($member);
    }

    public function startParent(User $admin, Guardian $guardian): void
    {
        if (! $admin->is_admin || $this->active()) {
            throw ValidationException::withMessages(['user' => 'Nur Admins können die App als Elternteil ansehen.']);
        }

        if (blank($guardian->email) || ! $guardian->user?->is_active) {
            throw ValidationException::withMessages(['user' => 'Nur Erziehungsberechtigte eines aktiven Kameraden lassen sich ansehen.']);
        }

        Log::info('Admin views the app as parent', ['admin' => $admin->id, 'guardian' => $guardian->id]);
        app(ActivityRecorder::class)->record('impersonate_parent', Guardian::class, $guardian->id, $guardian->name.' (Elternteil von '.$guardian->user->name.')', userId: $admin->id);
        session()->put(self::SESSION_KEY, $admin->id);
        session()->put(self::PARENT_KEY, true);

        // Set the admin's login aside without logging out (a logout would renew the remember token and end the
        // admin's other remembered devices); the remember cookie goes too, or it would sign the admin in again
        $web = Auth::guard('web');
        session()->forget($web->getName());
        $web->forgetUser();
        Cookie::queue(Cookie::forget($web->getRecallerName()));

        Auth::guard('guardian')->login($guardian);
    }

    /** Back to the admin's own login; null if nobody was impersonated */
    public function stop(): ?User
    {
        $admin = User::find(session()->pull(self::SESSION_KEY));
        $parent = (bool) session()->pull(self::PARENT_KEY, false);

        if ($parent) {
            $guardian = Auth::guard('guardian');
            session()->forget($guardian->getName());
            $guardian->forgetUser();
        }

        if (! $admin?->is_admin || ! $admin->is_active) {
            Auth::guard('web')->logout();

            return null;
        }

        // The remember cookie was removed while looking as a parent: set it again
        Auth::guard('web')->login($admin, remember: $parent);

        return $admin;
    }

    public function active(): bool
    {
        return session()->has(self::SESSION_KEY);
    }

    public function asParent(): bool
    {
        return $this->active() && session()->has(self::PARENT_KEY);
    }

    public function impersonator(): ?User
    {
        return $this->active() ? User::find(session(self::SESSION_KEY)) : null;
    }
}
