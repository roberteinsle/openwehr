<?php

namespace App\Console\Commands;

use App\Support\Demo;
use Database\Seeders\Demo\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Demo instance only: empties the database and fills it again with the sample Wehr FF Musterstadt.
 * Scheduled every night while DEMO_MODE is on (routes/console.php) and run on container start with
 * --if-empty (docker/entrypoint.d). It wipes nothing outside DEMO_MODE and no database the demo seeder
 * didn't fill (Demo::MARKER) – a real Wehr that switched DEMO_MODE on by mistake keeps its data.
 */
class DemoReset extends Command
{
    protected $signature = 'demo:reset {--if-empty : only seed a database that has no Kameraden yet}';

    protected $description = 'Demo-Instanz: Datenbank leeren und mit der FF Musterstadt neu füllen';

    public function handle(): int
    {
        if (! Demo::enabled()) {
            $this->error('DEMO_MODE ist nicht eingeschaltet – nichts zurückgesetzt.');

            return self::FAILURE;
        }

        $empty = $this->isEmpty();
        if ($this->option('if-empty') && ! $empty) {
            $this->info('Demo-Daten sind schon da.');

            return self::SUCCESS;
        }

        if (! $empty && ! $this->isDemoDatabase()) {
            $this->error('Diese Datenbank wurde nicht vom Demo-Seeder gefüllt – nichts zurückgesetzt.');

            return self::FAILURE;
        }

        $this->refresh();
        Cache::flush();
        $this->info('Demo-Daten neu angelegt.');

        return self::SUCCESS;
    }

    /** Drops every table, migrates and seeds (protected, so tests can leave the database of the test run alone) */
    protected function refresh(): void
    {
        $this->call('migrate:fresh', ['--force' => true]);
        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
    }

    private function isEmpty(): bool
    {
        return ! Schema::hasTable('users') || ! DB::table('users')->exists();
    }

    private function isDemoDatabase(): bool
    {
        return Schema::hasTable('settings') && DB::table('settings')->where('key', Demo::MARKER)->exists();
    }
}
