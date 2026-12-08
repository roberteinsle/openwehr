<?php

namespace App\Support;

use App\Models\Setting;
use Throwable;

/**
 * Names a Wehr can change without a code variant (one code base, a setting): module names and a few core words.
 * The defaults are the German names in the code; a preset ("Österreich") only fills the admin form, what is
 * stored are the values that differ from the defaults (setting "terms", JSON). URLs, tables and code stay German.
 * In Blade a word is `@term('abteilung')`.
 */
final class Terms
{
    public const KEY = 'terms';

    /** Core words with their German default */
    public const WORDS = [
        'abteilung' => 'Abteilung',
        'abteilungen' => 'Abteilungen',
    ];

    /**
     * Presets: module names (by module key) and words. "de" is the code's own naming.
     *
     * @var array<string, array{label: string, modules: array<string, string>, words: array<string, string>}>
     */
    public const PRESETS = [
        'de' => ['label' => 'Deutschland (Standard)', 'modules' => [], 'words' => []],
        'at' => [
            'label' => 'Österreich',
            'modules' => [
                'kleiderkammer' => 'Bekleidung',
                'uebungsdienste' => 'Übungsplaner',
                'fahrzeuge' => 'Fuhrpark',
            ],
            'words' => [
                'abteilung' => 'Sachgebiet',
                'abteilungen' => 'Sachgebiete',
            ],
        ],
    ];

    public const MAX_LENGTH = 60;

    /** The name of a module as this Wehr calls it */
    public static function module(string $key, string $default): string
    {
        return self::stored()['modules'][$key] ?? $default;
    }

    /** A core word (see WORDS) as this Wehr calls it */
    public static function word(string $key): string
    {
        return self::stored()['words'][$key] ?? self::WORDS[$key] ?? $key;
    }

    /** The preset last chosen on the admin page (only for display) */
    public static function preset(): string
    {
        $preset = self::stored()['preset'];

        return isset(self::PRESETS[$preset]) ? $preset : 'de';
    }

    /**
     * Saves the names; empty values and values equal to the default are dropped, so the default (and later
     * changes to it in the code) applies again.
     *
     * @param  array<string, ?string>  $modules  module key => name
     * @param  array<string, string>  $defaults  module key => default name
     * @param  array<string, ?string>  $words
     */
    public static function save(string $preset, array $modules, array $defaults, array $words): void
    {
        $clean = fn (array $values, array $defaults) => collect($values)
            ->only(array_keys($defaults))
            ->map(fn ($value) => mb_substr(trim((string) $value), 0, self::MAX_LENGTH))
            ->filter(fn (string $value, string $key) => $value !== '' && $value !== $defaults[$key])
            ->all();

        Setting::set(self::KEY, json_encode([
            'preset' => isset(self::PRESETS[$preset]) ? $preset : 'de',
            'modules' => $clean($modules, $defaults),
            'words' => $clean($words, self::WORDS),
        ], JSON_UNESCAPED_UNICODE));
        app()->forgetInstance(self::class.'.stored');
    }

    /** @return array{preset: string, modules: array<string, string>, words: array<string, string>} */
    private static function stored(): array
    {
        // Once per request (the container is per request and per test); the module list asks often
        if (app()->bound(self::class.'.stored')) {
            return app(self::class.'.stored');
        }
        app()->instance(self::class.'.stored', $stored = self::load());

        return $stored;
    }

    /** @return array{preset: string, modules: array<string, string>, words: array<string, string>} */
    private static function load(): array
    {
        try {
            $stored = json_decode((string) Setting::get(self::KEY, ''), true);
        } catch (Throwable) {
            // Fresh install: no settings table yet
            $stored = null;
        }
        $stored = is_array($stored) ? $stored : [];

        return [
            'preset' => is_string($stored['preset'] ?? null) ? $stored['preset'] : 'de',
            'modules' => array_filter(is_array($stored['modules'] ?? null) ? $stored['modules'] : [], 'is_string'),
            'words' => array_filter(is_array($stored['words'] ?? null) ? $stored['words'] : [], 'is_string'),
        ];
    }
}
