<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds the visitor's address before anything reads it (rate limits per IP, login tokens, activity log).
 *
 * The last entry of X-Forwarded-For is the peer our own reverse proxy talked to; everything before it, and
 * CF-Connecting-IP, comes from outside and can be forged. Cloudflare's header therefore only counts when that
 * peer is one of Cloudflare's servers – or, with TRUST_CLOUDFLARE, a private address (Cloudflare Tunnel).
 * REMOTE_ADDR is no help: the web server of the image has already replaced it with CF-Connecting-IP.
 */
class ClientAddress
{
    /** https://www.cloudflare.com/ips/ (also in the web server configuration of the base image) */
    public const array CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /** Where a tunnel on the own server or network appears */
    private const array INTERNAL = ['127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1/128', 'fc00::/7'];

    public function handle(Request $request, Closure $next): Response
    {
        $forwarded = explode(',', (string) $request->headers->get('X-Forwarded-For'));
        $peer = trim((string) end($forwarded));

        // No reverse proxy (local development, the container's healthcheck): nothing to correct
        if (filter_var($peer, FILTER_VALIDATE_IP)) {
            $address = $this->behindCloudflare($peer) ? $this->announced($request) ?? $peer : $peer;

            $request->server->set('REMOTE_ADDR', $address);
            $request->server->set('HTTP_X_FORWARDED_FOR', $address);
            $request->headers->set('X-Forwarded-For', $address);
        }

        return $next($request);
    }

    private function behindCloudflare(string $peer): bool
    {
        return IpUtils::checkIp($peer, self::CLOUDFLARE)
            || (config('app.trust_cloudflare') && IpUtils::checkIp($peer, self::INTERNAL));
    }

    /** The visitor's address as Cloudflare names it */
    private function announced(Request $request): ?string
    {
        return filter_var(trim((string) $request->headers->get('CF-Connecting-IP')), FILTER_VALIDATE_IP) ?: null;
    }
}
