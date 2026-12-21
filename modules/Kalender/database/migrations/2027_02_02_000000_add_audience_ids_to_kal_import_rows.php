<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kal_import_rows', function (Blueprint $table) {
            // Zielgruppe chosen for this row ("g:<id>", "f:<id>" or ["all"]); null = by its Teilnehmer value
            $table->jsonb('audience_ids')->nullable()->after('audience');
        });
    }

    public function down(): void
    {
        Schema::table('kal_import_rows', function (Blueprint $table) {
            $table->dropColumn('audience_ids');
        });
    }
};
