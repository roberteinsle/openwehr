<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Collected announcements: a Dienst created without a notification stays "noch nicht angekündigt"
 * (announced_at null) until a planner announces the new Dienste in one message, now or at announce_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ud_services', function (Blueprint $table) {
            $table->timestampTz('announced_at')->nullable();
            $table->timestampTz('announce_at')->nullable();
            $table->boolean('announce_mail')->default(true);
            $table->index(['announced_at', 'announce_at']);
        });

        // Dienste planned before count as announced: nothing old goes out in the first collected message
        DB::table('ud_services')->update(['announced_at' => DB::raw('coalesce(created_at, now())')]);
    }

    public function down(): void
    {
        Schema::table('ud_services', function (Blueprint $table) {
            $table->dropIndex(['announced_at', 'announce_at']);
            $table->dropColumn(['announced_at', 'announce_at', 'announce_mail']);
        });
    }
};
