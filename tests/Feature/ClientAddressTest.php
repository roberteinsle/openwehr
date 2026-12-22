<?php

use App\Http\Middleware\ClientAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/** The address the app sees; the web server of the image has already put CF-Connecting-IP into REMOTE_ADDR */
function seenAddress(array $headers): string
{
    return test()->withServerVariables(['REMOTE_ADDR' => $headers['CF-Connecting-IP'] ?? '10.0.1.5'])
        ->get('/address-probe', $headers)->assertOk()->getContent();
}

beforeEach(function () {
    config(['app.trust_cloudflare' => false]);
    Route::get('/address-probe', fn (Request $request) => (string) $request->ip());
});

test('behind Cloudflare the visitor counts, not the Cloudflare server', function (string $edge, string $visitor) {
    expect(seenAddress(['X-Forwarded-For' => $edge, 'CF-Connecting-IP' => $visitor]))->toBe($visitor)
        // Reverse proxy that keeps the list Cloudflare sent
        ->and(seenAddress(['X-Forwarded-For' => "$visitor, $edge", 'CF-Connecting-IP' => $visitor]))->toBe($visitor);
})->with([
    'IPv4' => ['172.70.1.1', '198.51.100.7'],
    'IPv6' => ['2606:4700:10::1', '2001:db8::7'],
]);

test('without Cloudflare a forged header changes nothing', function () {
    expect(seenAddress(['X-Forwarded-For' => '203.0.113.9', 'CF-Connecting-IP' => '198.51.100.7']))->toBe('203.0.113.9')
        ->and(seenAddress(['X-Forwarded-For' => '172.70.1.1, 203.0.113.9', 'CF-Connecting-IP' => '198.51.100.7']))->toBe('203.0.113.9')
        ->and(seenAddress(['X-Forwarded-For' => '198.51.100.7, 203.0.113.9']))->toBe('203.0.113.9');
});

test('a Cloudflare Tunnel counts only with TRUST_CLOUDFLARE', function () {
    $tunnel = ['X-Forwarded-For' => '172.18.0.4', 'CF-Connecting-IP' => '198.51.100.7'];
    expect(seenAddress($tunnel))->toBe('172.18.0.4');

    config(['app.trust_cloudflare' => true]);
    expect(seenAddress($tunnel))->toBe('198.51.100.7')
        // The switch never opens the door to visitors who come past Cloudflare
        ->and(seenAddress(['X-Forwarded-For' => '203.0.113.9', 'CF-Connecting-IP' => '198.51.100.7']))->toBe('203.0.113.9');
});

test('a missing or broken header falls back to the known address', function () {
    expect(seenAddress(['X-Forwarded-For' => '172.70.1.1']))->toBe('172.70.1.1')
        ->and(seenAddress(['X-Forwarded-For' => '172.70.1.1', 'CF-Connecting-IP' => "' OR 1=1 --"]))->toBe('172.70.1.1')
        ->and(seenAddress([]))->toBe('10.0.1.5');
});

test('the login limit is per visitor behind Cloudflare and cannot be dodged with a forged header', function () {
    config(['magic-link.rate_limit_per_ip' => 2]);
    $request = fn (string $peer, string $announced, int $i) => $this
        ->withServerVariables(['REMOTE_ADDR' => $announced])
        ->withHeaders(['X-Forwarded-For' => $peer, 'CF-Connecting-IP' => $announced])
        ->post(route('auth.magic-link.send'), ['email' => "kamerad$i@example.com"]);

    // Two visitors behind the same Cloudflare server each have their own limit
    $request('172.70.1.1', '198.51.100.7', 1)->assertSessionHasNoErrors();
    $request('172.70.1.1', '198.51.100.7', 2)->assertSessionHasNoErrors();
    $request('172.70.1.1', '198.51.100.7', 3)->assertSessionHasErrors('email');
    $request('172.70.1.1', '198.51.100.8', 4)->assertSessionHasNoErrors();

    // Past Cloudflare, a new forged address with every request does not help
    $request('203.0.113.9', '198.51.100.21', 5)->assertSessionHasNoErrors();
    $request('203.0.113.9', '198.51.100.22', 6)->assertSessionHasNoErrors();
    $request('203.0.113.9', '198.51.100.23', 7)->assertSessionHasErrors('email');
});

test('the list of Cloudflare networks is well-formed', function () {
    foreach (ClientAddress::CLOUDFLARE as $range) {
        [$network, $bits] = explode('/', $range);
        expect(filter_var($network, FILTER_VALIDATE_IP))->not->toBeFalse()->and((int) $bits)->toBeGreaterThan(10);
    }
});
