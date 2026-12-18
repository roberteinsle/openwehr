<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aufgaben: a task with a due date for one or more Kameraden, optionally for an Anlass (a Kalender
 * Termin or an Anmeldung, referenced through the core OccasionRegistry, never by a foreign key into
 * another module). Each assigned Kamerad reports "Erledigt" for their part; the task is done once all
 * have (or an Aufgabenverteiler closes it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('au_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->date('due_on');
            $table->string('occasion', 60)->nullable();          // "kalender:12", "anmeldungen:3"
            $table->string('occasion_title', 200)->nullable();   // as it was when picked
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('done_at')->nullable();           // all parts done, or closed by an Aufgabenverteiler
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('done_note', 500)->nullable();
            $table->timestampTz('reminded_before_at')->nullable();
            $table->timestampTz('reminded_overdue_at')->nullable();
            $table->timestamps();
            $table->index(['done_at', 'due_on']);
            $table->index('occasion');
        });

        Schema::create('au_task_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('au_tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('done_at')->nullable();           // this Kamerad's part is done
            $table->string('done_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['task_id', 'user_id']);
            $table->index('user_id');
        });

        DB::table('modules')->upsert(
            [['key' => 'aufgaben', 'is_active' => false, 'auto_assign' => true, 'created_at' => now(), 'updated_at' => now()]],
            ['key'],
            ['updated_at'],
        );
    }

    public function down(): void
    {
        DB::table('modules')->where('key', 'aufgaben')->delete();
        Schema::dropIfExists('au_task_user');
        Schema::dropIfExists('au_tasks');
    }
};
