<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Start page tile of a Veranstaltung (#42): participants and Betreuer see it from card_days before the
 * start until the end. Optional start and end times (Berlin wall clock) for "Abfahrt 17:00".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('an_forms', function (Blueprint $table) {
            $table->time('start_time')->nullable()->after('starts_on');
            $table->time('end_time')->nullable()->after('ends_on');
            $table->unsignedSmallInteger('card_days')->default(2)->after('purge_days');
        });
    }

    public function down(): void
    {
        Schema::table('an_forms', function (Blueprint $table) {
            $table->dropColumn(['start_time', 'end_time', 'card_days']);
        });
    }
};
