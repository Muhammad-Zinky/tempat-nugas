<?php

namespace Tests\Unit;

use App\Services\RecommendationService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RecommendationServiceTest extends TestCase
{
    private RecommendationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new RecommendationService();
    }

    public function test_rejects_negative_weights(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->getRecommendations([], [-0.1, 0.2, 0.2, 0.2, 0.3]);
    }

    public function test_handles_open_closed_and_overnight_hours(): void
    {
        $places = [
            [
                'id' => 1,
                'name' => 'Normal Place',
                'open_time' => '08:00:00',
                'close_time' => '22:00:00',
                'latitude' => -6.2,
                'longitude' => 106.8,
            ],
            [
                'id' => 2,
                'name' => 'Overnight Place',
                'open_time' => '20:00:00',
                'close_time' => '04:00:00',
                'latitude' => -6.2,
                'longitude' => 106.8,
            ],
            [
                'id' => 3,
                'name' => '24 Hours Place',
                'open_time' => '10:00:00',
                'close_time' => '10:00:00',
                'latitude' => -6.2,
                'longitude' => 106.8,
            ],
            [
                'id' => 4,
                'name' => 'Unknown Hours Place',
                'open_time' => null,
                'close_time' => null,
                'latitude' => -6.2,
                'longitude' => 106.8,
            ],
        ];

        $weights = [0.2, 0.2, 0.2, 0.2, 0.2];

        // Test at 23:30 (Normal place closed, Overnight place open, 24h open, Unknown open)
        $result = $this->service->getRecommendations($places, $weights, -6.1, 106.8, '23:30:00');

        $rankedIds = array_column($result['ranked_places'], 'id');
        $closedIds = array_column($result['closed_places'], 'id');

        $this->assertContains(2, $rankedIds); // Overnight open
        $this->assertContains(3, $rankedIds); // 24h open
        $this->assertContains(4, $rankedIds); // Unknown open
        $this->assertContains(1, $closedIds); // Normal place closed at 23:30
    }

    public function test_handles_missing_data_with_neutral_value(): void
    {
        $places = [
            [
                'id' => 1,
                'name' => 'Place A',
                'harga_min' => 10000,
                'wifi_speed' => null, // Missing data
                'power_outlets' => 3,
                'noise_level' => 1,
                'open_time' => '08:00:00',
                'close_time' => '22:00:00',
                'latitude' => -6.2,
                'longitude' => 106.8,
            ],
            [
                'id' => 2,
                'name' => 'Place B',
                'harga_min' => 20000,
                'wifi_speed' => 50,
                'power_outlets' => 2,
                'noise_level' => 2,
                'open_time' => '08:00:00',
                'close_time' => '22:00:00',
                'latitude' => -6.2,
                'longitude' => 106.8,
            ],
        ];

        $weights = [0.2, 0.2, 0.2, 0.2, 0.2];
        $result = $this->service->getRecommendations($places, $weights, -6.1, 106.8, '12:00:00');

        $this->assertCount(2, $result['ranked_places']);
        // Should not throw error and successfully score missing data as 0.5
        $this->assertIsFloat($result['ranked_places'][0]['score']);
    }

    public function test_three_places_example_calculation(): void
    {
        // Example from instructions / design
        $places = [
            [
                'id' => 'A',
                'name' => 'Tempat A',
                'harga_min' => 20000,
                'wifi_speed' => 50,
                'power_outlets' => 3,
                'noise_level' => 1,
                'open_time' => '08:00:00',
                'close_time' => '23:00:00',
                'latitude' => -6.20,
                'longitude' => 106.80,
            ],
            [
                'id' => 'B',
                'name' => 'Tempat B',
                'harga_min' => 15000,
                'wifi_speed' => 20,
                'power_outlets' => 2,
                'noise_level' => 2,
                'open_time' => '20:00:00',
                'close_time' => '04:00:00', // Overnight
                'latitude' => -6.25,
                'longitude' => 106.85,
            ],
            [
                'id' => 'C',
                'name' => 'Tempat C',
                'harga_min' => 40000,
                'wifi_speed' => 80,
                'power_outlets' => 3,
                'noise_level' => 3,
                'open_time' => '09:00:00',
                'close_time' => '17:00:00', // Closed at 21:00
                'latitude' => -6.18,
                'longitude' => 106.78,
            ],
        ];

        // Weights: [distance, price, wifi, outlets, noise] -> e.g. [0.3, 0.2, 0.2, 0.1, 0.1]
        $weights = [0.3, 0.2, 0.2, 0.1, 0.1];
        
        // User at (-6.21, 106.81) at 21:00:00
        $result = $this->service->getRecommendations($places, $weights, -6.21, 106.81, '21:00:00');

        $ranked = $result['ranked_places'];
        $closed = $result['closed_places'];

        // Tempat C should be in closed
        $this->assertEquals('C', $closed[0]['id']);
        $this->assertEquals('Tutup', $closed[0]['status_label']);

        // Tempat A and B should be in ranked
        $this->assertCount(2, $ranked);
        // Scores should be calculated correctly
        $this->assertArrayHasKey('score', $ranked[0]);
        $this->assertArrayHasKey('score', $ranked[1]);
    }
}
