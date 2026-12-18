<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Für wen? – nur mit Qualifikation": codes of the BadgeRegistry (AGT, CSA, a Lehrgang's Kürzel …) that narrow
 * the target group (App\Support\Audience). Null = no Qualifikation needed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->jsonb('qualifications')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn('qualifications');
        });
    }
};
