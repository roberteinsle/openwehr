<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Content-Security-Policy violations reported by the browsers, grouped (admin "Analyse")
        Schema::create('csp_reports', function (Blueprint $table) {
            $table->id();
            $table->string('directive', 60);
            $table->string('blocked', 255);
            $table->string('page', 255);
            $table->string('disposition', 10)->default('report');
            $table->unsignedInteger('count')->default(1);
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at')->index();
            $table->unique(['directive', 'blocked', 'page']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('csp_reports');
    }
};
