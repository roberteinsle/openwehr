<?php

namespace App\Services;

use App\Support\FireRanks;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Address → coordinates via the Google Geocoding API (key under Admin → Einstellungen → Dienste) */
class Geocoder
{
    public function __construct(private readonly ServiceSettings $services, private readonly GoogleQuota $quota) {}

    public function available(): bool
    {
        return filled($this->services->googleMapsKey());
    }

    /** Was a lookup refused today because of the daily limit? */
    public function limitReached(): bool
    {
        return $this->available() && $this->quota->exceeded(GoogleQuota::GEOCODING);
    }

    /** @return array{lat: float, lng: float}|null null without key, without result, over the daily limit or on any error */
    public function locate(?string $address): ?array
    {
        $key = $this->services->googleMapsKey();
        if (blank($address) || blank($key) || ! $this->quota->take(GoogleQuota::GEOCODING)) {
            return null;
        }

        try {
            $response = Http::timeout(8)->acceptJson()->get('https://maps.googleapis.com/maps/api/geocode/json', [
                'address' => $address,
                'region' => FireRanks::country(),
                'language' => 'de',
                'key' => $key,
            ]);
            $location = $response->json('results.0.geometry.location');

            return $response->json('status') === 'OK' && isset($location['lat'], $location['lng'])
                ? ['lat' => (float) $location['lat'], 'lng' => (float) $location['lng']]
                : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Address → coordinates via OpenStreetMap's Nominatim, for when no Google key is set (the DIVERA
     * alarm). Sends the address to the OpenStreetMap Foundation; one request per alarm, which is well
     * within Nominatim's usage policy (at most one request a second, a User-Agent naming the app).
     *
     * @return array{lat: float, lng: float}|null
     */
    public function locateOpenStreetMap(?string $address): ?array
    {
        if (blank($address)) {
            return null;
        }

        try {
            $response = Http::timeout(8)->acceptJson()->withUserAgent('openwehr (self-hosted fire brigade app)')
                ->get('https://nominatim.openstreetmap.org/search', ['q' => $address, 'format' => 'jsonv2', 'limit' => 1, 'countrycodes' => FireRanks::country(), 'accept-language' => 'de']);
            $hit = $response->json('0');

            return $response->successful() && isset($hit['lat'], $hit['lon']) && is_numeric($hit['lat']) && is_numeric($hit['lon'])
                ? ['lat' => (float) $hit['lat'], 'lng' => (float) $hit['lon']]
                : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
