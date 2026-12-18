<?php

namespace Modules\Warnungen\src\Sources;

use Illuminate\Support\Facades\Http;
use Modules\Warnungen\src\Models\Warning;
use RuntimeException;

/**
 * The DWD's weather warnings for one Warnzelle, from its open GeoServer (maps.dwd.de). Warnzellen of a
 * Gemeinde start with 8 (or 7 for parts), those of a Landkreis with 1. Only warnings that are in force
 * or about to start ("Immediate") are shown to the Kameraden; advance information is kept for the admin only.
 */
class DwdSource
{
    public const URL = 'https://maps.dwd.de/geoserver/dwd/ows';

    /**
     * @return list<array{external_id: string, provider: ?string, level: int, title: string, description: ?string, instruction: ?string, area: ?string, starts_at: ?string, expires_at: ?string, cancel: bool, advance: bool}>
     */
    public function fetch(string $warncell): array
    {
        if (! preg_match('/^\d{9}$/', $warncell)) {
            throw new RuntimeException('Ungültige Warnzellen-ID');
        }

        $response = Http::timeout(15)->acceptJson()->withUserAgent(Client::USER_AGENT)->get(self::URL, [
            'service' => 'WFS',
            'version' => '2.0.0',
            'request' => 'GetFeature',
            'typeName' => self::layer($warncell),
            'outputFormat' => 'application/json',
            'CQL_FILTER' => "WARNCELLID='".$warncell."'",
        ]);
        $features = $response->json('features');
        if (! $response->successful() || ! is_array($features)) {
            throw new RuntimeException('DWD antwortet nicht (HTTP '.$response->status().')');
        }

        $warnings = [];
        foreach ($features as $feature) {
            $p = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
            $id = (string) ($p['IDENTIFIER'] ?? '');
            if ($id === '' || mb_strlen($id) > 200) {
                continue;
            }

            $warnings[] = [
                'external_id' => $id,
                'provider' => 'DWD',
                'level' => Warning::SEVERITIES[$p['SEVERITY'] ?? ''] ?? 1,
                'title' => Client::text($p['HEADLINE'] ?? $p['EVENT'] ?? 'Wetterwarnung', 300),
                'description' => isset($p['DESCRIPTION']) ? Client::text($p['DESCRIPTION'], 5000) : null,
                'instruction' => isset($p['INSTRUCTION']) ? Client::text($p['INSTRUCTION'], 3000) : null,
                'area' => isset($p['AREADESC']) ? Client::text($p['AREADESC'], 500) : null,
                'starts_at' => is_string($p['ONSET'] ?? null) ? $p['ONSET'] : null,
                'expires_at' => is_string($p['EXPIRES'] ?? null) ? $p['EXPIRES'] : null,
                'cancel' => ($p['MSGTYPE'] ?? '') === 'Cancel',
                'advance' => ($p['URGENCY'] ?? 'Immediate') !== 'Immediate',
            ];
        }

        return $warnings;
    }

    /** Gemeinde (8…, 7…) or Landkreis (1…) */
    public static function layer(string $warncell): string
    {
        return str_starts_with($warncell, '1') ? 'dwd:Warnungen_Landkreise' : 'dwd:Warnungen_Gemeinden';
    }
}
