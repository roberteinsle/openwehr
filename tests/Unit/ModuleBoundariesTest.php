<?php

/*
 * Modules work together through the core registries, not through each other's classes (CLAUDE.md,
 * "Core and modules"). This test lists every class a module (or the core) still uses from another
 * module. A new coupling makes it fail: use or add a registry instead. When a coupling is replaced,
 * its line here must go too, so the list only ever shrinks.
 *
 * Scanned: modules/, app/, resources/, routes/ (PHP and Blade). Not scanned: database/ (factories
 * and dev seeders) and tests/. Service providers at a module's root (`Modules\X\XServiceProvider`)
 * are not "internals" and are not matched.
 */

/** Allowed couplings that exist today: user (module or 'core') => classes of other modules, without "\src" */
const MODULE_COUPLINGS = [
    'core' => [
        'Anmeldungen\Models\ListSend',
        'Anmeldungen\Models\Registration',
        'Anmeldungen\Notifications\ParticipantListNotification',
        'Atemschutz\Models\Reading',
        'Atemschutz\Models\Warning',
        'Ausruestung\Models\EquipmentEvent',
        'Einsatzbericht\Models\DiveraRequest',
        'Expositionen\Models\Dismissal',
        'Expositionen\Models\Exposure',
        'Expositionen\Models\ExposureEvent',
        'Fahrtenbuch\Models\Revision',
        'Fahrzeugbuchung\Models\Booking',
        'Fahrzeugbuchung\Models\BookingCommentRevision',
        'Fahrzeugbuchung\Notifications\BookingEndReminderNotification',
        'Fahrzeuge\Models\StatusEvent',
        'Fuehrerscheine\Models\License',
        'Fuehrerscheine\Models\Photo',
        'Kalender\Models\FeedToken',
        'Kalender\Notifications\GuardianCopyNotification',
        'Kalender\Notifications\ParentEventNotification',
        'Kleiderkammer\Filament\Pages\ScanPage',
        'Kleiderkammer\Models\Movement',
        'Maengelmanagement\Models\DefectEvent',
        'Personalverwaltung\Services\PersonnelService',
        'Verbandbuch\Models\AccessLog',
        'Verbandbuch\Models\Amendment',
        'Verbandbuch\Models\Entry',
        'Verbandbuch\Models\Signature',
        'Wasserkarte\Models\StatusEvent',
    ],
    'Atemschutz' => [
        'Einsatzbericht\Models\CrewMember',
        'Einsatzbericht\Models\Report',
    ],
    'Einsatzbericht' => [
        'Fahrzeugbuchung\Models\Vehicle',
        'Wasserkarte\Services\WaterService',
    ],
    'Expositionen' => [
        'Einsatzbericht\Models\Report',
        'Einsatzbericht\Services\ReportService',
    ],
    'Fahrtenbuch' => [
        'Einsatzbericht\Models\Report',
        'Einsatzbericht\Models\ReportVehicle',
        'Fahrzeugbuchung\Models\Booking',
        'Fahrzeugbuchung\Models\Vehicle',
        'Fahrzeuge\Models\Profile',
    ],
    'Fahrzeuge' => [
        'Ausruestung\Filament\Pages\LoadPlanPage',
        'Ausruestung\Models\Equipment',
        'Ausruestung\Models\Location',
        'Einsatzbericht\Models\ReportVehicle',
        'Fahrzeugbuchung\Models\Booking',
        'Fahrzeugbuchung\Models\Vehicle',
        'Finanzen\Models\CostCenter',
        'Finanzen\Services\FinanceService',
        'Kalender\Models\Event',
        'Kalender\Services\EventService',
        'Maengelmanagement\Models\Defect',
        'Maengelmanagement\Services\DefectService',
    ],
    'Fuehrerscheine' => [
        'Fahrzeugbuchung\Models\Vehicle',
        'Kalender\Models\Event',
        'Kalender\Services\EventService',
    ],
    'Maengelmanagement' => [
        'Ausruestung\Enums\DamageStatus',
        'Ausruestung\Models\Damage',
        'Ausruestung\Models\Equipment',
        'Ausruestung\Services\EquipmentService',
        'Fahrzeugbuchung\Models\Vehicle',
    ],
    'Objektplaene' => [
        'Einsatzbericht\Models\Report',
    ],
    'Personalverwaltung' => [
        'Kalender\Models\Event',
        'Kalender\Models\EventType',
        'Kalender\Models\Response',
        'Kalender\Support\Audience',
    ],
    'Schichtplan' => [
        'Kalender\Models\Event',
        'Kalender\Services\EventService',
    ],
    'Schluessel' => [
        'Fahrzeugbuchung\Models\Vehicle',
        'Objektplaene\Models\PlanObject',
    ],
    'Uebungsdienste' => [
        'Kalender\Models\Event',
        'Kalender\Services\EventService',
    ],
    'Unterweisungen' => [
        'Fahrzeugbuchung\Models\Vehicle',
        'Kalender\Models\Event',
    ],
    'Wartung' => [
        'Ausruestung\Enums\EquipmentStatus',
        'Ausruestung\Filament\Resources\EquipmentResource',
        'Ausruestung\Models\Category',
        'Ausruestung\Models\Equipment',
        'Ausruestung\Services\EquipmentService',
    ],
    'Wasserkarte' => [
        'Einsatzbericht\Models\Report',
        'Einsatzbericht\Services\ReportService',
    ],
];

/** @return array<string, list<string>> user => classes of other modules it references */
function moduleCouplings(): array
{
    $base = dirname(__DIR__, 2);
    $found = [];

    foreach (['modules', 'app', 'resources', 'routes'] as $root) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/'.$root, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($base) + 1);
            $user = $root === 'modules' ? explode('/', $relative)[1] : 'core';

            preg_match_all('/Modules\\\\{1,2}([A-Za-z]+)\\\\{1,2}src((?:\\\\{1,2}[A-Za-z]+)+)/', (string) file_get_contents($file->getPathname()), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $module, $class]) {
                if ($module !== $user) {
                    $found[$user][] = $module.preg_replace('/\\\\+/', '\\', $class);
                }
            }
        }
    }

    return array_map(fn (array $classes) => array_values(array_unique($classes)), $found);
}

test('modules use no new internals of other modules', function () {
    $new = [];
    foreach (moduleCouplings() as $user => $classes) {
        foreach (array_diff($classes, MODULE_COUPLINGS[$user] ?? []) as $class) {
            $new[] = $user.' → '.$class;
        }
    }
    sort($new);

    expect($new)->toBe([], "New coupling between modules – use a core registry (app/Services) instead:\n".implode("\n", $new));
});

test('the list of allowed couplings holds no replaced ones', function () {
    $found = moduleCouplings();
    $stale = [];
    foreach (MODULE_COUPLINGS as $user => $classes) {
        foreach (array_diff($classes, $found[$user] ?? []) as $class) {
            $stale[] = $user.' → '.$class;
        }
    }

    expect($stale)->toBe([], "No longer used – remove from MODULE_COUPLINGS:\n".implode("\n", $stale));
});
