<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * What a member does ("Jugendwart"), as opposed to the Abteilung they belong to ("Jugendfeuerwehr").
 * Without a parent it is a function, with a parent a sub-function (two levels).
 */
class MemberFunction extends Model
{
    protected $fillable = ['parent_id', 'name', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<MemberFunction, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'member_function_user');
    }

    public function scopeTopLevel($query)
    {
        return $query->whereNull('parent_id');
    }

    /** What a member can be given: sub-functions, and functions that have none */
    public function scopeAssignable($query)
    {
        return $query->whereDoesntHave('children');
    }

    /**
     * Functions grouped for pickers (partials.function-picker): every top-level function with its sub-functions,
     * both in the order the admin set.
     *
     * @return list<array{id: int, name: string, children: list<array{id: int, name: string}>}>
     */
    public static function tree(bool $withChildren = true): array
    {
        $query = self::topLevel()->orderBy('sort_order')->orderBy('name');
        if ($withChildren) {
            $query->with('children');
        }

        return $query->get()->map(fn (self $f) => [
            'id' => (int) $f->id,
            'name' => (string) $f->name,
            'children' => $withChildren
                ? $f->children->map(fn (self $c) => ['id' => (int) $c->id, 'name' => (string) $c->name])->values()->all()
                : [],
        ])->values()->all();
    }

    /** The function that makes a member part of the Vorstand, together with its sub-functions */
    public const VORSTAND = 'Vorstand';

    /** @return list<int> the "Vorstand" function and all its sub-functions */
    public static function vorstandIds(): array
    {
        return self::idsWithChildren(self::topLevel()->whereRaw('lower(name) = ?', [mb_strtolower(self::VORSTAND)])->pluck('id')->all());
    }

    /** Funktionen whose holders look after their own Abteilungen, e.g. the Betreuer of the Jugendfeuerwehr */
    public const BETREUER_PATTERNS = ['betreuer'];

    public const JUGENDWART_PATTERNS = ['jugendwart'];

    /** @return list<int> every function named like BETREUER_PATTERNS and all their sub-functions */
    public static function betreuerIds(): array
    {
        return self::idsNamedLike(self::BETREUER_PATTERNS);
    }

    /**
     * @param  list<string>  $patterns  lower-case parts of the name
     * @return list<int> every function whose name contains one of them, and all their sub-functions
     */
    public static function idsNamedLike(array $patterns): array
    {
        $ids = self::where(function ($q) use ($patterns) {
            foreach ($patterns as $pattern) {
                $q->orWhereRaw('lower(name) like ?', ['%'.$pattern.'%']);
            }
        })->pluck('id')->all();

        return $ids === [] ? [] : self::idsWithChildren($ids);
    }

    /** @return list<int> the given functions and their sub-functions, so a function stands for all below it */
    public static function idsWithChildren(array $ids): array
    {
        return array_values(array_unique([...array_map('intval', $ids), ...self::whereIn('parent_id', $ids)->pluck('id')->all()]));
    }

    /** "Funktion › Unterfunktion" */
    public function fullLabel(): string
    {
        return collect([$this->parent?->name, $this->name])->filter()->implode(' › ');
    }

    /**
     * Someone's functions sorted for display: sub-functions under the name of their function, in the order the
     * admin set. Functions without a parent come first, under an empty name. Needs `parent` loaded.
     *
     * @param  Collection<int, self>  $functions
     * @return array<string, list<string>>
     */
    public static function byParent(Collection $functions): array
    {
        return $functions
            ->sortBy([
                fn (self $a, self $b) => [$a->parent !== null, $a->parent?->sort_order, $a->parent?->name, $a->sort_order, $a->name]
                    <=> [$b->parent !== null, $b->parent?->sort_order, $b->parent?->name, $b->sort_order, $b->name],
            ])
            ->groupBy(fn (self $f) => (string) $f->parent?->name)
            ->map(fn (Collection $group) => $group->map(fn (self $f) => (string) $f->name)->values()->all())
            ->all();
    }
}
