<?php

namespace App\Support;

use App\Models\Module;
use App\Services\ModuleRegistry;
use Illuminate\Support\Str;

/**
 * Module presets by size of the Wehr ("Vorlage nach Wehrgröße"): a set of modules an admin switches on in one
 * step under Admin → Module. Applying a preset only switches modules on (with "automatisch freischalten"),
 * never off, and never touches grants, blocks or roles; data is never deleted. Afterwards every module is
 * switched as usual.
 */
final class ModulePresets
{
    /** The everyday core every preset contains */
    private const SMALL = ['kalender', 'mitteilungen', 'fahrzeugbuchung', 'maengelmanagement'];

    private const MEDIUM_EXTRA = ['uebungsdienste', 'kleiderkammer', 'atemschutz', 'ausruestung'];

    /** Left out where systems of the state or federation already keep members, missions and training (e.g. Austria) */
    private const RECORDS = ['personalverwaltung', 'einsatzbericht', 'lehrgaenge'];

    /**
     * @return array<string, array{label: string, description: string, modules: list<string>|null}> null = all modules
     */
    public static function all(): array
    {
        return [
            'klein' => [
                'label' => 'Kleine Wehr',
                'description' => 'Das Nötigste für den Alltag: Termine, Mitteilungen, Fahrzeuge buchen, Mängel melden.',
                'modules' => self::SMALL,
            ],
            'mittel' => [
                'label' => 'Mittlere Wehr',
                'description' => 'Dazu Übungsdienste, Kleiderkammer, Atemschutz, Ausrüstung, Lehrgänge, Einsatzbericht und Personalverwaltung.',
                'modules' => [...self::SMALL, ...self::MEDIUM_EXTRA, ...self::RECORDS],
            ],
            'ergaenzend' => [
                'label' => 'Mittlere Wehr, ergänzend zu Landessystemen',
                'description' => 'Wie „Mittlere Wehr“, aber ohne Personalverwaltung, Einsatzbericht und Lehrgänge – für Wehren, deren Land oder Verband Mitglieder, Einsätze und Ausbildung schon in eigenen Pflichtsystemen führt (z. B. in Österreich).',
                'modules' => [...self::SMALL, ...self::MEDIUM_EXTRA],
            ],
            'gross' => [
                'label' => 'Große Wehr',
                'description' => 'Alle Module.',
                'modules' => null,
            ],
        ];
    }

    /** @return array<string, string> key => label, for a select */
    public static function options(): array
    {
        return collect(self::all())->map(fn (array $preset) => $preset['label'])->all();
    }

    /**
     * The registered modules of a preset, in the preset's order
     *
     * @return list<string>
     */
    public static function modules(string $preset): array
    {
        $registered = array_keys(app(ModuleRegistry::class)->all());
        if (! isset(self::all()[$preset])) {
            return [];
        }
        $keys = self::all()[$preset]['modules'];

        return array_values(array_intersect($keys ?? $registered, $registered));
    }

    /**
     * The modules of the preset that are still switched off (what applying would change)
     *
     * @return list<string>
     */
    public static function missing(string $preset): array
    {
        $active = Module::query()->where('is_active', true)->pluck('key')->all();

        return array_values(array_diff(self::modules($preset), $active));
    }

    /**
     * Switches the preset's missing modules on, with "Neue Kameraden automatisch freischalten". Modules already on
     * keep their settings, and nothing is switched off. Goes through the model, so the activity log records it.
     *
     * @return list<string> the keys switched on
     */
    public static function apply(string $preset): array
    {
        $keys = self::missing($preset);
        foreach ($keys as $key) {
            $module = Module::firstOrNew(['key' => $key]);
            $module->fill(['is_active' => true, 'auto_assign' => true])->save();
        }

        return $keys;
    }

    /**
     * @param  list<string>  $keys
     * @return list<string> the modules' names as this Wehr calls them, A–Z
     */
    public static function names(array $keys): array
    {
        $registry = app(ModuleRegistry::class);

        return collect($keys)->map(fn (string $key) => $registry->get($key)['name'] ?? $key)
            ->sortBy(fn (string $name) => Str::lower(Str::ascii($name)))->values()->all();
    }
}
