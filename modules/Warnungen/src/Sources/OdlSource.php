<?php

namespace Modules\Warnungen\src\Sources;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The BfS ODL measuring network (Ortsdosisleistung, gamma radiation): the latest one-hour value of
 * one Messstelle from the open data service at imis.bfs.de, chosen by its 9-digit Kennung. The service
 * knows no alarm itself; the Wehr sets its own threshold.
 */
class OdlSource
{
    public const URL = 'https://www.imis.bfs.de/ogc/opendata/ows';

    /** @return array{kenn: string, name: string, value: float, unit: string, measured_at: ?string} */
    public function fetch(string $kenn): array
    {
        if (! preg_match('/^\d{9}$/', $kenn)) {
            throw new RuntimeException('Ungültige Kennung der Messstelle');
        }

        $response = Http::timeout(15)->acceptJson()->withUserAgent(Client::USER_AGENT)->get(self::URL, [
            'service' => 'WFS',
            'version' => '1.1.0',
            'request' => 'GetFeature',
            'typeName' => 'opendata:odlinfo_odl_1h_latest',
            'outputFormat' => 'application/json',
            'CQL_FILTER' => "kenn='".$kenn."'",
        ]);
        $features = $response->json('features');
        if (! $response->successful() || ! is_array($features)) {
            throw new RuntimeException('BfS antwortet nicht (HTTP '.$response->status().')');
        }

        $p = collect($features)->map(fn ($f) => is_array($f['properties'] ?? null) ? $f['properties'] : [])->first(fn ($p) => (string) ($p['kenn'] ?? '') === $kenn);
        if ($p === null) {
            throw new RuntimeException('Messstelle '.$kenn.' nicht gefunden');
        }
        if ((int) ($p['site_status'] ?? 1) !== 1) {
            throw new RuntimeException('Messstelle meldet: '.Client::text($p['site_status_text'] ?? 'außer Betrieb', 100));
        }
        if (! is_numeric($p['value'] ?? null)) {
            throw new RuntimeException('Messstelle liefert keinen Wert');
        }

        return [
            'kenn' => $kenn,
            'name' => Client::text($p['name'] ?? $kenn, 150),
            'value' => (float) $p['value'],
            'unit' => Client::text($p['unit'] ?? 'µSv/h', 20),
            'measured_at' => is_string($p['end_measure'] ?? null) ? $p['end_measure'] : null,
        ];
    }
}
