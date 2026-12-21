<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Anwärter" by hand (Admin → Kameraden): counts as Anwärter for "nur Anwärter" targets regardless of the
 * Dienstgrad, e.g. a Jugendfeuerwehr member who joins the Anwärter Dienste. The Dienstgrad still counts on its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_candidate')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_candidate')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'is_candidate')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_candidate');
            });
        }
    }
};
