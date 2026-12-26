<?php

/*
 * Public demo instance (handbuch/Installation.md, "Demo-Instanz"). Never switch this on for a real Wehr:
 * the demo resets the database every night and logs visitors in without a mail.
 */
return [
    'enabled' => (bool) env('DEMO_MODE', false),

    // Berlin wall clock time of the nightly reset (demo:reset)
    'reset_at' => env('DEMO_RESET_AT', '03:30'),

    // Impressum and Datenschutz of whoever runs the demo, linked in the demo banner (empty = no link)
    'legal_url' => env('DEMO_LEGAL_URL'),

    // Largest upload in KB while the demo runs, so it is no place to park files
    'upload_kb' => (int) env('DEMO_UPLOAD_KB', 1024),
];
