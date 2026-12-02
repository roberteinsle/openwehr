<?php

use App\Filament\Pages\Analytics;
use App\Models\CspReport;
use App\Models\User;
use App\Services\CspReports;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(fn () => RateLimiter::clear('csp|127.0.0.1'));

function postCsp(array $body, string $type = 'application/csp-report')
{
    return test()->call('POST', '/csp-meldung', [], [], [], ['CONTENT_TYPE' => $type, 'HTTP_ACCEPT' => '*/*'], json_encode($body));
}

test('every page announces the report address in its report-only policy', function () {
    $response = $this->get('/anmelden')->assertOk();

    expect($response->headers->get('Content-Security-Policy-Report-Only'))->toContain('report-uri '.route('csp.report'))->toContain('report-to csp')
        ->and($response->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and($response->headers->get('Reporting-Endpoints'))->toBe('csp="'.route('csp.report').'"');
});

test('the operator enforces the policy with CSP_ENFORCE', function () {
    config(['app.csp_enforce' => true]);

    $response = $this->get('/anmelden')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")->toContain('report-uri')
        ->and($response->headers->has('Content-Security-Policy-Report-Only'))->toBeFalse();
});

test('reports in both browser formats are grouped without query strings or ids', function () {
    postCsp(['csp-report' => ['document-uri' => 'https://openwehr.ff-musterstadt.de/kalender/12/bearbeiten?token=geheim',
        'violated-directive' => 'script-src-elem', 'effective-directive' => 'script-src-elem',
        'blocked-uri' => 'https://cdn.example.com/lib.js?key=abc', 'disposition' => 'report']])->assertNoContent();

    postCsp([['type' => 'csp-violation', 'url' => 'https://openwehr.ff-musterstadt.de/kalender/34/bearbeiten', 'body' => [
        'documentURL' => 'https://openwehr.ff-musterstadt.de/kalender/34/bearbeiten', 'effectiveDirective' => 'script-src-elem',
        'blockedURL' => 'https://cdn.example.com/other.js', 'disposition' => 'report']]], 'application/reports+json')->assertNoContent();

    expect(CspReport::count())->toBe(1);
    $report = CspReport::first();
    expect($report)->directive->toBe('script-src-elem')->blocked->toBe('https://cdn.example.com')
        ->page->toBe('/kalender/{id}/bearbeiten')->count->toBe(2)
        ->and(json_encode(CspReport::all()))->not->toContain('geheim')->not->toContain('abc');
});

test('browser extensions and garbage are ignored', function () {
    postCsp(['csp-report' => ['document-uri' => 'https://openwehr.ff-musterstadt.de/', 'effective-directive' => 'script-src',
        'blocked-uri' => 'chrome-extension://abcdef/inject.js']])->assertNoContent();
    postCsp(['csp-report' => ['document-uri' => 'https://openwehr.ff-musterstadt.de/', 'effective-directive' => "x'; DROP TABLE users; --",
        'blocked-uri' => 'inline']])->assertNoContent();
    $this->call('POST', '/csp-meldung', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], 'kein json')->assertNoContent();
    $this->call('POST', '/csp-meldung', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], str_repeat('a', CspReports::MAX_BYTES + 1))->assertNoContent();

    expect(CspReport::count())->toBe(0);
});

test('inline and eval keep their keyword, and the table is capped', function () {
    $reports = app(CspReports::class);
    $reports->record(json_encode(['csp-report' => ['document-uri' => 'https://openwehr.ff-musterstadt.de/', 'effective-directive' => 'script-src', 'blocked-uri' => 'eval']]));
    expect(CspReport::first()->blocked)->toBe('eval');

    for ($i = 1; $i <= CspReports::MAX_ROWS + 5; $i++) {
        $reports->record(json_encode(['csp-report' => ['document-uri' => 'https://openwehr.ff-musterstadt.de/seite-'.$i, 'effective-directive' => 'img-src', 'blocked-uri' => 'https://bilder.example.com/x.png']]));
    }
    expect(CspReport::count())->toBe(CspReports::MAX_ROWS);
});

test('the report address has its own rate limit', function () {
    for ($i = 0; $i < 30; $i++) {
        postCsp(['csp-report' => []])->assertNoContent();
    }

    postCsp(['csp-report' => []])->assertStatus(429);
});

test('admins see the grouped reports under Analyse', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    app(CspReports::class)->record(json_encode(['csp-report' => ['document-uri' => 'https://openwehr.ff-musterstadt.de/start',
        'effective-directive' => 'style-src-elem', 'blocked-uri' => 'https://fonts.example.com/css']]));

    $this->actingAs(User::factory()->admin()->create());
    Livewire::test(Analytics::class)
        ->assertSee('Content-Security-Policy (Beobachtungsmodus)')
        ->assertSee('style-src-elem')->assertSee('https://fonts.example.com');
});
