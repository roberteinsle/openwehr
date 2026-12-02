<?php

use App\Http\Controllers\AlarmWebhookController;
use App\Services\CspReports;
use App\Services\SystemStatus;
use Illuminate\Support\Facades\Route;

// A backup job reports a finished backup (admin "Analyse"): GET or POST, optionally ?status=failed and ?note=…
// No session, no CSRF; the secret token in the URL is the key (shown to admins under Analyse)
Route::match(['GET', 'POST'], '/webhooks/backup/{token}', function (string $token, SystemStatus $status) {
    abort_unless(hash_equals($status->backupToken(), $token), 404);
    $ok = ! in_array(strtolower((string) request()->input('status', 'ok')), ['failed', 'error', 'fehler', '0', 'false'], true);
    $status->reportBackup('Webhook', $ok, request()->input('note'));

    return response()->json(['ok' => true]);
})->where('token', '[A-Za-z0-9]{20,80}')->middleware('throttle:20,1')->name('webhooks.backup');

// DIVERA 24/7 sends every alarm here ("Webhook – POST application/json", Admin → DIVERA-Webhook);
// the alarm appears on the Wachen-Monitor and goes on to the modules (AlarmRegistry)
Route::post('/webhooks/alarm/{key}', AlarmWebhookController::class)
    ->where('key', '[A-Za-z0-9]{20,80}')->middleware('throttle:alarm')->name('webhooks.alarm');

// Browsers report Content-Security-Policy violations here (report-uri and Reporting API); grouped
// under Admin → Analyse. No session, no CSRF, its own rate limit; always 204
Route::post('/csp-meldung', function (CspReports $reports) {
    $reports->record((string) request()->getContent());

    return response()->noContent();
})->middleware('throttle:csp')->name('csp.report');
