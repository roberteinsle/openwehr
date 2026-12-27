<?php

namespace App\Services;

use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Daily limits for the paid Google requests (config/services.php → google.daily), so neither a mistake nor
 * a single account runs up costs: one counter per service and Berlin day for the whole Wehr and one per
 * Kamerad, who may use at most half of it. Requests without a Kamerad (an alarm) only count for the Wehr.
 * Over the limit the callers go on without Google: plain address field, OpenStreetMap or the map.
 */
class GoogleQuota
{
    public const GEOCODING = 'geocoding';

    public const AUTOCOMPLETE = 'autocomplete';

    public const DETAILS = 'details';

    /** Longer than any day; the date in the key separates the days */
    private const KEEP_SECONDS = 100000;

    /** Counts one request and says whether it may be sent. The counters are atomic, call it right before sending. */
    public function take(string $service): bool
    {
        $limit = $this->limit($service);
        $userKey = $this->userKey($service);
        if ($userKey !== null && RateLimiter::hit($userKey, self::KEEP_SECONDS) > $this->limitPerUser($service)) {
            return false;
        }

        $used = RateLimiter::hit($this->key($service), self::KEEP_SECONDS);
        // Only the first request over the limit reports, so the admins see it once a day under Analyse
        if ($used === $limit + 1) {
            report(new RuntimeException("Tageslimit für Google erreicht ({$service}: {$limit} Anfragen). Bis Mitternacht geht es ohne Google weiter."));
        }

        return $used <= $limit;
    }

    /** Was a request of this Kamerad (or of the whole Wehr) refused today? */
    public function exceeded(string $service): bool
    {
        $userKey = $this->userKey($service);

        return RateLimiter::attempts($this->key($service)) > $this->limit($service)
            || ($userKey !== null && RateLimiter::attempts($userKey) > $this->limitPerUser($service));
    }

    private function limit(string $service): int
    {
        return max(0, (int) config("services.google.daily.{$service}"));
    }

    private function limitPerUser(string $service): int
    {
        return (int) ceil($this->limit($service) / 2);
    }

    private function key(string $service): string
    {
        return "google|{$service}|".now('Europe/Berlin')->toDateString();
    }

    private function userKey(string $service): ?string
    {
        $id = auth('web')->id();

        return $id === null ? null : $this->key($service)."|{$id}";
    }
}
