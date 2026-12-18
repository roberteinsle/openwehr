<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;

/**
 * The public demo instance (DEMO_MODE): login by button per role, nothing leaves the server
 * (mail into the array mailer, no web push, every outgoing HTTP request answered locally with 503),
 * small uploads and a nightly reset to the sample Wehr FF Musterstadt (demo:reset).
 */
class Demo
{
    /** Marks a database the demo seeder filled; demo:reset wipes no database without it */
    public const MARKER = 'demo.instance';

    /**
     * The accounts the login page offers, all from Database\Seeders\Demo\DemoSeeder.
     *
     * @var array<string, array{label: string, description: string, email: string, guard: string}>
     */
    public const ACCOUNTS = [
        'admin' => ['label' => 'Wehrführung (Admin)', 'description' => 'Hanna Hydrant: sieht alles, auch den Admin-Bereich', 'email' => 'hanna.hydrant@example.com', 'guard' => 'web'],
        'kamerad' => ['label' => 'Kamerad', 'description' => 'Bernd Blaulicht: Einsatzabteilung ohne besondere Aufgaben', 'email' => 'bernd.blaulicht@example.com', 'guard' => 'web'],
        'geraetewart' => ['label' => 'Gerätewart', 'description' => 'Klaus Kupplung: Fahrzeuge, Geräte, Kleiderkammer, Mängel, Schlüssel', 'email' => 'klaus.kupplung@example.com', 'guard' => 'web'],
        'jugendwart' => ['label' => 'Jugendwartin', 'description' => 'Jana Strahlrohr: Jugendfeuerwehr, Übungsdienste, Anmeldungen, Aufgaben', 'email' => 'jana.strahlrohr@example.com', 'guard' => 'web'],
        'eltern' => ['label' => 'Elternteil', 'description' => 'Petra Pumpe: Mutter von zwei Kindern in der Jugendfeuerwehr', 'email' => 'petra.pumpe@example.com', 'guard' => 'guardian'],
    ];

    public static function enabled(): bool
    {
        return (bool) config('demo.enabled');
    }

    /** Whether this database was filled by the demo seeder */
    public static function seeded(): bool
    {
        return Setting::get(self::MARKER) !== null;
    }

    /** Called on every boot while the demo runs: nothing may leave the server */
    public static function apply(): void
    {
        config([
            'mail.default' => 'array',
            'livewire.temporary_file_upload.rules' => ['required', 'file', 'max:'.max(1, (int) config('demo.upload_kb'))],
        ]);

        Http::fake(['*' => Http::response('Demo-Instanz: keine Verbindung nach außen', 503)]);
    }
}
