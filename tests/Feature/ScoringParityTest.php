<?php

namespace Tests\Feature;

use App\Services\RecommendationService;
use App\Services\ScoringService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ScoringParityTest extends TestCase
{
    /** @var resource|null */
    private static $rustProcess = null;

    private static int $testPort = 18081;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $root = dirname(__DIR__, 2);
        $binary = $root . (
            DIRECTORY_SEPARATOR === '\\'
                ? '\\services\\scoring-rs\\target\\debug\\scoring-rs.exe'
                : '/services/scoring-rs/target/debug/scoring-rs'
        );

        $needsBuild = ! file_exists($binary);
        if (! $needsBuild) {
            $binaryMtime = filemtime($binary);
            foreach (glob($root . '/services/scoring-rs/src/*.rs') ?: [] as $rsFile) {
                if (filemtime($rsFile) > $binaryMtime) {
                    $needsBuild = true;
                    break;
                }
            }
        }

        if ($needsBuild) {
            $manifest = $root . DIRECTORY_SEPARATOR . 'services' . DIRECTORY_SEPARATOR . 'scoring-rs' . DIRECTORY_SEPARATOR . 'Cargo.toml';
            exec('cargo build --manifest-path ' . escapeshellarg($manifest), $out, $code);
        }

        if (! file_exists($binary)) {
            self::markTestSkipped('Binary scoring-rs tidak ditemukan untuk uji paritas.');
        }

        putenv('SCORING_PORT=' . self::$testPort);

        $nullDevice = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $nullDevice, 'w'],
            2 => ['file', $nullDevice, 'w'],
        ];

        self::$rustProcess = proc_open(
            [$binary],
            $descriptors,
            $pipes,
            $root . DIRECTORY_SEPARATOR . 'services' . DIRECTORY_SEPARATOR . 'scoring-rs',
            null
        );

        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }

        // Tunggu hingga GET /health siap melayani request
        $healthUrl = 'http://127.0.0.1:' . self::$testPort . '/health';
        $ready = false;

        for ($i = 0; $i < 30; $i++) {
            $ctx = stream_context_create(['http' => ['timeout' => 0.2]]);
            $body = @file_get_contents($healthUrl, false, $ctx);
            if ($body !== false && str_contains($body, '"ok"')) {
                $ready = true;
                break;
            }
            usleep(100_000);
        }

        if (! $ready) {
            self::stopRustServer();
            self::fail('Server Rust scoring-rs gagal menyala di port ' . self::$testPort);
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::stopRustServer();
        parent::tearDownAfterClass();
    }

    private static function stopRustServer(): void
    {
        if (is_resource(self::$rustProcess)) {
            proc_terminate(self::$rustProcess);
            proc_close(self::$rustProcess);
            self::$rustProcess = null;
        }
    }

    /**
     * Bandingkan hasil RecommendationService (PHP) dengan ScoringService yang memanggil server Rust sungguhan.
     */
    private function assertRustMatchesPhp(
        array $places,
        array $weights,
        ?float $userLat,
        ?float $userLng,
        string $currentTime,
        string $scenarioName
    ): void {
        config([
            'scoring.driver' => 'rust',
            'scoring.rust_url' => 'http://127.0.0.1:' . self::$testPort,
            'scoring.timeout' => 2,
        ]);

        // Pastikan tidak jatuh ke fallback PHP diam-diam selama uji paritas!
        Log::spy();

        $phpResult = (new RecommendationService())->getRecommendations(
            $places,
            $weights,
            $userLat,
            $userLng,
            $currentTime
        );

        $rustResult = (new ScoringService())->getRecommendations(
            $places,
            $weights,
            $userLat,
            $userLng,
            $currentTime
        );

        Log::shouldNotHaveReceived('warning');

        // 1. Urutan ID pada ranked_places dan closed_places harus sama persis
        $this->assertSame(
            array_column($phpResult['ranked_places'], 'id'),
            array_column($rustResult['ranked_places'], 'id'),
            "Urutan ranked_places berbeda pada skenario: {$scenarioName}"
        );

        $this->assertSame(
            array_column($phpResult['closed_places'], 'id'),
            array_column($rustResult['closed_places'], 'id'),
            "Urutan closed_places berbeda pada skenario: {$scenarioName}"
        );

        // 2. Bandingkan status_label, distance, dan score tiap tempat buka
        foreach ($phpResult['ranked_places'] as $idx => $phpPlace) {
            $rustPlace = $rustResult['ranked_places'][$idx];

            $this->assertSame(
                $phpPlace['status_label'],
                $rustPlace['status_label'],
                "status_label ranked berbeda di indeks {$idx} ({$scenarioName})"
            );

            if ($phpPlace['distance'] === null) {
                $this->assertNull($rustPlace['distance']);
            } else {
                $this->assertEqualsWithDelta($phpPlace['distance'], $rustPlace['distance'], 1e-9);
            }

            $this->assertEqualsWithDelta(
                $phpPlace['score'],
                $rustPlace['score'],
                1e-9,
                "Skor berbeda di indeks {$idx} ({$scenarioName})"
            );
        }

        // 3. Bandingkan status_label dan distance tiap tempat tutup
        foreach ($phpResult['closed_places'] as $idx => $phpClosed) {
            $rustClosed = $rustResult['closed_places'][$idx];

            $this->assertSame($phpClosed['status_label'], $rustClosed['status_label']);

            if ($phpClosed['distance'] === null) {
                $this->assertNull($rustClosed['distance']);
            } else {
                $this->assertEqualsWithDelta($phpClosed['distance'], $rustClosed['distance'], 1e-9);
            }
        }
    }

    public function test_live_parity_across_all_scoring_scenarios(): void
    {
        // Pastikan Http tidak di-fake: kita memanggil server Axum Rust sungguhan
        $health = Http::timeout(2)->get('http://127.0.0.1:' . self::$testPort . '/health');
        $this->assertTrue($health->successful());

        // Skenario 1: Campuran buka normal, overnight, 24 jam, jam tidak diketahui, dan tutup
        $this->assertRustMatchesPhp(
            places: [
                ['id' => 1, 'name' => 'Normal', 'latitude' => -6.20, 'longitude' => 106.80, 'open_time' => '08:00:00', 'close_time' => '22:00:00', 'harga_min' => 20000, 'wifi_speed' => 50, 'power_outlets' => 3, 'noise_level' => 1],
                ['id' => 2, 'name' => 'Overnight', 'latitude' => -6.25, 'longitude' => 106.85, 'open_time' => '20:00:00', 'close_time' => '04:00:00', 'harga_min' => 15000, 'wifi_speed' => 30, 'power_outlets' => 2, 'noise_level' => 2],
                ['id' => 3, 'name' => '24 Jam', 'latitude' => -6.19, 'longitude' => 106.82, 'open_time' => '10:00:00', 'close_time' => '10:00:00', 'harga_min' => 25000, 'wifi_speed' => 80, 'power_outlets' => 3, 'noise_level' => 2],
                ['id' => 4, 'name' => 'Jam Kosong', 'latitude' => -6.22, 'longitude' => 106.79, 'open_time' => null, 'close_time' => null, 'harga_min' => 18000, 'wifi_speed' => 40, 'power_outlets' => 1, 'noise_level' => 1],
            ],
            weights: [0.3, 0.2, 0.2, 0.15, 0.15],
            userLat: -6.21,
            userLng: 106.81,
            currentTime: '23:30:00',
            scenarioName: 'jam_buka_campuran'
        );

        // Skenario 2: Data harga_min & wifi_speed kosong (null -> 0.5 & dikecualikan dari min/max)
        $this->assertRustMatchesPhp(
            places: [
                ['id' => 11, 'name' => 'Wifi Null', 'latitude' => -6.91, 'longitude' => 107.61, 'open_time' => '08:00:00', 'close_time' => '22:00:00', 'harga_min' => 12000, 'wifi_speed' => null, 'power_outlets' => 3, 'noise_level' => 1],
                ['id' => 12, 'name' => 'Harga Null', 'latitude' => -6.92, 'longitude' => 107.62, 'open_time' => '08:00:00', 'close_time' => '22:00:00', 'harga_min' => null, 'wifi_speed' => 60, 'power_outlets' => 2, 'noise_level' => 2],
                ['id' => 13, 'name' => 'Lengkap', 'latitude' => -6.90, 'longitude' => 107.60, 'open_time' => '08:00:00', 'close_time' => '22:00:00', 'harga_min' => 30000, 'wifi_speed' => 20, 'power_outlets' => 1, 'noise_level' => 3],
            ],
            weights: [0.2, 0.25, 0.25, 0.15, 0.15],
            userLat: -6.9147,
            userLng: 107.6098,
            currentTime: '13:00:00',
            scenarioName: 'data_kosong_missing_values'
        );

        // Skenario 3: Skor seri (urutan tie-breaking harus sama persis antara PHP dan Rust)
        $this->assertRustMatchesPhp(
            places: [
                ['id' => 30, 'name' => 'Murah Wifi Lambat', 'latitude' => -6.2, 'longitude' => 106.8, 'open_time' => '08:00:00', 'close_time' => '22:00:00', 'harga_min' => 15000, 'wifi_speed' => 20, 'power_outlets' => 2, 'noise_level' => 2],
                ['id' => 10, 'name' => 'Mahal Wifi Cepat', 'latitude' => -6.2, 'longitude' => 106.8, 'open_time' => '08:00:00', 'close_time' => '22:00:00', 'harga_min' => 25000, 'wifi_speed' => 60, 'power_outlets' => 2, 'noise_level' => 2],
                ['id' => 20, 'name' => 'Tengah Seimbang', 'latitude' => -6.2, 'longitude' => 106.8, 'open_time' => '08:00:00', 'close_time' => '22:00:00', 'harga_min' => 20000, 'wifi_speed' => 40, 'power_outlets' => 2, 'noise_level' => 2],
                ['id' => 5, 'name' => 'Kembar Tengah', 'latitude' => -6.2, 'longitude' => 106.8, 'open_time' => '08:00:00', 'close_time' => '22:00:00', 'harga_min' => 20000, 'wifi_speed' => 40, 'power_outlets' => 2, 'noise_level' => 2],
            ],
            weights: [0.0, 0.5, 0.5, 0.0, 0.0],
            userLat: null,
            userLng: null,
            currentTime: '15:00:00',
            scenarioName: 'urutan_skor_seri'
        );

        // Skenario 4: Tanpa koordinat user & semua bobot aktif nol -> fallback skor 0.5
        $this->assertRustMatchesPhp(
            places: [
                ['id' => 'A', 'name' => 'Tempat A', 'latitude' => -6.20, 'longitude' => 106.80, 'open_time' => '08:00:00', 'close_time' => '23:00:00', 'harga_min' => 20000, 'wifi_speed' => 50, 'power_outlets' => 3, 'noise_level' => 1],
                ['id' => 'B', 'name' => 'Tempat B', 'latitude' => -6.25, 'longitude' => 106.85, 'open_time' => '08:00:00', 'close_time' => '23:00:00', 'harga_min' => 15000, 'wifi_speed' => 20, 'power_outlets' => 2, 'noise_level' => 2],
            ],
            weights: [0.9, 0.0, 0.0, 0.0, 0.0],
            userLat: null,
            userLng: null,
            currentTime: '10:00:00',
            scenarioName: 'tanpa_lokasi_bobot_aktif_nol'
        );
    }
}
