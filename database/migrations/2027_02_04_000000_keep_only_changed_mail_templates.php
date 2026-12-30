<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mail texts used to be copied into the database on first use, so later improvements of the default never
 * arrived. Now only changed texts are stored: untouched copies go, texts an admin changed stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('mail_templates')->whereColumn('updated_at', 'created_at')->delete();

        // Changed once and set back to the default ("Standard wiederherstellen")
        DB::table('mail_templates')->where([
            'key' => 'booking_end_reminder',
            'subject' => 'Erinnerung: Deine Buchung von {fahrzeug} endet um {ende_uhrzeit} Uhr',
            'greeting' => 'Hallo {name},',
            'body' => "deine Reservierung für **{fahrzeug}** („{zweck}“) endet in {restzeit}, um **{ende_uhrzeit} Uhr**. Danach ist das Fahrzeug wieder für andere Kameraden buchbar.\n\n"
                ."Bitte stelle sicher, dass das Fahrzeug rechtzeitig wieder zurück ist.\n\n"
                .'Ist das Fahrzeug schon zurück? Dann melde es bitte über den Button zurück – so ist es schon früher für andere frei.',
            'action_label' => 'Fahrzeug ist schon zurück',
        ])->whereNull('salutation')->delete();
    }

    public function down(): void
    {
        // Earlier versions create the default rows again on first use
    }
};
