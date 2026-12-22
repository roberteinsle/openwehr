<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Times are written as UTC strings without an offset; PostgreSQL reads them in the time zone of the session.
// A database running in Europe/Berlin (container with TZ, Synology) would store every timestamptz too early.

afterEach(function () {
    putenv('PGTZ');
    DB::purge('berlin');
});

it('talks UTC with a database server that runs in another time zone', function () {
    // PGTZ is what libpq asks for on connecting: the same as a server with timezone = Europe/Berlin
    putenv('PGTZ=Europe/Berlin');
    config(['database.connections.berlin' => config('database.connections.pgsql')]);
    $db = DB::connection('berlin');

    expect($db->scalar("SELECT current_setting('timezone')"))->toBe('UTC');

    $db->statement('CREATE TEMPORARY TABLE times (at timestamptz)');
    $summer = Carbon::parse('2026-07-01 14:00', 'Europe/Berlin')->utc();
    $db->table('times')->insert(['at' => $summer]);

    expect(Carbon::parse($db->table('times')->value('at'))->equalTo($summer))->toBeTrue();
});
