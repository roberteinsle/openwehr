<?php

namespace App\Support;

use App\Enums\MemberGender;
use App\Models\Setting;
use Throwable;

/**
 * Dienstgrade der Freiwilligen Feuerwehr in aufsteigender Reihenfolge, je Geschlecht, as one preset per
 * Bundesland (Germany and Austria). The Wehr chooses its Bundesland under Admin → Einstellungen (setting
 * "org_state"); without one Schleswig-Holstein applies (the list openwehr always had). Ranks are stored as
 * text on the member, so switching the preset never changes a stored value; a rank that is not on the new
 * list stays until someone picks another.
 *
 * Each preset names its source. "checked" is false where only a secondary source or a brochure could be
 * read; the admin select marks those with "(bitte prüfen)". "candidates" is the number of Anwärter steps
 * at the start of the list (0 where the Land has none; in Austria the Probefeuerwehrmann).
 *
 * Austrian Länder have more than one ladder: "side" holds further ladders (Verwaltungsdienst, Fachdienst …),
 * each ascending, "special" single ranks without an order (Feuerwehrarzt, Feuerwehrkurat …). They follow the
 * main ladder in the lists, but "one step up" (next()) never leads from one ladder into another. Austrian
 * sources mostly give the male form only; the female forms follow the official Upper Austrian table.
 */
class FireRanks
{
    public const KEY = 'org_state';

    public const DEFAULT = 'sh';

