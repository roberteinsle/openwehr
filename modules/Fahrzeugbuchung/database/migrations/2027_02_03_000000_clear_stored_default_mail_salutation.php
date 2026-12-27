<?php

use App\Services\OrganizationSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The reminder mail stored the Mail-Signatur of the day it was first used and kept it after the Wehr was renamed.
 * Empty now means "the Mail-Signatur of the settings"; a Grußformel an admin wrote stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('mail_templates')
            ->where(fn ($q) => $q->whereColumn('updated_at', 'created_at')->orWhere('salutation', app(OrganizationSettings::class)->salutation()))
            ->update(['salutation' => null]);
    }

    public function down(): void
    {
        // An empty Grußformel worked before as well
    }
};
