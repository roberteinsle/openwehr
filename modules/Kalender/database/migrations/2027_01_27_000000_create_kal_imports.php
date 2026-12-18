<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dienstplan import: an uploaded xlsx/csv is kept as a draft of rows until a Terminverwalter has checked
 * it; only "Übernehmen" creates Termine (and Übungsdienste), without telling anyone. result_ref remembers
 * what a row became, so the import can be taken back as a whole.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kal_imports', function (Blueprint $table) {
            $table->id();
            $table->string('filename', 200);
            $table->string('status', 20)->default('draft'); // draft, applied, undone
            $table->jsonb('mappings')->nullable();          // Dienst → Ziel/Terminart, Teilnehmer → Zielgruppe, Anzug → Kleidung
            $table->jsonb('sheets')->nullable();            // sheet names and what was found in them
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('applied_at')->nullable();
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('undone_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('kal_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('kal_imports')->cascadeOnDelete();
            $table->string('sheet', 100)->nullable();
            $table->unsignedInteger('line');
            $table->date('date')->nullable();
            $table->string('start', 5)->nullable();
            $table->string('end', 5)->nullable();
            $table->string('title', 150)->nullable();
            $table->string('location', 255)->nullable();
            $table->string('dress', 100)->nullable();
            $table->string('audience', 150)->nullable();
            $table->string('organizer', 100)->nullable();
            $table->string('target', 60)->nullable();      // own choice for this row ("type:dienst", "target:uebungsdienste"); null = by the Dienst's name
            $table->boolean('include')->default(true);
            $table->string('status', 20)->default('new');  // new, exists, duplicate, past, error, created, failed
            $table->string('note', 255)->nullable();
            $table->string('result_ref', 60)->nullable();  // "kalender:12" or "<target>:5"
            $table->timestampsTz();
            $table->index(['import_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kal_import_rows');
        Schema::dropIfExists('kal_imports');
    }
};
