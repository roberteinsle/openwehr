<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hinweise für Teilnehmer: Markdown text and files (base64, like announcement_files) a planner gives the
 * participants of a Dienst, e.g. the rules of a Wettkampf or what to bring. Unlike the topic they are meant
 * for the participants and go into the Kalender Termin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ud_services', function (Blueprint $table) {
            $table->text('hints')->nullable();
        });

        Schema::create('ud_service_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('ud_services')->cascadeOnDelete();
            $table->string('filename', 200);
            $table->unsignedInteger('size');
            $table->longText('data');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ud_service_files');
        Schema::table('ud_services', function (Blueprint $table) {
            $table->dropColumn('hints');
        });
    }
};
