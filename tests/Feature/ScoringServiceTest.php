<?php

namespace Tests\Feature;

use App\Models\TempatNugas;
use App\Services\ScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ScoringServiceTest extends TestCase
{
    use RefreshDatabase;

    private function samplePlaces(): array
    {
        return [
            [
                'id' => 1,
                'name' => 'Kafe Satu',
                'description' => 'Deskripsi satu',
                'latitude' => -6.20,
                'longitude' => 106.80,
                'open_time' => '08:00:00',
                'close_time' => '23:00:00',
                'harga_min' => 20000,
                'wifi_speed' => 50,
                'power_outlets' => 3,
                'noise_level' => 1,
            ],
            [
                'id' => 2,
                'name' => 'Kafe Dua',
                'description' => 'Deskripsi dua',
                'latitude' => -6.18,
                'longitude' => 106.78,
                'open_time' => '09:00:00',
                'close_time' => '17:00:00',
                'harga_min' => 40000,
                'wifi_speed' => 80,
                'power_outlets' => 2,
                'noise_level' => 3,
            ],
        ];
    }

    public function test_php_driver_does_not_call_rust_http_service(): void
    {
        config(['scoring.driver' => 'php']);
        Http::fake();

        $service = new ScoringService();
        $result = $service->getRecommendations($this->samplePlaces(), [0.2, 0.2, 0.2, 0.2, 0.2], -6.21, 106.81, '21:00:00');

        Http::assertNothingSent();
        $this->assertCount(1, $result['ranked_places']);
        $this->assertCount(1, $result['closed_places']);
    }

    public function test_rust_driver_uses_rust_response_and_preserves_extra_place_fields(): void
    {
        config([
            'scoring.driver' => 'rust',
            'scoring.rust_url' => 'http://127.0.0.1:8081',
            'scoring.timeout' => 2,
        ]);

        Http::fake([
            'http://127.0.0.1:8081/score' => Http::response([
                'ranked_places' => [
                    [
                        'id' => 1,
                        'distance' => 1.57,
                        'status_label' => 'Buka',
                        'score' => 0.9123,
                    ],
                ],
                'closed_places' => [
                    [
                        'id' => 2,
                        'distance' => 4.71,
                        'status_label' => 'Tutup',
                    ],
                ],
            ], 200),
        ]);

        $service = new ScoringService();
        $result = $service->getRecommendations($this->samplePlaces(), [0.3, 0.2, 0.2, 0.1, 0.1], -6.21, 106.81, '21:00');

        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://127.0.0.1:8081/score'
                && $request['current_time'] === '21:00:00'
                && count($request['places']) === 2
                && ! array_key_exists('description', $request['places'][0]);
        });

        $this->assertSame(1, $result['ranked_places'][0]['id']);
        $this->assertSame('Kafe Satu', $result['ranked_places'][0]['name']);
        $this->assertSame('Deskripsi satu', $result['ranked_places'][0]['description']);
        $this->assertSame(0.9123, $result['ranked_places'][0]['score']);
        $this->assertSame(2, $result['closed_places'][0]['id']);
        $this->assertSame('Tutup', $result['closed_places'][0]['status_label']);
    }

    public function test_rust_driver_falls_back_to_php_and_logs_when_rust_is_down(): void
    {
        config([
            'scoring.driver' => 'rust',
            'scoring.rust_url' => 'http://127.0.0.1:8081',
        ]);

        Http::fake([
            'http://127.0.0.1:8081/score' => Http::failedConnection('Connection refused'),
        ]);

        Log::spy();

        $service = new ScoringService();
        $result = $service->getRecommendations($this->samplePlaces(), [0.3, 0.2, 0.2, 0.1, 0.1], -6.21, 106.81, '21:00:00');

        $this->assertCount(1, $result['ranked_places']);
        $this->assertSame(1, $result['ranked_places'][0]['id']);
        $this->assertCount(1, $result['closed_places']);
        $this->assertSame(2, $result['closed_places'][0]['id']);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $msg) => str_contains($msg, 'fallback ke RecommendationService PHP'));
    }

    public function test_rust_driver_falls_back_to_php_and_logs_when_rust_returns_500_or_invalid_json(): void
    {
        config([
            'scoring.driver' => 'rust',
            'scoring.rust_url' => 'http://127.0.0.1:8081',
        ]);

        Http::fakeSequence()
            ->push(['error' => 'Internal server error'], 500)
            ->push(['ranked_places' => [['id' => 999, 'distance' => null, 'status_label' => 'Buka', 'score' => 0.5]], 'closed_places' => []], 200);

        Log::spy();

        $service = new ScoringService();

        // Kasus 1: HTTP 500
        $res1 = $service->getRecommendations($this->samplePlaces(), [0.2, 0.2, 0.2, 0.2, 0.2], null, null, '12:00:00');
        $this->assertCount(2, $res1['ranked_places']);

        // Kasus 2: JSON 200 tetapi jumlah/ID tempat tidak valid
        $res2 = $service->getRecommendations($this->samplePlaces(), [0.2, 0.2, 0.2, 0.2, 0.2], null, null, '12:00:00');
        $this->assertCount(2, $res2['ranked_places']);

        Log::shouldHaveReceived('warning')->twice();
    }

    public function test_tempat_nugas_index_page_works_when_rust_service_is_down(): void
    {
        config([
            'scoring.driver' => 'rust',
            'scoring.rust_url' => 'http://127.0.0.1:8081',
        ]);

        TempatNugas::factory()->create([
            'name' => 'Kafe Fallback Aman',
            'open_time' => '08:00:00',
            'close_time' => '22:00:00',
        ]);

        Http::fake([
            'http://127.0.0.1:8081/score' => Http::failedConnection(),
        ]);

        $this->get(route('tempat-nugas.index', ['target_time' => '12:00']))
            ->assertStatus(200)
            ->assertSee('Kafe Fallback Aman');
    }
}
