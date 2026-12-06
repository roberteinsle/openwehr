<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Wäsche-Aufforderung (kind wash_order): the Wehr asks a member, e.g. a child of the Jugendfeuerwehr, to wash
     * an issued item at home. requested_by = who asked; handled_by_name = who reported "gewaschen" (a parent has
     * no users row, so the name is kept as text).
     */
    public function up(): void
    {
        Schema::table('kk_equipment_messages', function (Blueprint $table) {
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('handled_by_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('kk_equipment_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requested_by');
            $table->dropColumn('handled_by_name');
        });
    }
};
