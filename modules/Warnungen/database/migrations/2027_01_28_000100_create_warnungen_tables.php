<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Warnungen: official warnings for the Wehr's area, fetched by the scheduler from NINA (BBK),
 * the DWD and the BfS ODL measuring network. One row per warning of a source; it ends when the
 * source no longer lists it (or the ODL value drops below the threshold).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wn_warnings', function (Blueprint $table) {
            $table->id();
            $table->string('source', 10);                         // nina, dwd, odl
            $table->string('external_id', 200);                   // the source's id
            $table->string('provider', 30)->nullable();           // NINA: MOWAS, KATWARN, DWD …
            $table->unsignedTinyInteger('level');                 // 1–4 (CAP Minor … Extreme)
            $table->string('title', 300);
            $table->text('description')->nullable();
            $table->text('instruction')->nullable();
            $table->string('area', 500)->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('ended_at')->nullable();          // no longer listed by the source
            $table->unsignedTinyInteger('notified_level')->nullable(); // the highest level the Kameraden were told about
            $table->timestamps();
            $table->unique(['source', 'external_id']);
            $table->index(['ended_at', 'expires_at']);
        });

        // Kameraden who switched the notifications off for themselves (push is on for everyone by default)
        Schema::create('wn_opt_outs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->timestampTz('created_at')->nullable();
        });

        DB::table('modules')->upsert(
            [['key' => 'warnungen', 'is_active' => false, 'auto_assign' => true, 'created_at' => now(), 'updated_at' => now()]],
            ['key'],
            ['updated_at'],
        );
    }

    public function down(): void
    {
        DB::table('modules')->where('key', 'warnungen')->delete();
        Schema::dropIfExists('wn_opt_outs');
        Schema::dropIfExists('wn_warnings');
    }
};
