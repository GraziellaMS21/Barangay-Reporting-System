<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LocationSuggestionService
{
    /**
     * Get street and landmark suggestions for coordinates.
     * Caches results by lat/lng rounded to 4 decimal places for 24 hours.
     *
     * @return array<int, array{name: string, label: string, type: string}>
     */
    public function suggest(float $lat, float $lng): array
    {
        $roundedLat = round($lat, 4);
        $roundedLng = round($lng, 4);
        $cacheKey = "location_suggest_{$roundedLat}_{$roundedLng}";

        return Cache::remember($cacheKey, now()->addDay(), function () use ($lat, $lng): array {
            return $this->fetchSuggestions($lat, $lng);
        });
    }

    /**
     * Fetch reverse geocoded info from OpenStreetMap Nominatim.
     *
     * @return array<int, array{name: string, label: string, type: string}>
     */
    protected function fetchSuggestions(float $lat, float $lng): array
    {
        try {
            // OpenStreetMap Nominatim reverse geocoding API
            $response = Http::withHeaders([
                'User-Agent' => 'BarangayCalarianOperations/1.0 (contact: admin@calarian.gov.ph)',
                'Accept-Language' => 'en, fil',
            ])
            ->timeout(3)
            ->get('https://nominatim.openstreetmap.org/reverse', [
                'format' => 'jsonv2',
                'lat' => $lat,
                'lon' => $lng,
                'zoom' => 18,
                'addressdetails' => 1,
            ]);

            if (! $response->successful()) {
                return [];
            }

            $data = $response->json();
            if (! is_array($data)) {
                return [];
            }

            $address = $data['address'] ?? [];
            $suggestions = [];

            // 1. Specific named building or amenity if present (e.g. school, chapel, clinic, commercial)
            $namedPlace = $data['name'] ?? null;
            $amenity = $address['amenity'] ?? $address['building'] ?? $address['place_of_worship'] ?? $address['school'] ?? null;
            if (! empty($namedPlace) && ! in_array($namedPlace, [$address['road'] ?? '', $address['suburb'] ?? '', $address['neighbourhood'] ?? ''], true)) {
                $suggestions[] = [
                    'name' => $namedPlace,
                    'label' => "Near {$namedPlace}",
                    'type' => 'landmark',
                ];
            } elseif (! empty($amenity)) {
                $suggestions[] = [
                    'name' => $amenity,
                    'label' => "Near {$amenity}",
                    'type' => 'landmark',
                ];
            }

            // 2. Road / Street name
            if (! empty($address['road'])) {
                $road = $address['road'];
                $suggestions[] = [
                    'name' => $road,
                    'label' => $road,
                    'type' => 'street',
                ];
            }

            // 3. Specific neighborhood / residential area / hamlet
            $neighbourhood = $address['neighbourhood'] ?? $address['residential'] ?? $address['hamlet'] ?? null;
            if (! empty($neighbourhood) && ! in_array($neighbourhood, array_column($suggestions, 'name'), true)) {
                $suggestions[] = [
                    'name' => $neighbourhood,
                    'label' => $neighbourhood,
                    'type' => 'area',
                ];
            }

            // Fallback: If no street or landmark, try display_name first component
            if (empty($suggestions) && ! empty($data['display_name'])) {
                $parts = explode(',', (string) $data['display_name']);
                $firstPart = trim($parts[0] ?? '');
                if ($firstPart !== '') {
                    $suggestions[] = [
                        'name' => $firstPart,
                        'label' => $firstPart,
                        'type' => 'general',
                    ];
                }
            }

            // Limit to at most 3 distinct suggestions
            return array_slice($suggestions, 0, 3);
        } catch (\Throwable $e) {
            Log::warning('Location suggestion failed: ' . $e->getMessage(), [
                'lat' => $lat,
                'lng' => $lng,
            ]);
            return [];
        }
    }
}
