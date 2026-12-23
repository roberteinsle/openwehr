<?php

namespace App\Services;

use App\Models\Module;
use App\Models\User;
use App\Support\ModuleNav;
use App\Support\Terms;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ModuleRegistry
{
    /** @var array<string, array{name: string, description: string, route: string, provider: ?string, roles: string[], audience: ?Closure, audience_label: ?string, start_route: ?Closure}> */
    private array $definitions = [];

    /**
     * Register a module.
     *
     * @param  string[]  $roles  Possible roles within this module (empty = no role distinction)
     * @param  ?string  $provider  The module's service provider class
     * @param  string  $route  Named route or absolute path for the module's dashboard card
     */
    /**
     * @param  ?Closure(User): bool  $audience  for whom the module is meant (e.g. only the Vorstand); giving it to
     *                                          someone else needs a confirmation, and "automatisch freischalten" covers only them
     * @param  ?string  $audienceLabel  that group in the text, e.g. "Vorstand"
     */
    /**
     * @param  ?Closure(User): ?string  $startRoute  where the module opens for this user (start page tile, 3×3 menu), e.g. the
     *                                               overview for role holders and the own page in the Personalakte for everyone else; null = $route
     */
    public function register(string $key, string $name, string $description, array $roles = [], ?string $provider = null, string $route = '/', ?Closure $audience = null, ?string $audienceLabel = null, ?Closure $startRoute = null): void
    {
        $this->definitions[$key] = ['name' => $name, 'description' => $description, 'route' => $route, 'provider' => $provider, 'roles' => $roles, 'audience' => $audience, 'audience_label' => $audienceLabel, 'start_route' => $startRoute];
    }

    /** The URL the module opens with for this user */
    public function startUrl(string $key, User $user): string
    {
        $def = $this->definitions[$key];
        $route = ($def['start_route'] ?? null) ? (($def['start_route'])($user) ?? $def['route']) : $def['route'];

        return str_starts_with($route, '/') ? url($route) : route($route);
    }

    /** @var array<string, Closure> */
    private array $navigations = [];

    /**
     * The Modulleiste of a module: its tabs and the link to its Verwaltung, each
     * only for who may use it. The closure gets the user and returns
     * ['tabs' => list<?array>, 'manage' => ?string url]; build the tabs
     * with App\Support\ModuleNav, null entries are dropped.
     *
     * @param  Closure(User): array{tabs?: list<?array>, manage?: ?string}  $items
     */
    public function navigation(string $key, Closure $items): void
    {
        $this->navigations[$key] = $items;
    }

    /**
     * The Modulleiste for the current page: the module whose routes are named "<key>.*". Pages of the
     * Personalakte (/personalakte/…) belong to the Personalakte, not to the module that adds them.
     *
     * @return ?array{key: string, name: string, url: string, tabs: list<array>, manage: ?string}
     */
    public function navigationFor(?string $routeName, ?User $user): ?array
    {
        if (! $routeName || ! $user || ! ($key = strstr($routeName, '.', true)) || ! isset($this->navigations[$key]) || ! $this->isActive($key) || ! $user->canUseModule($key)) {
            return null;
        }
        $nav = ($this->navigations[$key])($user);
        $tabs = array_values(array_filter($nav['tabs'] ?? []));
        $def = $this->definitions[$key];

        return ['key' => $key, 'name' => Terms::module($key, $def['name']), 'url' => $tabs ? route($tabs[0]['route'], $tabs[0]['params']) : (str_starts_with($def['route'], '/') ? url($def['route']) : route($def['route'])),
            'tabs' => ModuleNav::markActive($tabs, $routeName), 'manage' => $nav['manage'] ?? null];
    }

    /** Whether the module is meant for this user: true for modules without a restricted audience and for admins */
    public function isMeantFor(string $key, User $user): bool
    {
        $audience = $this->definitions[$key]['audience'] ?? null;

        return $audience === null || $user->is_admin || $audience($user);
    }

    public function isRestricted(string $key): bool
    {
        return ($this->definitions[$key]['audience'] ?? null) !== null;
    }

    /** All registered module definitions, keyed by module key; 'name' as this Wehr calls the module (Terms). */
    public function all(): array
    {
        return array_map(fn (string $key) => $this->named($key), array_combine(array_keys($this->definitions), array_keys($this->definitions)));
    }

    /** Like all(), but A–Z by the name shown, umlauts next to their base letter (Ü with U): for lists to choose from. */
    public function alphabetical(): array
    {
        return collect($this->all())->sortBy(fn (array $def) => Str::lower(Str::ascii($def['name'])))->all();
    }

    /** Definition for one module, or null if not registered. */
    public function get(string $key): ?array
    {
        return isset($this->definitions[$key]) ? $this->named($key) : null;
    }

    /** The module names from the code, for the Begriffe page (key => name) */
    public function defaultNames(): array
    {
        return array_map(fn (array $def) => $def['name'], $this->definitions);
    }

    private function named(string $key): array
    {
        $def = $this->definitions[$key];
        $def['default_name'] = $def['name'];
        $def['name'] = Terms::module($key, $def['name']);

        return $def;
    }

    public function has(string $key): bool
    {
        return isset($this->definitions[$key]);
    }

    /**
     * Whether a registered module is currently active.
     * Returns false if the module is not registered.
     * Returns false gracefully if the modules table does not exist yet (fresh install).
     */
    public function isActive(string $key): bool
    {
        return $this->has($key) && in_array($key, $this->activeKeys());
    }

    /**
     * Keys of all currently active modules, cached for 60 seconds.
     * Returns an empty array if the modules table does not exist yet.
     */
    public function activeKeys(): array
    {
        return Cache::remember('modules_active_keys', 60, function () {
            try {
                return Module::where('is_active', true)->pluck('key')->all();
            } catch (\Exception) {
                return [];
            }
        });
    }

    public function clearCache(): void
    {
        Cache::forget('modules_active_keys');
    }
}
