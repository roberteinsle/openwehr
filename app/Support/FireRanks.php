<?php

namespace App\Support;

use App\Enums\MemberGender;
use App\Models\Setting;
use Throwable;

/**
 * Dienstgrade der Freiwilligen Feuerwehr in aufsteigender Reihenfolge, je Geschlecht, as one preset per
 * Bundesland. The Wehr chooses its Bundesland under Admin → Einstellungen (setting "org_state"); without
 * one the "standard" list applies (Schleswig-Holstein plus the ranks Nordrhein-Westfalen adds), so older
 * installs keep their list. Ranks are stored as text on the member, so switching the preset never changes
 * a stored value; a rank that is not on the new list stays until someone picks another.
 *
 * Each preset names its source. "checked" is false where only a secondary source or a brochure could be
 * read; the admin select marks those with "(bitte prüfen)". "candidates" is the number of Anwärter steps
 * at the start of the list (0 where the Land has none).
 */
class FireRanks
{
    public const KEY = 'org_state';

    public const DEFAULT = 'standard';

    /**
     * @var array<string, array{label: string, source: string, checked: bool, candidates: int, male: list<string>, female: list<string>}>
     */
    public const PRESETS = [
        'standard' => [
            'label' => 'Standard (Schleswig-Holstein mit NRW-Ergänzungen)',
            'source' => 'Bisherige Liste von openwehr: Schleswig-Holstein plus Unterbrandmeister, Brandinspektor und Brandoberinspektor aus NRW',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Feuerwehrmann-Anwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann **', 'Hauptfeuerwehrmann ***', 'Unterbrandmeister', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister **', 'Hauptlöschmeister ***', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister **', 'Hauptbrandmeister ***', 'Erster Hauptbrandmeister', 'Erster Hauptbrandmeister *', 'Brandinspektor', 'Brandoberinspektor', 'Kreisbrandmeister (bzw. Stadtbrandmeister)', 'Landesbrandmeister'],
            'female' => ['Feuerwehrfrau-Anwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau **', 'Hauptfeuerwehrfrau ***', 'Unterbrandmeisterin', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin **', 'Hauptlöschmeisterin ***', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin **', 'Hauptbrandmeisterin ***', 'Erste Hauptbrandmeisterin', 'Erste Hauptbrandmeisterin *', 'Brandinspektorin', 'Brandoberinspektorin', 'Kreisbrandmeisterin (bzw. Stadtbrandmeisterin)', 'Landesbrandmeisterin'],
        ],
        'bw' => [
            'label' => 'Baden-Württemberg',
            'source' => 'VwV Feuerwehrbekleidung und Dienstgrade vom 27.09.2022, Anlage 2, nach der Bekleidungsbroschüre der Landesfeuerwehrschule (Reihenfolge bitte prüfen)',
            'checked' => false,
            'candidates' => 1,
            'male' => ['Feuerwehrmann im Praktikum', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Leitender Hauptbrandmeister'],
            'female' => ['Feuerwehrfrau im Praktikum', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Leitende Hauptbrandmeisterin'],
        ],
        'by' => [
            'label' => 'Bayern',
            'source' => 'Bekanntmachung „Dienstgrad- und Funktionsabzeichen der Feuerwehren“ vom 03.03.2021, Nr. 5.8',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Feuerwehranwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister'],
            'female' => ['Feuerwehranwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin'],
        ],
        'be' => [
            'label' => 'Berlin',
            'source' => 'Berliner Feuerwehr, „Amts- und Dienstbezeichnungen Freiwillige Feuerwehr“ (2020), nur über Sekundärquelle gelesen',
            'checked' => false,
            'candidates' => 1,
            'male' => ['Feuerwehrmann-Anwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Erster Hauptbrandmeister', 'Brandinspektor', 'Brandoberinspektor'],
            'female' => ['Feuerwehrfrau-Anwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Erste Hauptbrandmeisterin', 'Brandinspektorin', 'Brandoberinspektorin'],
        ],
        'bb' => [
            'label' => 'Brandenburg',
            'source' => 'Verordnung über die Dienstgrade der Freiwilligen Feuerwehren, GVBl. II Nr. 79 vom 12.09.2024, Anlage zu § 3 Abs. 2',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Feuerwehrmannanwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Erster Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Erster Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Erster Hauptbrandmeister', 'Brandinspektor', 'Oberbrandinspektor', 'Hauptbrandinspektor'],
            'female' => ['Feuerwehrfrauanwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Erste Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Erste Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Erste Hauptbrandmeisterin', 'Brandinspektorin', 'Oberbrandinspektorin', 'Hauptbrandinspektorin'],
        ],
        'hb' => [
            'label' => 'Bremen',
            'source' => 'Keine amtliche Quelle gefunden, nur eine Übersicht der Abzeichen (bitte prüfen)',
            'checked' => false,
            'candidates' => 0,
            'male' => ['Feuerwehrmann', 'Oberfeuerwehrmann', 'Brandmeister', 'Erster Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Erster Hauptbrandmeister', 'Brandinspektor', 'Oberbrandinspektor'],
            'female' => ['Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Brandmeisterin', 'Erste Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Erste Hauptbrandmeisterin', 'Brandinspektorin', 'Oberbrandinspektorin'],
        ],
        'hh' => [
            'label' => 'Hamburg',
            'source' => 'Freiwillige Feuerwehr Hamburg, „Dienstgrade und Kennzeichnungen“ (die Verordnung vom 14.05.2019 überlässt die Dienstgrade der Behörde), nur über Sekundärquelle gelesen',
            'checked' => false,
            'candidates' => 1,
            'male' => ['Feuerwehrmann-Anwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Brandinspektor'],
            'female' => ['Feuerwehrfrau-Anwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Brandinspektorin'],
        ],
        'he' => [
            'label' => 'Hessen',
            'source' => 'Hessische Feuerwehr-Dienstgradverordnung (HFDV), Anlage 3 Buchst. a',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Feuerwehrmann-Anwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister'],
            'female' => ['Feuerwehrfrau-Anwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin'],
        ],
        'mv' => [
            'label' => 'Mecklenburg-Vorpommern',
            'source' => 'FwLDAVO M-V vom 10.05.2019, Anlage 1 (Wehrführungen wie Gemeinde-, Amts- und Kreisbrandmeister sind Funktionen und fehlen hier)',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Feuerwehrmannanwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister'],
            'female' => ['Feuerwehrfrauanwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin'],
        ],
        'ni' => [
            'label' => 'Niedersachsen',
            'source' => 'Feuerwehrverordnung (FwVO), Anlage 2 zu § 8 Abs. 1',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Feuerwehrmann-Anwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Erster Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Erster Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Erster Hauptbrandmeister', 'Abschnittsbrandmeister', 'Kreisbrandmeister', 'Regierungsbrandmeister'],
            'female' => ['Feuerwehrfrau-Anwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Erste Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Erste Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Erste Hauptbrandmeisterin', 'Abschnittsbrandmeisterin', 'Kreisbrandmeisterin', 'Regierungsbrandmeisterin'],
        ],
        'nw' => [
            'label' => 'Nordrhein-Westfalen',
            'source' => 'Verordnung über die Laufbahn der ehrenamtlichen Angehörigen der Feuerwehr (VOFF), § 12 mit Anlage 1',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Feuerwehrmann-Anwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Unterbrandmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Brandinspektor', 'Brandoberinspektor', 'Gemeinde- oder Stadtbrandinspektor'],
            'female' => ['Feuerwehrfrau-Anwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Unterbrandmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Brandinspektorin', 'Brandoberinspektorin', 'Gemeinde- oder Stadtbrandinspektorin'],
        ],
        'rp' => [
            'label' => 'Rheinland-Pfalz',
            'source' => 'Feuerwehrverordnung vom 21.03.1991 (Stand 09.09.2025), Anlage 3',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Feuerwehrmannanwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister'],
            'female' => ['Feuerwehrfrauanwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin'],
        ],
        'sl' => [
            'label' => 'Saarland',
            'source' => 'Verwaltungsvorschrift über die Feuerwehrbekleidung im Saarland (2015), nur über Sekundärquelle gelesen',
            'checked' => false,
            'candidates' => 1,
            'male' => ['Feuerwehranwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister'],
            'female' => ['Feuerwehranwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin'],
        ],
        'sn' => [
            'label' => 'Sachsen',
            'source' => 'Sächsische Feuerwehrverordnung, Anlage 1 Nr. 1 zu § 5 Abs. 1',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Feuerwehrmann-Anwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Brandinspektor', 'Oberbrandinspektor', 'Hauptbrandinspektor'],
            'female' => ['Feuerwehrfrau-Anwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Brandinspektorin', 'Oberbrandinspektorin', 'Hauptbrandinspektorin'],
        ],
        'st' => [
            'label' => 'Sachsen-Anhalt',
            'source' => 'Laufbahnverordnung für Mitglieder Freiwilliger Feuerwehren (LVO-FF) vom 23.09.2005, Anlage; Anwärter nach § 3 Abs. 7',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Feuerwehrmann-Anwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Erster Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Brandinspektor', 'Oberbrandinspektor', 'Hauptbrandinspektor'],
            'female' => ['Feuerwehrfrau-Anwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Erste Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Brandinspektorin', 'Oberbrandinspektorin', 'Hauptbrandinspektorin'],
        ],
        'sh' => [
            'label' => 'Schleswig-Holstein',
            'source' => 'Organisationserlass Feuerwehren vom 07.07.2009 (die bisherige Liste ohne die NRW-Ergänzungen)',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Feuerwehrmann-Anwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann **', 'Hauptfeuerwehrmann ***', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister **', 'Hauptlöschmeister ***', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister **', 'Hauptbrandmeister ***', 'Erster Hauptbrandmeister', 'Erster Hauptbrandmeister *', 'Kreisbrandmeister (bzw. Stadtbrandmeister)', 'Landesbrandmeister'],
            'female' => ['Feuerwehrfrau-Anwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau **', 'Hauptfeuerwehrfrau ***', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin **', 'Hauptlöschmeisterin ***', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin **', 'Hauptbrandmeisterin ***', 'Erste Hauptbrandmeisterin', 'Erste Hauptbrandmeisterin *', 'Kreisbrandmeisterin (bzw. Stadtbrandmeisterin)', 'Landesbrandmeisterin'],
        ],
        'th' => [
            'label' => 'Thüringen',
            'source' => 'Thüringer Feuerwehr-Organisationsverordnung (ThürFwOrgVO), Anlage 5 zu § 4 Abs. 5',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Feuerwehrmann-Anwärter', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister'],
            'female' => ['Feuerwehrfrau-Anwärterin', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin'],
        ],
    ];

    /** The key of the Wehr's preset */
    public static function preset(): string
    {
        // Once per request (the container is per request and per test)
        if (app()->bound(self::class.'.preset')) {
            return app(self::class.'.preset');
        }

        try {
            $stored = (string) Setting::get(self::KEY, '');
        } catch (Throwable) {
            // Fresh install: no settings table yet
            $stored = '';
        }
        $preset = isset(self::PRESETS[$stored]) ? $stored : self::DEFAULT;
        app()->instance(self::class.'.preset', $preset);

        return $preset;
    }

    /** Saves the Bundesland; null or an unknown key means the standard list */
    public static function choose(?string $preset): void
    {
        if ($preset === null || $preset === self::DEFAULT || ! isset(self::PRESETS[$preset])) {
            Setting::forget(self::KEY);
        } else {
            Setting::set(self::KEY, $preset);
        }
        app()->forgetInstance(self::class.'.preset');
    }

    /** @return array<string, string> key => label for a select, unchecked ones marked */
    public static function presets(): array
    {
        return collect(self::PRESETS)
            ->map(fn (array $p) => $p['label'].($p['checked'] ? '' : ' (bitte prüfen)'))
            ->all();
    }

    /** @return array{label: string, source: string, checked: bool, candidates: int, male: list<string>, female: list<string>} */
    private static function current(): array
    {
        return self::PRESETS[self::preset()];
    }

    /** The fixed list for male or female; null for diverse or unknown, where the rank is free text */
    public static function for(MemberGender|string|null $gender): ?array
    {
        $gender = $gender instanceof MemberGender ? $gender : MemberGender::tryFrom((string) $gender);

        return match ($gender) {
            MemberGender::Male => self::current()['male'],
            MemberGender::Female => self::current()['female'],
            default => null,
        };
    }

    /** @return array<string, string> value => label, as Select options */
    public static function options(MemberGender|string|null $gender): array
    {
        $list = self::for($gender) ?? [];

        return array_combine($list, $list);
    }

    /** Position of a rank in the Wehr's lists (0 = lowest … maxStep()), whichever gender; null if not on them */
    public static function stepOf(?string $rank): ?int
    {
        foreach ([self::current()['male'], self::current()['female']] as $list) {
            $index = array_search($rank, $list, true);
            if ($index !== false) {
                return $index;
            }
        }

        return null;
    }

    /** Whether the Dienstgrad is the first step (Anwärter/Anwärterin), also as free text for diverse or other lists */
    public static function isCandidate(?string $rank): bool
    {
        $rank = trim((string) $rank);

        return $rank !== '' && (self::stepOf($rank) === 0 || mb_stripos($rank, 'anwärter') !== false);
    }

    public static function maxStep(): int
    {
        return count(self::current()['male']) - 1;
    }

    /** "Oberfeuerwehrmann / Oberfeuerwehrfrau" for a step, or the form for the gender */
    public static function label(int $step, MemberGender|string|null $gender = null): ?string
    {
        $list = self::for($gender);
        $male = self::current()['male'];
        $female = self::current()['female'];

        return $list ? ($list[$step] ?? null) : (isset($male[$step]) ? $male[$step].' / '.$female[$step] : null);
    }

    /** The same rank in the other list ("Oberfeuerwehrmann" → "Oberfeuerwehrfrau"); unchanged if it is not on a list */
    public static function translate(?string $rank, MemberGender|string|null $from, MemberGender|string|null $to): ?string
    {
        $fromList = self::for($from);
        $toList = self::for($to);

        if ($rank === null || $fromList === null || $toList === null) {
            return $rank;
        }

        $index = array_search($rank, $fromList, true);

        return $index === false ? $rank : $toList[$index];
    }

    /**
     * Whether a rank is an Anwärter rank: the first steps of any Land's list ("Feuerwehranwärter",
     * "Feuerwehrfrau im Praktikum" …), or any free text with "Anwärter" in it. Independent of the chosen
     * preset, so ranks kept from an earlier list count too.
     */
    public static function isCandidate(?string $rank): bool
    {
        $rank = trim((string) $rank);
        if ($rank === '') {
            return false;
        }

        foreach (self::PRESETS as $preset) {
            $first = [...array_slice($preset['male'], 0, $preset['candidates']), ...array_slice($preset['female'], 0, $preset['candidates'])];
            if (in_array($rank, $first, true)) {
                return true;
            }
        }

        return str_contains(mb_strtolower($rank), 'anwärter');
    }
}
