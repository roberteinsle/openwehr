<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every message of the sources is kept (the admin sees them all); hidden_reason says why one is not
 * shown to the Kameraden (below the chosen level, DWD advance information, came twice). Null = shown.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wn_warnings', function (Blueprint $table) {
            $table->string('hidden_reason', 20)->nullable()->after('level');
        });
    }

    public function down(): void
    {
        Schema::table('wn_warnings', function (Blueprint $table) {
            $table->dropColumn('hidden_reason');
        });
    }
};
