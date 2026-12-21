<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kal_import_rows', function (Blueprint $table) {
            $table->date('end_date')->nullable()->after('date');   // last day of a range like "05.05.2027-09.05.2027"
            $table->text('details')->nullable()->after('title');   // further lines of the Dienst cell, become the description
        });
    }

    public function down(): void
    {
        Schema::table('kal_import_rows', function (Blueprint $table) {
            $table->dropColumn(['end_date', 'details']);
        });
    }
};
