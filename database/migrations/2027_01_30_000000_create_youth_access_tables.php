<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The two QR codes on a child's Zugangsblatt: "child" (own login) and "parent" (Eltern-Login).
        // The token is kept encrypted besides its hash, so the same sheet can be printed again.
        Schema::create('access_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->text('token');
            $table->string('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['user_id', 'kind']);
        });

        // An address typed in after scanning; it only counts once its owner opened the link sent there
        Schema::create('access_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_code_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150)->nullable();
            $table->string('email', 255);
            // Null when no link was sent, because the address is taken
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('created_at');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_requests');
        Schema::dropIfExists('access_codes');
    }
};
