<?php

namespace Modules\Warnungen\src\Sources;

use Illuminate\Support\Facades\Http;
use Modules\Warnungen\src\Models\Warning;
use RuntimeException;
use Throwable;

/**
 * NINA, the warning app of the BBK: every current warning for a Landkreis (MoWaS, KATWARN, BIWAPP,
 * Polizei, Hochwasser and the DWD) from the open API at warnung.bund.de. The dashboard lists them by
 * Regionalschlüssel (Kreis level, the last 7 digits zero); the text comes from each warning's details.
 */
class NinaSource
{
    public const BASE = 'https://warnung.bund.de/api31';

    /**
     * @return list<array{external_id: string, provider: ?string, level: int, title: string, description: ?string, instruction: ?string, area: ?string, starts_at: ?string, expires_at: ?string, cancel: bool}>
     */
    public function fetch(string $ars): array
    {
        if (! preg_match('/^\d{12}$/', $ars)) {
            throw new RuntimeException('Ungültiger Regionalschlüssel');
        }

        $response = Http::timeout(15)->acceptJson()->withUserAgent(Client::USER_AGENT)->get(self::BASE.'/dashboard/'.$ars.'.json');
        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException('NINA antwortet nicht (HTTP '.$response->status().')');
        }

        $warnings = [];
        foreach ($response->json() as $item) {
            $data = is_array($item['payload']['data'] ?? null) ? $item['payload']['data'] : [];
            $id = (string) ($item['id'] ?? $item['payload']['id'] ?? '');
            if ($id === '' || mb_strlen($id) > 200) {
                continue;
            }

            $warning = [
                'external_id' => $id,
                'provider' => is_string($data['provider'] ?? null) ? mb_strtoupper(mb_substr($data['provider'], 0, 30)) : null,
                'level' => Warning::SEVERITIES[$data['severity'] ?? ''] ?? 1,
                // The dashboard's headline is cut ("…"), the German title is whole
                'title' => Client::text($item['i18nTitle']['de'] ?? $data['headline'] ?? 'Warnung', 300),
                'description' => null,
                'instruction' => null,
                'area' => null,
                'starts_at' => is_string($item['sent'] ?? null) ? $item['sent'] : null,
                'expires_at' => null,
                'cancel' => in_array($data['msgType'] ?? '', ['Cancel'], true),
            ];

            $warnings[] = array_merge($warning, $this->details($id));
        }

        return $warnings;
    }

    /**
     * Text, end and area from the warning itself (CAP as JSON); a failure keeps the dashboard's headline
     *
     * @return array<string, mixed>
     */
    private function details(string $id): array
    {
        try {
            $response = Http::timeout(15)->acceptJson()->withUserAgent(Client::USER_AGENT)->get(self::BASE.'/warnings/'.rawurlencode($id).'.json');
            $infos = $response->successful() ? ($response->json('info') ?? []) : [];
            $sent = $response->successful() ? $response->json('sent') : null;
        } catch (Throwable) {
            return [];
        }
        if (! is_array($infos) || $infos === []) {
            return [];
        }

        $info = collect($infos)->first(fn ($i) => is_array($i) && str_starts_with((string) ($i['language'] ?? ''), 'de')) ?? $infos[0];
        if (! is_array($info)) {
            return [];
        }
        $areas = collect(is_array($info['area'] ?? null) ? $info['area'] : [])->pluck('areaDesc')->filter(fn ($a) => is_string($a))->unique()->implode(', ');

        return array_filter([
            'description' => isset($info['description']) ? Client::text($info['description'], 5000) : null,
            'instruction' => isset($info['instruction']) ? Client::text($info['instruction'], 3000) : null,
            'area' => $areas !== '' ? mb_substr($areas, 0, 500) : null,
            'starts_at' => collect([$info['onset'] ?? null, $info['effective'] ?? null, $sent])->first(fn ($t) => is_string($t)),
            'expires_at' => is_string($info['expires'] ?? null) ? $info['expires'] : null,
            'level' => isset($info['severity']) ? (Warning::SEVERITIES[$info['severity']] ?? null) : null,
        ], fn ($v) => $v !== null && $v !== '');
    }
}
