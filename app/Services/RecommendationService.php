<?php

namespace App\Services;

use Carbon\Carbon;
use InvalidArgumentException;

class RecommendationService
{
    /**
     * Calculate recommendation scores and rank places.
     * 
     * @param array $places Array of place objects/arrays
     * @param array $weights Associative or indexed weights [distance, price, wifi, outlets, noise]
     * @param float|null $userLat
     * @param float|null $userLng
     * @param string|null $currentTime Time string (H:i) or Carbon instance in Asia/Jakarta
     * @return array ['ranked_places' => [...], 'closed_places' => [...]]
     */
    public function getRecommendations(array $places, array $weights, ?float $userLat = null, ?float $userLng = null, $currentTime = null): array
    {
        // 1. Validate negative weights
        foreach ($weights as $w) {
            if ($w < 0) {
                throw new InvalidArgumentException('Bobot tidak boleh bernilai negatif.');
            }
        }

        $now = $currentTime instanceof Carbon 
            ? $currentTime->setTimezone('Asia/Jakarta') 
            : ($currentTime ? Carbon::parse($currentTime, 'Asia/Jakarta') : Carbon::now('Asia/Jakarta'));

        $currentTimeStr = $now->format('H:i:s');

        $openPlaces = [];
        $closedPlaces = [];

        // 2. Filter Open vs Closed places
        foreach ($places as $place) {
            $openTime = $place['open_time'] ?? null;
            $closeTime = $place['close_time'] ?? null;

            $isOpen = true;
            $statusLabel = 'Buka';

            if (empty($openTime) || empty($closeTime)) {
                $statusLabel = 'Jam buka belum diketahui';
                $isOpen = true; // Unknown opening hours still participate in ranking
            } elseif ($openTime === $closeTime) {
                // 24 hours
                $isOpen = true;
            } else {
                // Compare times
                if ($openTime < $closeTime) {
                    // Normal day
                    $isOpen = ($currentTimeStr >= $openTime && $currentTimeStr < $closeTime);
                } else {
                    // Overnight (passing midnight)
                    $isOpen = ($currentTimeStr >= $openTime || $currentTimeStr < $closeTime);
                }
            }

            // Calculate distance if coordinates available
            $distance = null;
            if ($userLat !== null && $userLng !== null && isset($place['latitude'], $place['longitude'])) {
                $distance = $this->calculateHaversine($userLat, $userLng, (float)$place['latitude'], (float)$place['longitude']);
            }

            $placeData = $place;
            $placeData['distance'] = $distance;
            $placeData['status_label'] = $statusLabel;

            if ($isOpen) {
                $openPlaces[] = $placeData;
            } else {
                $placeData['status_label'] = 'Tutup';
                $closedPlaces[] = $placeData;
            }
        }

        if (empty($openPlaces)) {
            return [
                'ranked_places' => [],
                'closed_places' => $closedPlaces,
            ];
        }

        // 3. Collect non-null values for dynamic min/max calculation (excluding missing data = 0.5)
        $distances = array_filter(array_column($openPlaces, 'distance'), fn($v) => $v !== null);
        $prices = array_filter(array_column($openPlaces, 'harga_min'), fn($v) => $v !== null);
        $wifis = array_filter(array_column($openPlaces, 'wifi_speed'), fn($v) => $v !== null);

        $minDist = !empty($distances) ? min($distances) : 0;
        $maxDist = !empty($distances) ? max($distances) : 0;
        $minPrice = !empty($prices) ? min($prices) : 0;
        $maxPrice = !empty($prices) ? max($prices) : 0;
        $minWifi = !empty($wifis) ? min($wifis) : 0;
        $maxWifi = !empty($wifis) ? max($wifis) : 0;

        // Weights: [distance, price, wifi, outlets, noise]
        $wDist = $weights[0] ?? 0;
        $wPrice = $weights[1] ?? 0;
        $wWifi = $weights[2] ?? 0;
        $wOutlets = $weights[3] ?? 0;
        $wNoise = $weights[4] ?? 0;

        // If location is not provided, distance weight is inactive
        if ($userLat === null || $userLng === null) {
            $wDist = 0;
        }

        // 4. Normalize and calculate score for each open place
        foreach ($openPlaces as &$place) {
            $scores = [];
            $activeWeights = [];

            // Distance
            if ($wDist > 0) {
                if ($place['distance'] !== null && $maxDist !== $minDist) {
                    $normDist = 1 - (($place['distance'] - $minDist) / ($maxDist - $minDist));
                } else {
                    $normDist = 1.0;
                }
                $scores[] = $wDist * $normDist;
                $activeWeights[] = $wDist;
            }

            // Price (harga_min)
            if ($wPrice > 0) {
                if (isset($place['harga_min']) && $place['harga_min'] !== null) {
                    if ($maxPrice !== $minPrice) {
                        $normPrice = 1 - (($place['harga_min'] - $minPrice) / ($maxPrice - $minPrice));
                    } else {
                        $normPrice = 1.0;
                    }
                    $scores[] = $wPrice * $normPrice;
                } else {
                    // Missing data assigned 0.5 and excluded from min/max calculation
                    $scores[] = $wPrice * 0.5;
                }
                $activeWeights[] = $wPrice;
            }

            // WiFi Speed
            if ($wWifi > 0) {
                if (isset($place['wifi_speed']) && $place['wifi_speed'] !== null) {
                    if ($maxWifi !== $minWifi) {
                        $normWifi = ($place['wifi_speed'] - $minWifi) / ($maxWifi - $minWifi);
                    } else {
                        $normWifi = 1.0;
                    }
                    $scores[] = $wWifi * $normWifi;
                } else {
                    // Missing data assigned 0.5
                    $scores[] = $wWifi * 0.5;
                }
                $activeWeights[] = $wWifi;
            }

            // Power Outlets (scale 1-3)
            if ($wOutlets > 0) {
                $outlets = $place['power_outlets'] ?? 2; // default medium if missing
                $normOutlets = ($outlets - 1) / 2;
                $scores[] = $wOutlets * $normOutlets;
                $activeWeights[] = $wOutlets;
            }

            // Noise Level (scale 1-3, lower is better)
            if ($wNoise > 0) {
                $noise = $place['noise_level'] ?? 2; // default medium if missing
                $normNoise = 1 - (($noise - 1) / 2);
                $scores[] = $wNoise * $normNoise;
                $activeWeights[] = $wNoise;
            }

            $sumWeights = array_sum($activeWeights);
            if ($sumWeights > 0) {
                $place['score'] = array_sum($scores) / $sumWeights;
            } else {
                // All active weights zero -> fallback to equal weights
                $place['score'] = 0.5;
            }
        }
        unset($place);

        // Sort open places by score descending
        usort($openPlaces, fn($a, $b) => $b['score'] <=> $a['score']);

        return [
            'ranked_places' => $openPlaces,
            'closed_places' => $closedPlaces,
        ];
    }

    private function calculateHaversine(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371; // km

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
