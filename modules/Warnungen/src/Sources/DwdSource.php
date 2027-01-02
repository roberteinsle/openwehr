<?php

namespace Modules\Warnungen\src\Sources;

use Illuminate\Support\Facades\Http;
use Modules\Warnungen\src\Models\Warning;
use RuntimeException;

/**
 * The DWD's weather warnings for one Warnzelle, from its open GeoServer (maps.dwd.de). Warnzellen of a
 * Gemeinde start with 8 (or 7), those of a Landkreis with 1 and those of a divided or joined one with 9.
 * The two layers name the Warnzelle differently and build IDENTIFIER differently (see externalId). Only warnings that are in force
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
            'CQL_FILTER' => (self::isDistrict($warncell) ? 'GC_WARNCELLID' : 'WARNCELLID')."='".$warncell."'",
        ]);
        $features = $response->json('features');
        if (! $response->successful() || ! is_array($features)) {
            throw new RuntimeException('DWD antwortet nicht (HTTP '.$response->status().')');
        }

        $warnings = [];
        foreach ($features as $feature) {
            $p = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
            $id = self::externalId($warncell, $p);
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

    /**
     * In the Gemeinden layer IDENTIFIER names one warning. In the Landkreise layer it names the whole
     * bulletin: all warnings in Germany share it and the next bulletin brings a new one. There the
     * warning is known by what stays the same: Warnzelle, kind, start and height.
     *
     * @param  array<string, mixed>  $p
     */
    private static function externalId(string $warncell, array $p): string
    {
        $identifier = (string) ($p['IDENTIFIER'] ?? '');
        if ($identifier === '' || ! self::isDistrict($warncell)) {
            return $identifier;
        }

        return implode('.', ['dwd.kreis', $warncell, $p['EC_II'] ?? $p['EVENT'] ?? '', $p['ONSET'] ?? '', (int) ($p['ALTITUDE'] ?? 0)]);
    }

    /** Landkreis (1…), part of one or several joined (9…) */
    private static function isDistrict(string $warncell): bool
    {
        return in_array($warncell[0], ['1', '9'], true);
    }

    public static function layer(string $warncell): string
    {
        return self::isDistrict($warncell) ? 'dwd:Warnungen_Landkreise' : 'dwd:Warnungen_Gemeinden';
    }
}
