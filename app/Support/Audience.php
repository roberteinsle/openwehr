<?php

namespace App\Support;

use App\Models\Guardian;
use App\Models\MemberFunction;
use App\Models\User;
use App\Services\BadgeRegistry;
use App\Services\MagicLinkService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Who something is for, the same in every module: members of Abteilungen, Kameraden with a Funktion (a
 * Funktion includes its sub-functions; Funktionen are the "groups" across Abteilungen, e.g. a Wettkampfgruppe),
 * Kameraden picked by name and the parents of an Abteilung ("Eltern der Abteilung"). Parents stay apart from
 * the Kameraden: they are Erziehungsberechtigte (guardians, Eltern-Login), never users, and are resolved by
 * parents(). Nothing set = every Kamerad with access to the module.
 *
 * Qualifikationen (codes of the BadgeRegistry, e.g. AGT, CSA, a Lehrgang's Kürzel) narrow the target: of the
 * Abteilungen and Funktionen (or of everyone) only those holding at least one of them today; Kameraden picked
 * by name are always in. They are checked each time (visibility, mails), never stored per person.
 */
class Audience
{
    /** Longest code a target may name, and most codes per target */
    public const QUALIFICATION_MAX = 20;

    public const QUALIFICATIONS_LIMIT = 20;

    /**
     * The active Kameraden with access to $module (null: without that check, the module decides). $guests: the guests of the Abteilungen too (User::guestGroups);
     * $parentsSet: the target also names parents, so without Abteilungen, Funktionen, names and Qualifikationen it reaches no Kamerad;
     * $qualifications: only those holding one of these codes today (not the ones picked by name).
     *
     * @param  Collection<int, string>|list<string>|null  $qualifications
     * @return EloquentCollection<int, User>
     */
    public static function users(?string $module, Collection $groupIds, Collection $functionIds, Collection $userIds, bool $guests = false, bool $parentsSet = false, Collection|array|null $qualifications = null): EloquentCollection
    {
        $codes = self::qualifications($qualifications);
        $nothing = $groupIds->isEmpty() && $functionIds->isEmpty() && $userIds->isEmpty();
        if ($nothing && $parentsSet && $codes === []) {
            return new EloquentCollection;
        }
        $guests = $guests && $groupIds->isNotEmpty();
        $functions = MemberFunction::idsWithChildren($functionIds->all());
        $named = $userIds->map(fn ($id) => (int) $id)->all();
        $byTarget = $groupIds->isNotEmpty() || $functionIds->isNotEmpty();

        $users = User::active()->orderBy('name')
            ->when(! $nothing, fn ($q) => $q->where(fn ($w) => $w
                ->when($byTarget || $codes === [], fn ($t) => $t
                    ->whereHas('groups', fn ($g) => $g->whereIn('groups.id', $groupIds))
                    ->when($guests, fn ($w2) => $w2->orWhereHas('guestGroups', fn ($g) => $g->whereIn('groups.id', $groupIds)))
                    ->orWhereHas('functions', fn ($f) => $f->whereIn('member_functions.id', $functions)))
                // Only names and Qualifikationen: the names plus everyone holding one of the codes
                ->when(! $byTarget && $codes !== [], fn ($t) => $t->whereRaw('true'))
                ->orWhereIn('id', $named)))
            ->get();

        if ($codes !== []) {
            $holders = app(BadgeRegistry::class)->holders($codes, $users->pluck('id')->map(fn ($id) => (int) $id)->all());
            $users = $users->filter(fn (User $u) => in_array($u->id, $named, true) || in_array($u->id, $holders, true));
        }

        return $users->filter(fn (User $u) => $module === null || $u->canUseModule($module))->values();
    }

    /**
     * Whether the Kamerad belongs to the target (Abteilung, Funktion with sub-functions, picked by name; with
     * Qualifikationen only holding one of them, unless picked by name); nothing set = everyone
     *
     * @param  Collection<int, string>|list<string>|null  $qualifications
     */
    public static function includes(User $user, Collection $groupIds, Collection $functionIds, Collection $userIds, Collection|array|null $qualifications = null): bool
    {
        if ($userIds->map(fn ($id) => (int) $id)->contains($user->id)) {
            return true;
        }
        $codes = self::qualifications($qualifications);
        $inTarget = ($groupIds->isEmpty() && $functionIds->isEmpty() && ($userIds->isEmpty() || $codes !== []))
            || ($groupIds->isNotEmpty() && $user->groups()->whereIn('groups.id', $groupIds)->exists())
            || ($functionIds->isNotEmpty() && $user->functions()->whereIn('member_functions.id', MemberFunction::idsWithChildren($functionIds->all()))->exists());

        return $inTarget && ($codes === [] || array_intersect(app(BadgeRegistry::class)->of($user), $codes) !== []);
    }

    /**
     * Cleans a list of Qualifikationen as typed or stored: trimmed, unique, at most QUALIFICATION_MAX characters
     * and QUALIFICATIONS_LIMIT codes; [] = none
     *
     * @param  Collection<int, mixed>|array<int, mixed>|null  $codes
     * @return list<string>
     */
    public static function qualifications(Collection|array|null $codes): array
    {
        $codes = collect($codes ?? [])->filter(fn ($c) => is_string($c) || is_int($c))
            ->map(fn ($c) => mb_substr(trim((string) $c), 0, self::QUALIFICATION_MAX))->filter(fn (string $c) => $c !== '')
            ->unique()->take(self::QUALIFICATIONS_LIMIT)->values()->all();

        return array_values($codes);
    }

    /** "nur mit AGT oder CSA", for the labels of a target */
    public static function qualificationLabel(Collection|array|null $codes): ?string
    {
        $codes = self::qualifications($codes);

        if ($codes === []) {
            return null;
        }

        return $codes === [BadgeRegistry::ANWAERTER] ? 'nur Anwärter' : 'nur mit '.implode(' oder ', $codes);
    }

    /**
     * Restricts a query of records with the relations groups, functions and invitees to those meant for the Kamerad.
     * $guestTypes: records of these types (column type) also reach the guests of their Abteilungen;
     * $parents: the records have parentGroups, and one only for parents is not "for everyone";
     * $qualifications: the records have a JSON column qualifications (null = none), checked against the Kamerad's codes today.
     *
     * @param  list<string>  $guestTypes
     */
    public static function scope(Builder $query, User $user, array $guestTypes = [], bool $parents = false, bool $qualifications = false): Builder
    {
        $guestOf = $guestTypes !== [] ? $user->guestGroups()->pluck('groups.id') : collect();
        $functions = $user->functions()->pluck('member_functions.id');
        // A Funktion of the target group also covers its sub-functions, so look one level up
        $withParents = $functions->merge(MemberFunction::whereIn('id', $functions)->whereNotNull('parent_id')->pluck('parent_id'))->unique();
        $column = $query->getModel()->qualifyColumn('qualifications');
        $codes = $qualifications ? app(BadgeRegistry::class)->of($user) : [];

        $byTarget = fn ($q) => $q
            ->where(fn ($all) => $all->doesntHave('groups')->doesntHave('functions')
                // Only names: for them; names and Qualifikationen: for the holders too
                ->where(fn ($n) => $n->doesntHave('invitees')->when($qualifications, fn ($w) => $w->orWhereNotNull($column)))
                ->when($parents, fn ($p) => $p->where(fn ($w) => $w->doesntHave('parentGroups')->when($qualifications, fn ($o) => $o->orWhereNotNull($column)))))
            ->orWhereHas('groups', fn ($g) => $g->whereIn('groups.id', $user->groups()->pluck('groups.id')))
            ->orWhereHas('functions', fn ($f) => $f->whereIn('member_functions.id', $withParents))
            ->when($guestOf->isNotEmpty(), fn ($w) => $w->orWhere(fn ($g) => $g->whereIn('type', $guestTypes)
                ->whereHas('groups', fn ($gg) => $gg->whereIn('groups.id', $guestOf))));

        return $query->where(fn ($q) => $q
            ->orWhereHas('invitees', fn ($i) => $i->where('users.id', $user->id))
            ->orWhere(fn ($t) => $t->where($byTarget)
                ->when($qualifications, fn ($w) => $w->where(fn ($held) => $held->whereNull($column)
                    ->when($codes !== [], fn ($any) => $any->orWhere(fn ($o) => collect($codes)->each(fn (string $code) => $o->orWhereJsonContains($column, $code))))))));
    }

    /**
     * "Eltern der Abteilung": one guardian row per address (siblings share it) of the active children in these
     * Abteilungen, with access to $module when given. The row is the parent's handle for mails and links.
     *
     * @return Collection<int, Guardian>
     */
    public static function parents(Collection $groupIds, ?string $module = null): Collection
    {
        if ($groupIds->isEmpty()) {
            return collect();
        }

        return Guardian::query()->with('user')
            ->whereHas('user', fn ($u) => $u->where('is_active', true)->whereHas('groups', fn ($g) => $g->whereIn('groups.id', $groupIds)))
            ->orderBy('id')->get()
            ->filter(fn (Guardian $g) => filled($g->email) && ($module === null || $g->user->canUseModule($module)))
            ->unique(fn (Guardian $g) => MagicLinkService::normalize((string) $g->email))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /** Whether the guardian (any row of the address) is a parent in these Abteilungen */
    public static function isParentIn(Guardian $guardian, Collection $groupIds, ?string $module = null): bool
    {
        $email = self::parentKey($guardian);

        return self::parents($groupIds, $module)->contains(fn (Guardian $g) => self::parentKey($g) === $email);
    }

    /** A parent's stable key without the address in clear text: HMAC of the lowercase address with the app key */
    public static function parentHash(string $email): string
    {
        return hash_hmac('sha256', MagicLinkService::normalize($email), (string) config('app.key'));
    }

    private static function parentKey(Guardian $guardian): string
    {
        return MagicLinkService::normalize((string) $guardian->email);
    }
}