    /**
     * @var array<string, array{label: string, source: string, checked: bool, candidates: int, male: list<string>, female: list<string>, side?: list<array{male: list<string>, female: list<string>}>, special?: array{male: list<string>, female: list<string>}}>
     */
    public const PRESETS = [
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
            'source' => 'Organisationserlass Feuerwehren vom 07.07.2009',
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
        'at-bgld' => [
            'label' => 'Österreich: Burgenland',
            'source' => 'Landesfeuerwehrkommando Burgenland, Dienstanweisung 1.3.3 „Dienstgrade und Beschreibung“ (2006); neuere Richtlinie nicht gelesen, Verwalter werden laut Sekundärquelle nicht mehr ernannt',
            'checked' => false,
            'candidates' => 1,
            'male' => ['Probefeuerwehrmann', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Brandinspektor', 'Oberbrandinspektor', 'Hauptbrandinspektor', 'Stadtbrandinspektor', 'Abschnittsbrandinspektor', 'Brandrat', 'Oberbrandrat', 'Landesbranddirektor-Stellvertreter', 'Landesbranddirektor'],
            'female' => ['Probefeuerwehrfrau', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Brandinspektorin', 'Oberbrandinspektorin', 'Hauptbrandinspektorin', 'Stadtbrandinspektorin', 'Abschnittsbrandinspektorin', 'Brandrätin', 'Oberbrandrätin', 'Landesbranddirektor-Stellvertreterin', 'Landesbranddirektorin'],
            'side' => [
                ['male' => ['Verwalter', 'Oberverwalter', 'Hauptverwalter'], 'female' => ['Verwalterin', 'Oberverwalterin', 'Hauptverwalterin']],
            ],
            'special' => ['male' => ['Feuerwehrarzt', 'Bezirksfeuerwehrarzt', 'Landesfeuerwehrarzt', 'Feuerwehrkurat', 'Bezirksfeuerwehrkurat', 'Landesfeuerwehrkurat'], 'female' => ['Feuerwehrärztin', 'Bezirksfeuerwehrärztin', 'Landesfeuerwehrärztin', 'Feuerwehrkuratin', 'Bezirksfeuerwehrkuratin', 'Landesfeuerwehrkuratin']],
        ],
        'at-ktn' => [
            'label' => 'Österreich: Kärnten',
            'source' => 'Kärntner Landesfeuerwehrverband, Verordnungen und Richtlinien 2005, Abschnitt 16; älter als das Feuerwehrgesetz 2021',
            'checked' => false,
            'candidates' => 1,
            'male' => ['Probefeuerwehrmann', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Brandinspektor', 'Oberbrandinspektor', 'Hauptbrandinspektor', 'Abschnittsbrandinspektor', 'Brandrat', 'Oberbrandrat', 'Landesbranddirektor-Stellvertreter', 'Landesbranddirektor'],
            'female' => ['Probefeuerwehrfrau', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Brandinspektorin', 'Oberbrandinspektorin', 'Hauptbrandinspektorin', 'Abschnittsbrandinspektorin', 'Brandrätin', 'Oberbrandrätin', 'Landesbranddirektor-Stellvertreterin', 'Landesbranddirektorin'],
            'side' => [
                ['male' => ['Verwalter', 'Oberverwalter', 'Hauptverwalter'], 'female' => ['Verwalterin', 'Oberverwalterin', 'Hauptverwalterin']],
            ],
            'special' => ['male' => ['Feuerwehrarzt', 'Bezirksfeuerwehrarzt', 'Landesfeuerwehrarzt', 'Feuerwehrkurat', 'Bezirksfeuerwehrkurat', 'Landesfeuerwehrkurat'], 'female' => ['Feuerwehrärztin', 'Bezirksfeuerwehrärztin', 'Landesfeuerwehrärztin', 'Feuerwehrkuratin', 'Bezirksfeuerwehrkuratin', 'Landesfeuerwehrkuratin']],
        ],
        'at-noe' => [
            'label' => 'Österreich: Niederösterreich',
            'source' => 'NÖ Landesfeuerwehrverband, Dienstanweisung 3.6.2, Dienstgradtafel (Jänner 2020)',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Probefeuerwehrmann', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Brandinspektor', 'Oberbrandinspektor', 'Hauptbrandinspektor', 'Abschnittsbrandinspektor', 'Brandrat', 'Oberbrandrat', 'Landesfeuerwehrrat', 'Landesbranddirektor-Stellvertreter', 'Landesbranddirektor'],
            'female' => ['Probefeuerwehrfrau', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Brandinspektorin', 'Oberbrandinspektorin', 'Hauptbrandinspektorin', 'Abschnittsbrandinspektorin', 'Brandrätin', 'Oberbrandrätin', 'Landesfeuerwehrrätin', 'Landesbranddirektor-Stellvertreterin', 'Landesbranddirektorin'],
            'side' => [
                ['male' => ['Verwaltungsmeister', 'Oberverwaltungsmeister', 'Hauptverwaltungsmeister', 'Verwalter', 'Oberverwalter', 'Hauptverwalter', 'Verwaltungsinspektor', 'Verwaltungsrat'], 'female' => ['Verwaltungsmeisterin', 'Oberverwaltungsmeisterin', 'Hauptverwaltungsmeisterin', 'Verwalterin', 'Oberverwalterin', 'Hauptverwalterin', 'Verwaltungsinspektorin', 'Verwaltungsrätin']],
            ],
            'special' => ['male' => ['Sachbearbeiter', 'Abschnittssachbearbeiter', 'Bezirkssachbearbeiter', 'Feuerwehrarzt', 'Bezirksfeuerwehrarzt', 'Landesfeuerwehrarzt', 'Feuerwehrjurist', 'Bezirksfeuerwehrjurist', 'Landesfeuerwehrjurist', 'Feuerwehrkurat', 'Bezirksfeuerwehrkurat', 'Landesfeuerwehrkurat', 'Feuerwehrtechniker'], 'female' => ['Sachbearbeiterin', 'Abschnittssachbearbeiterin', 'Bezirkssachbearbeiterin', 'Feuerwehrärztin', 'Bezirksfeuerwehrärztin', 'Landesfeuerwehrärztin', 'Feuerwehrjuristin', 'Bezirksfeuerwehrjuristin', 'Landesfeuerwehrjuristin', 'Feuerwehrkuratin', 'Bezirksfeuerwehrkuratin', 'Landesfeuerwehrkuratin', 'Feuerwehrtechnikerin']],
        ],
        'at-ooe' => [
            'label' => 'Österreich: Oberösterreich',
            'source' => 'Oö. Landes-Feuerwehrverband, Bekleidungsordnung (3. Ausgabe, April 2024), Anhang 1, und Dienstgradtafel 2023',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Probefeuerwehrmann', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Brandinspektor', 'Oberbrandinspektor', 'Hauptbrandinspektor', 'Abschnittsbrandinspektor', 'Brandrat', 'Oberbrandrat', 'Landesfeuerwehrrat', 'Landesbranddirektor-Stellvertreter', 'Landesbranddirektor'],
            'female' => ['Probefeuerwehrfrau', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Brandinspektorin', 'Oberbrandinspektorin', 'Hauptbrandinspektorin', 'Abschnittsbrandinspektorin', 'Brandrätin', 'Oberbrandrätin', 'Landesfeuerwehrrätin', 'Landesbranddirektor-Stellvertreterin', 'Landesbranddirektorin'],
            'side' => [
                ['male' => ['Amtswalter', 'Oberamtswalter', 'Hauptamtswalter'], 'female' => ['Amtswalterin', 'Oberamtswalterin', 'Hauptamtswalterin']],
                ['male' => ['Oberbrandmeister des Fachdienstes', 'Hauptbrandmeister des Fachdienstes', 'Brandinspektor des Fachdienstes', 'Oberbrandinspektor des Fachdienstes', 'Hauptbrandinspektor des Fachdienstes', 'Abschnittsbrandinspektor des Fachdienstes', 'Brandrat des Fachdienstes'], 'female' => ['Oberbrandmeisterin des Fachdienstes', 'Hauptbrandmeisterin des Fachdienstes', 'Brandinspektorin des Fachdienstes', 'Oberbrandinspektorin des Fachdienstes', 'Hauptbrandinspektorin des Fachdienstes', 'Abschnittsbrandinspektorin des Fachdienstes', 'Brandrätin des Fachdienstes']],
            ],
            'special' => ['male' => ['Feuerwehrarzt', 'Bezirks-Feuerwehrarzt', 'Landes-Feuerwehrarzt', 'Feuerwehrseelsorger', 'Bezirks-Feuerwehrkurat', 'Landes-Feuerwehrkurat'], 'female' => ['Feuerwehrärztin', 'Bezirks-Feuerwehrärztin', 'Landes-Feuerwehrärztin', 'Feuerwehrseelsorgerin', 'Bezirks-Feuerwehrkuratin', 'Landes-Feuerwehrkuratin']],
        ],
        'at-sbg' => [
            'label' => 'Österreich: Salzburg',
            'source' => 'Salzburger Feuerwehrverordnung, §§ 6 und 7, und Dienstgradtafel des Landesfeuerwehrverbands',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Probefeuerwehrmann', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Brandinspektor', 'Oberbrandinspektor', 'Hauptbrandinspektor', 'Abteilungsbrandinspektor', 'Brandrat', 'Oberbrandrat', 'Landesbranddirektor-Stellvertreter', 'Landesbranddirektor'],
            'female' => ['Probefeuerwehrfrau', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Brandinspektorin', 'Oberbrandinspektorin', 'Hauptbrandinspektorin', 'Abteilungsbrandinspektorin', 'Brandrätin', 'Oberbrandrätin', 'Landesbranddirektor-Stellvertreterin', 'Landesbranddirektorin'],
            'side' => [
                ['male' => ['Verwalter', 'Oberverwalter', 'Hauptverwalter', 'Verwaltungsinspektor', 'Oberverwaltungsinspektor', 'Hauptverwaltungsinspektor'], 'female' => ['Verwalterin', 'Oberverwalterin', 'Hauptverwalterin', 'Verwaltungsinspektorin', 'Oberverwaltungsinspektorin', 'Hauptverwaltungsinspektorin']],
            ],
            'special' => ['male' => ['Feuerwehrarzt', 'Landesfeuerwehrarzt', 'Feuerwehrkurat', 'Landesfeuerwehrkurat', 'Feuerwehrtechniker B', 'Feuerwehrtechniker A'], 'female' => ['Feuerwehrärztin', 'Landesfeuerwehrärztin', 'Feuerwehrkuratin', 'Landesfeuerwehrkuratin', 'Feuerwehrtechnikerin B', 'Feuerwehrtechnikerin A']],
        ],
        'at-stmk' => [
            'label' => 'Österreich: Steiermark',
            'source' => 'Landesfeuerwehrverband Steiermark, Uniformierungsrichtlinie, § 5, nur in einer undatierten Kopie gelesen',
            'checked' => false,
            'candidates' => 1,
            'male' => ['Probefeuerwehrmann', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Brandinspektor', 'Oberbrandinspektor', 'Hauptbrandinspektor', 'Abschnittsbrandinspektor', 'Brandrat', 'Oberbrandrat', 'Landesfeuerwehrrat', 'Landesbranddirektor-Stellvertreter', 'Landesbranddirektor'],
            'female' => ['Probefeuerwehrfrau', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Brandinspektorin', 'Oberbrandinspektorin', 'Hauptbrandinspektorin', 'Abschnittsbrandinspektorin', 'Brandrätin', 'Oberbrandrätin', 'Landesfeuerwehrrätin', 'Landesbranddirektor-Stellvertreterin', 'Landesbranddirektorin'],
            'side' => [
                ['male' => ['Löschmeister der Verwaltung', 'Oberlöschmeister der Verwaltung', 'Hauptlöschmeister der Verwaltung', 'Brandmeister der Verwaltung', 'Oberbrandmeister der Verwaltung', 'Hauptbrandmeister der Verwaltung', 'Brandinspektor der Verwaltung', 'Oberbrandinspektor der Verwaltung', 'Hauptbrandinspektor der Verwaltung', 'Abschnittsbrandinspektor der Verwaltung', 'Brandrat der Verwaltung'], 'female' => ['Löschmeisterin der Verwaltung', 'Oberlöschmeisterin der Verwaltung', 'Hauptlöschmeisterin der Verwaltung', 'Brandmeisterin der Verwaltung', 'Oberbrandmeisterin der Verwaltung', 'Hauptbrandmeisterin der Verwaltung', 'Brandinspektorin der Verwaltung', 'Oberbrandinspektorin der Verwaltung', 'Hauptbrandinspektorin der Verwaltung', 'Abschnittsbrandinspektorin der Verwaltung', 'Brandrätin der Verwaltung']],
                ['male' => ['Löschmeister des Fachdienstes', 'Oberlöschmeister des Fachdienstes', 'Hauptlöschmeister des Fachdienstes', 'Brandmeister des Fachdienstes', 'Oberbrandmeister des Fachdienstes', 'Hauptbrandmeister des Fachdienstes', 'Brandinspektor des Fachdienstes', 'Oberbrandinspektor des Fachdienstes', 'Hauptbrandinspektor des Fachdienstes', 'Abschnittsbrandinspektor des Fachdienstes', 'Brandrat des Fachdienstes', 'Oberbrandrat des Fachdienstes'], 'female' => ['Löschmeisterin des Fachdienstes', 'Oberlöschmeisterin des Fachdienstes', 'Hauptlöschmeisterin des Fachdienstes', 'Brandmeisterin des Fachdienstes', 'Oberbrandmeisterin des Fachdienstes', 'Hauptbrandmeisterin des Fachdienstes', 'Brandinspektorin des Fachdienstes', 'Oberbrandinspektorin des Fachdienstes', 'Hauptbrandinspektorin des Fachdienstes', 'Abschnittsbrandinspektorin des Fachdienstes', 'Brandrätin des Fachdienstes', 'Oberbrandrätin des Fachdienstes']],
                ['male' => ['Löschmeister des Sanitätsdienstes', 'Oberlöschmeister des Sanitätsdienstes', 'Hauptlöschmeister des Sanitätsdienstes', 'Brandmeister des Sanitätsdienstes', 'Oberbrandmeister des Sanitätsdienstes', 'Hauptbrandmeister des Sanitätsdienstes', 'Brandinspektor des Sanitätsdienstes', 'Oberbrandinspektor des Sanitätsdienstes', 'Hauptbrandinspektor des Sanitätsdienstes', 'Abschnittsbrandinspektor des Sanitätsdienstes', 'Brandrat des Sanitätsdienstes'], 'female' => ['Löschmeisterin des Sanitätsdienstes', 'Oberlöschmeisterin des Sanitätsdienstes', 'Hauptlöschmeisterin des Sanitätsdienstes', 'Brandmeisterin des Sanitätsdienstes', 'Oberbrandmeisterin des Sanitätsdienstes', 'Hauptbrandmeisterin des Sanitätsdienstes', 'Brandinspektorin des Sanitätsdienstes', 'Oberbrandinspektorin des Sanitätsdienstes', 'Hauptbrandinspektorin des Sanitätsdienstes', 'Abschnittsbrandinspektorin des Sanitätsdienstes', 'Brandrätin des Sanitätsdienstes']],
            ],
            'special' => ['male' => ['Feuerwehrarzt', 'Bereichsfeuerwehrarzt', 'Landesfeuerwehrarzt', 'Feuerwehrveterinär', 'Bereichsfeuerwehrveterinär', 'Landesfeuerwehrveterinär', 'Feuerwehrkurat', 'Bereichsfeuerwehrkurat', 'Landesfeuerwehrkurat'], 'female' => ['Feuerwehrärztin', 'Bereichsfeuerwehrärztin', 'Landesfeuerwehrärztin', 'Feuerwehrveterinärin', 'Bereichsfeuerwehrveterinärin', 'Landesfeuerwehrveterinärin', 'Feuerwehrkuratin', 'Bereichsfeuerwehrkuratin', 'Landesfeuerwehrkuratin']],
        ],
        'at-tirol' => [
            'label' => 'Österreich: Tirol',
            'source' => 'Landes-Feuerwehrverband Tirol, Richtlinie „Dienstgrade und Funktionsabzeichen“, V02_24 (Dezember 2024)',
            'checked' => true,
            'candidates' => 1,
            'male' => ['Probefeuerwehrmann', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Hauptlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Brandinspektor', 'Oberbrandinspektor', 'Hauptbrandinspektor', 'Abschnittsbrandinspektor', 'Brandrat', 'Oberbrandrat', 'Landesbranddirektor-Stellvertreter', 'Landesbranddirektor'],
            'female' => ['Probefeuerwehrfrau', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Hauptlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Brandinspektorin', 'Oberbrandinspektorin', 'Hauptbrandinspektorin', 'Abschnittsbrandinspektorin', 'Brandrätin', 'Oberbrandrätin', 'Landesbranddirektor-Stellvertreterin', 'Landesbranddirektorin'],
            'side' => [
                ['male' => ['Oberverwalter', 'Hauptverwalter', 'Bezirksverwalter'], 'female' => ['Oberverwalterin', 'Hauptverwalterin', 'Bezirksverwalterin']],
            ],
            'special' => ['male' => ['Feuerwehrarzt', 'Landesfeuerwehrarzt', 'Feuerwehrkurat', 'Landesfeuerwehrkurat', 'Feuerwehrtechniker'], 'female' => ['Feuerwehrärztin', 'Landesfeuerwehrärztin', 'Feuerwehrkuratin', 'Landesfeuerwehrkuratin', 'Feuerwehrtechnikerin']],
        ],
        'at-vbg' => [
            'label' => 'Österreich: Vorarlberg',
            'source' => 'Keine amtliche Quelle gefunden, nur Übersichten einzelner Feuerwehren; Funktionen auf Landesebene fehlen',
            'checked' => false,
            'candidates' => 1,
            'male' => ['Probefeuerwehrmann', 'Feuerwehrmann', 'Oberfeuerwehrmann', 'Hauptfeuerwehrmann', 'Löschmeister', 'Oberlöschmeister', 'Brandmeister', 'Oberbrandmeister', 'Hauptbrandmeister', 'Abschnittsbrandinspektor', 'Brandrat', 'Oberbrandrat'],
            'female' => ['Probefeuerwehrfrau', 'Feuerwehrfrau', 'Oberfeuerwehrfrau', 'Hauptfeuerwehrfrau', 'Löschmeisterin', 'Oberlöschmeisterin', 'Brandmeisterin', 'Oberbrandmeisterin', 'Hauptbrandmeisterin', 'Abschnittsbrandinspektorin', 'Brandrätin', 'Oberbrandrätin'],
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

    /** The country the Wehr's Bundesland is in, as ISO code: the address search looks only there */
    public static function country(): string
    {
        return str_starts_with(self::preset(), 'at-') ? 'at' : 'de';
    }

    /** Saves the Bundesland; null or an unknown key means the default (Schleswig-Holstein) */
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

    /** @return array{label: string, source: string, checked: bool, candidates: int, male: list<string>, female: list<string>, side?: list<array{male: list<string>, female: list<string>}>, special?: array{male: list<string>, female: list<string>}} */
    private static function current(): array
    {
        return self::PRESETS[self::preset()];
    }

    /**
     * All ranks of the Wehr's preset: the main ladder, then the side ladders and the special ranks
     *
     * @return list<string>
     */
    private static function ranks(string $gender): array
    {
        return self::ranksOf(self::current(), $gender === 'female' ? 'female' : 'male');
    }

    /**
     * @param  array<string, mixed>  $preset
     * @param  'male'|'female'  $gender
     * @return list<string>
     */
    public static function ranksOf(array $preset, string $gender): array
    {
        return array_merge($preset[$gender], ...array_column($preset['side'] ?? [], $gender), ...[$preset['special'][$gender] ?? []]);
    }

    /** The fixed list for male or female; null for diverse or unknown, where the rank is free text */
    public static function for(MemberGender|string|null $gender): ?array
    {
        $gender = $gender instanceof MemberGender ? $gender : MemberGender::tryFrom((string) $gender);

        return match ($gender) {
            MemberGender::Male => self::ranks('male'),
            MemberGender::Female => self::ranks('female'),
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
        foreach ([self::ranks('male'), self::ranks('female')] as $list) {
            $index = array_search($rank, $list, true);
            if ($index !== false) {
                return $index;
            }
        }

        return null;
    }

    public static function maxStep(): int
    {
        return count(self::ranks('male')) - 1;
    }

    /** The step above within the same ladder; null at its top and for special ranks */
    public static function next(int $step): ?int
    {
        return self::ladderOf($step) !== null && self::ladderOf($step) === self::ladderOf($step + 1) ? $step + 1 : null;
    }

    /** Whether a rank may follow another by Beförderung: higher on the same ladder, or on another one */
    public static function mayFollow(int $target, int $current): bool
    {
        $ladder = self::ladderOf($current);

        return $target !== $current && ($ladder === null || $ladder !== self::ladderOf($target) || $target > $current);
    }

    /**
     * Sort key for lists from the highest rank down: main ladder, side ladders, special ranks, unknown ranks
     *
     * @return array{int, int}
     */
    public static function sortKey(?string $rank): array
    {
        $step = self::stepOf($rank);

        return $step === null ? [PHP_INT_MAX, 0] : [self::ladderOf($step) ?? PHP_INT_MAX - 1, -$step];
    }

    /** 0 = main ladder, 1 … = side ladders, null = special rank or not on the list */
    private static function ladderOf(int $step): ?int
    {
        foreach ([self::current()['male'], ...array_column(self::current()['side'] ?? [], 'male')] as $i => $ladder) {
            if ($step < count($ladder)) {
                return $i;
            }
            $step -= count($ladder);
        }

        return null;
    }

    /** "Oberfeuerwehrmann / Oberfeuerwehrfrau" for a step, or the form for the gender */
    public static function label(int $step, MemberGender|string|null $gender = null): ?string
    {
        $list = self::for($gender);
        $male = self::ranks('male');
        $female = self::ranks('female');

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

        return mb_stripos($rank, 'anwärter') !== false;
    }
}
