<?php

namespace App\Services;

use App\Models\User;
use App\Support\FireRanks;

/**
 * Qualifikationen as short codes next to a Kamerad (Personalverwaltung list): each module tells what is
 * valid today – e.g. AGT and CSA (Atemschutz), C1 (Führerscheine), Lehrgänge and Unterweisungen with a Kürzel.
 * The same codes serve as a target group ("Für wen? – nur mit Qualifikation", App\Support\Audience): always
 * computed for today, so an expired G26.3 drops out without anyone changing the target.
 *
 * The core adds ANWAERTER from the Dienstgrad (FireRanks::isCandidate) or the switch users.is_candidate (e.g. a
 * Jugendfeuerwehr member joining the Anwärter Dienste), so "only for Anwärter" is a target too; a promotion
 * takes a Kamerad out by itself unless the switch is on.
 */
class BadgeRegistry
{
    /** Code of the Kameraden whose Dienstgrad is Feuerwehrmann-Anwärter / Feuerwehrfrau-Anwärterin (or a free text naming Anwärter), or marked by hand */
    public const ANWAERTER = 'Anwärter';

    /** @var array<string, callable> */
    private array $providers = [];

    /** @param  callable(list<int> $userIds): array<int, list<string>>  $badges  user id → codes */
    public function register(string $module, callable $badges): void
    {
        $this->providers[$module] = $badges;
    }

    /** @return array<int, list<string>> */
    public function for(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $registry = app(ModuleRegistry::class);
        $all = [];
        $candidates = User::whereIn('id', $userIds)->where(fn ($q) => $q->where('is_candidate', true)->orWhereNotNull('rank'))->get(['id', 'rank', 'is_candidate']);
        foreach ($candidates as $user) {
            if ($user->is_candidate || FireRanks::isCandidate($user->rank)) {
                $all[$user->id] = [self::ANWAERTER];
            }
        }
        foreach ($this->providers as $module => $badges) {
            if (! $registry->isActive($module)) {
                continue;
            }
            foreach ($badges($userIds) as $userId => $codes) {
                $all[$userId] = array_values(array_unique([...($all[$userId] ?? []), ...$codes]));
            }
        }

        return $all;
    }

    /** @return list<string> the codes of one Kamerad today */
    public function of(User $user): array
    {
        return $this->for([$user->id])[$user->id] ?? [];
    }

    /**
     * The Kameraden among $userIds holding at least one of $codes today
     *
     * @param  list<string>  $codes
     * @param  list<int>  $userIds
     * @return list<int>
     */
    public function holders(array $codes, array $userIds): array
    {
        if ($codes === [] || $userIds === []) {
            return [];
        }

        return array_map('intval', array_keys(array_filter($this->for($userIds), fn (array $own) => array_intersect($own, $codes) !== [])));
    }

    /**
     * The codes active Kameraden hold today, A–Z, plus $keep (already chosen ones nobody holds right now) – the
     * choices of "nur mit Qualifikation"
     *
     * @param  list<string>  $keep
     * @return list<string>
     */
    public function codes(array $keep = []): array
    {
        $codes = array_merge($keep, ...array_values($this->for(User::active()->pluck('id')->map(fn ($id) => (int) $id)->all())));
        $codes = array_values(array_unique(array_filter(array_map('strval', $codes), fn (string $c) => $c !== '')));
        sort($codes, SORT_NATURAL | SORT_FLAG_CASE);

        return $codes;
    }
}
