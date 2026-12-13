<?php

// Passkeys (WebAuthn) as an additional login next to the magic link: App\Services\PasskeyService.
// The package's own routes are switched off (AppServiceProvider); everything goes through Livewire.
$url = (string) env('APP_URL', 'http://localhost');
$host = (string) (parse_url($url, PHP_URL_HOST) ?: 'localhost');
$port = parse_url($url, PHP_URL_PORT);
$origin = (parse_url($url, PHP_URL_SCHEME) ?: 'https').'://'.$host.($port ? ':'.$port : '');

return [

    // Passkeys belong to the host of APP_URL. Other addresses (APP_ALIAS_URLS) redirect there before
    // anyone signs in, so they work there too; after a change of domain they have to be created again.
    'relying_party_id' => $host,

    // Only the origin of APP_URL (scheme, host, port – the browser reports no path)
    'allowed_origins' => [$origin],

    // Derives the anonymous user handle; APP_KEY never changes in production (standards)
    'user_handle_secret' => env('PASSKEYS_USER_HANDLE_SECRET', env('APP_KEY')),

    // Milliseconds to complete Face ID, fingerprint or PIN
    'timeout' => 60000,

    'guard' => 'web',

    // Unused (routes off), kept for the package defaults
    'middleware' => ['web'],
    'management_middleware' => [],
    'throttle' => null,
    'redirect' => '/',

    // Limits of PasskeyService
    'login_per_minute' => 10,     // sign-in attempts per IP
    'options_per_minute' => 30,   // challenges per IP (also the browser's autofill)
    'register_per_hour' => 10,    // new passkeys per Kamerad
    'max_per_user' => 20,

];
