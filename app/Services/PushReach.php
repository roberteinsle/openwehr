<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\PushReminderNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Who the Wehr reaches by push: active Kameraden with a login, with or without a device in
 * push_subscriptions. Admins see the figure on the dashboard and on Kameraden → Push-Erreichbarkeit,
 * and send those without a device a short mail on how to install the app and switch push on.
 */
class PushReach
{
    /** A Kamerad gets the reminder at most once in this many days */
    public const REMIND_DAYS = 7;

    /** @return Builder<User> active Kameraden who can sign in (members without e-mail never get push) */
    private function audience(): Builder
    {
        return User::query()->active()->whereNotNull('email')->where('email', '!=', '');
    }

    /** @return array{reachable: int, total: int} */
    public function summary(): array
    {
        $total = $this->audience()->count();
        $reachable = $this->audience()->whereIn('id', PushSubscription::select('user_id'))->count();

        return ['reachable' => $reachable, 'total' => $total];
    }

    /** @return Collection<int, User> the Kameraden without a push device: who has never signed in first, then A–Z */
    public function unreachable(): Collection
    {
        return $this->audience()->whereNotIn('id', PushSubscription::select('user_id'))->orderByRaw('last_login_at IS NOT NULL')->orderBy('name')->get();
    }

    public function mayRemind(User $user): bool
    {
        $remindedAt = Carbon::make($user->push_reminded_at);

        return $remindedAt === null || $remindedAt->lt(now()->subDays(self::REMIND_DAYS));
    }

    /**
     * Mails the given Kameraden (all without a device when null) the push guide. Skips who has a
     * device by now, has no login or got the mail within REMIND_DAYS; each Kamerad is claimed with an
     * atomic update first, so a double click sends once. A failed mail is reported, never thrown.
     *
     * @param  ?array<int>  $userIds
     * @return int how many were mailed
     */
    public function remind(User $by, ?array $userIds = null): int
    {
        $query = $this->audience()->whereNotIn('id', PushSubscription::select('user_id'));
        if ($userIds !== null) {
            $query->whereIn('id', $userIds);
        }

        $sent = 0;
        $cutoff = now()->subDays(self::REMIND_DAYS);
        foreach ($query->get() as $user) {
            $claimed = User::whereKey($user->id)
                ->where(fn ($q) => $q->whereNull('push_reminded_at')->orWhere('push_reminded_at', '<', $cutoff))
                ->toBase()->update(['push_reminded_at' => Carbon::now()]);
            if ($claimed === 0) {
                continue;
            }
            try {
                $user->notify(new PushReminderNotification($by->name));
                $sent++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        if ($sent > 0) {
            app(ActivityRecorder::class)->record('push_reminder', User::class, null, $sent.' '.($sent === 1 ? 'Kamerad' : 'Kameraden').' an Push erinnert', userId: $by->id);
        }

        return $sent;
    }
}
