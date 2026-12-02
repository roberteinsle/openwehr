<?php

namespace App\Services;

use App\Models\CspReport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Collects what browsers report against the Content-Security-Policy (route csp.report), so the
 * operator sees under Analyse whether the policy would break something before switching it from
 * report-only to enforced (CSP_ENFORCE). Reports are grouped by directive, blocked source (only
 * scheme and host, never a query) and page (path only, numbers as {id}); nothing about the visitor
 * is stored. Browser extensions are ignored, and the table is capped so it can't be flooded.
 */
class CspReports
{
    public const MAX_ROWS = 500;

    public const MAX_BYTES = 16384;

    public const MAX_PER_REQUEST = 20;

    /** Sources injected by browser extensions, not by the app */
    private const IGNORED_SCHEMES = ['chrome-extension', 'moz-extension', 'safari-extension', 'safari-web-extension', 'ms-browser-extension', 'about'];

    /** Keywords browsers send instead of a URL */
    private const KEYWORDS = ['inline', 'eval', 'wasm-eval', 'data', 'blob', 'self', 'trusted-types-policy', 'trusted-types-sink'];

    /**
     * Records the reports in a request body: the old report-uri format {"csp-report": {…}} or the
     * Reporting API's [{"type": "csp-violation", "body": {…}}, …]. Returns how many were kept.
     */
    public function record(string $raw): int
    {
        if ($raw === '' || strlen($raw) > self::MAX_BYTES) {
            return 0;
        }
        $data = json_decode($raw, true);
        if (! is_array($data)) {
            return 0;
        }

        $reports = isset($data['csp-report']) && is_array($data['csp-report'])
            ? [$data['csp-report']]
            : collect(array_is_list($data) ? $data : [])
                ->filter(fn ($r) => is_array($r) && ($r['type'] ?? null) === 'csp-violation' && is_array($r['body'] ?? null))
                ->pluck('body')->all();

        $kept = 0;
        foreach (array_slice($reports, 0, self::MAX_PER_REQUEST) as $report) {
            $row = $this->normalize($report);
            if ($row !== null && $this->store($row)) {
                $kept++;
            }
        }

        return $kept;
    }

    /**
     * @param  array<string, mixed>  $r
     * @return ?array{directive: string, blocked: string, page: string, disposition: string}
     */
    public function normalize(array $r): ?array
    {
        $directive = (string) ($r['effective-directive'] ?? $r['effectiveDirective'] ?? $r['violated-directive'] ?? $r['violatedDirective'] ?? '');
        $directive = strtolower(strtok(trim($directive), ' ') ?: '');
        if (! preg_match('/^[a-z-]{1,60}$/', $directive)) {
            return null;
        }

        $blocked = trim((string) ($r['blocked-uri'] ?? $r['blockedURL'] ?? ''));
        $source = trim((string) ($r['source-file'] ?? $r['sourceFile'] ?? ''));
        foreach ([$blocked, $source] as $url) {
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
            if (in_array($scheme, self::IGNORED_SCHEMES, true)) {
                return null;
            }
        }

        $page = (string) parse_url((string) ($r['document-uri'] ?? $r['documentURL'] ?? ''), PHP_URL_PATH);
        $page = preg_replace('#/\d+(?=/|$)#', '/{id}', $page !== '' ? $page : '/');

        return [
            'directive' => $directive,
            'blocked' => mb_substr($this->source($blocked), 0, 255),
            'page' => mb_substr((string) $page, 0, 255),
            'disposition' => ($r['disposition'] ?? 'report') === 'enforce' ? 'enforce' : 'report',
        ];
    }

    /** "https://cdn.example.com" for a URL (no path or query: they may carry tokens), the keyword otherwise */
    private function source(string $blocked): string
    {
        if (in_array(strtolower($blocked), self::KEYWORDS, true) || $blocked === '') {
            return strtolower($blocked) ?: 'inline';
        }
        $parts = parse_url($blocked);
        if (! is_array($parts) || ! isset($parts['scheme'])) {
            return 'unbekannt';
        }
        if (! isset($parts['host'])) {
            return strtolower($parts['scheme']);
        }

        return strtolower($parts['scheme']).'://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /** @param  array{directive: string, blocked: string, page: string, disposition: string}  $row */
    private function store(array $row): bool
    {
        $exists = CspReport::query()->where('directive', $row['directive'])->where('blocked', $row['blocked'])->where('page', $row['page'])->exists();
        if (! $exists && CspReport::query()->count() >= self::MAX_ROWS) {
            return false;
        }

        $now = now();
        DB::table('csp_reports')->upsert(
            [$row + ['count' => 1, 'first_seen_at' => $now, 'last_seen_at' => $now]],
            ['directive', 'blocked', 'page'],
            ['count' => DB::raw('csp_reports.count + 1'), 'last_seen_at' => $now, 'disposition' => $row['disposition']],
        );

        return true;
    }

    /** @return array{total: int, groups: int, latest: Collection<int, CspReport>} violations seen in the last $days */
    public function summary(int $days = 30): array
    {
        $recent = CspReport::query()->where('last_seen_at', '>=', now()->subDays($days));

        return [
            'total' => (int) (clone $recent)->sum('count'),
            'groups' => (clone $recent)->count(),
            'latest' => (clone $recent)->orderByDesc('count')->orderByDesc('last_seen_at')->limit(15)->get(),
        ];
    }

    public static function enforced(): bool
    {
        return (bool) config('app.csp_enforce');
    }
}
