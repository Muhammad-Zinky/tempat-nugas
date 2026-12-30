<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class ScoringService
{
    public function __construct(
        private readonly RecommendationService $phpEngine = new RecommendationService(),
    ) {}

    /**
     * Hitung rekomendasi menggunakan driver terpilih ('rust' atau 'php') dengan fallback otomatis ke PHP.
     *
     * @return array{ranked_places: array<int, array<string, mixed>>, closed_places: array<int, array<string, mixed>>}
     */
    public function getRecommendations(
        array $places,
        array $weights,
        ?float $userLat = null,
        ?float $userLng = null,
        $currentTime = null
    ): array {
        foreach ($weights as $w) {
            if ($w < 0) {
                throw new InvalidArgumentException('Bobot tidak boleh bernilai negatif.');
            }
        }

        $driver = strtolower((string) config('scoring.driver', 'php'));

        if ($driver !== 'rust') {
            return $this->phpEngine->getRecommendations($places, $weights, $userLat, $userLng, $currentTime);
        }

        try {
            return $this->scoreViaRust($places, $weights, $userLat, $userLng, $currentTime);
        } catch (Throwable $e) {
            Log::warning('Mesin skor Rust gagal atau tidak valid, fallback ke RecommendationService PHP.', [
                'error' => $e->getMessage(),
            ]);

            return $this->phpEngine->getRecommendations($places, $weights, $userLat, $userLng, $currentTime);
        }
    }

    /**
     * Kirim payload minimal ke service Rust Axum dan gabungkan hasilnya kembali ke data lengkap tempat.
     *
     * @return array{ranked_places: array<int, array<string, mixed>>, closed_places: array<int, array<string, mixed>>}
     */
    private function scoreViaRust(
        array $places,
        array $weights,
        ?float $userLat,
        ?float $userLng,
        $currentTime
    ): array {
        $now = $currentTime instanceof Carbon
            ? $currentTime->copy()->setTimezone('Asia/Jakarta')
            : ($currentTime ? Carbon::parse($currentTime, 'Asia/Jakarta') : Carbon::now('Asia/Jakarta'));

        $currentTimeStr = $now->format('H:i:s');

        $placesById = [];
        $payloadPlaces = [];

        foreach (array_values($places) as $index => $place) {
            if (! array_key_exists('id', $place)) {
                throw new RuntimeException("Data tempat pada indeks {$index} tidak memiliki id.");
            }

            $idKey = (string) $place['id'];
            $placesById[$idKey] = $place;

            $payloadPlaces[] = [
                'id' => $place['id'],
                'latitude' => isset($place['latitude']) ? (float) $place['latitude'] : null,
                'longitude' => isset($place['longitude']) ? (float) $place['longitude'] : null,
                'open_time' => $place['open_time'] ?? null,
                'close_time' => $place['close_time'] ?? null,
                'harga_min' => isset($place['harga_min']) ? (float) $place['harga_min'] : null,
                'wifi_speed' => isset($place['wifi_speed']) ? (float) $place['wifi_speed'] : null,
                'power_outlets' => isset($place['power_outlets']) ? (float) $place['power_outlets'] : null,
                'noise_level' => isset($place['noise_level']) ? (float) $place['noise_level'] : null,
            ];
        }

        $baseUrl = rtrim((string) config('scoring.rust_url', 'http://127.0.0.1:8081'), '/');
        $timeout = (float) config('scoring.timeout', 2);

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->post("{$baseUrl}/score", [
                'places' => $payloadPlaces,
                'weights' => array_values(array_map('floatval', $weights)),
                'user_lat' => $userLat,
                'user_lng' => $userLng,
                'current_time' => $currentTimeStr,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException("Service Rust mengembalikan status HTTP {$response->status()}.");
        }

        $data = $response->json();

        if (
            ! is_array($data)
            || ! isset($data['ranked_places'], $data['closed_places'])
            || ! is_array($data['ranked_places'])
            || ! is_array($data['closed_places'])
        ) {
            throw new RuntimeException('Struktur JSON dari service Rust tidak memiliki ranked_places/closed_places yang valid.');
        }

        if (count($data['ranked_places']) + count($data['closed_places']) !== count($placesById)) {
            throw new RuntimeException('Jumlah tempat pada balasan service Rust tidak sesuai dengan jumlah input.');
        }

        $seenIds = [];
        $rankedPlaces = [];
        $closedPlaces = [];

        foreach ($data['ranked_places'] as $item) {
            if (
                ! is_array($item)
                || ! array_key_exists('id', $item)
                || ! array_key_exists('distance', $item)
                || ! isset($item['status_label'], $item['score'])
                || ! is_string($item['status_label'])
                || ! is_numeric($item['score'])
                || ($item['distance'] !== null && ! is_numeric($item['distance']))
            ) {
                throw new RuntimeException('Elemen ranked_places dari service Rust tidak valid.');
            }

            $idKey = (string) $item['id'];
            if (! isset($placesById[$idKey]) || isset($seenIds[$idKey])) {
                throw new RuntimeException("ID tempat '{$idKey}' pada ranked_places tidak dikenal atau duplikat.");
            }
            $seenIds[$idKey] = true;

            $merged = $placesById[$idKey];
            $merged['distance'] = $item['distance'] !== null ? (float) $item['distance'] : null;
            $merged['status_label'] = $item['status_label'];
            $merged['score'] = (float) $item['score'];
            $rankedPlaces[] = $merged;
        }

        foreach ($data['closed_places'] as $item) {
            if (
                ! is_array($item)
                || ! array_key_exists('id', $item)
                || ! array_key_exists('distance', $item)
                || ! isset($item['status_label'])
                || ! is_string($item['status_label'])
                || ($item['distance'] !== null && ! is_numeric($item['distance']))
            ) {
                throw new RuntimeException('Elemen closed_places dari service Rust tidak valid.');
            }

            $idKey = (string) $item['id'];
            if (! isset($placesById[$idKey]) || isset($seenIds[$idKey])) {
                throw new RuntimeException("ID tempat '{$idKey}' pada closed_places tidak dikenal atau duplikat.");
            }
            $seenIds[$idKey] = true;

            $merged = $placesById[$idKey];
            $merged['distance'] = $item['distance'] !== null ? (float) $item['distance'] : null;
            $merged['status_label'] = $item['status_label'];
            $closedPlaces[] = $merged;
        }

        return [
            'ranked_places' => $rankedPlaces,
            'closed_places' => $closedPlaces,
        ];
    }
}
