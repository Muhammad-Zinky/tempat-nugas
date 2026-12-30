<?php

namespace Tests\Feature;

use App\Events\CrowdStatusUpdated;
use App\Models\CrowdReport;
use App\Models\TempatNugas;
use App\Models\User;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class CrowdReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_submit_crowd_report(): void
    {
        $tempat = TempatNugas::factory()->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        // Web request diarahkan ke login
        $this->post(route('crowd-reports.store', $tempat->id), [
            'crowd_level' => CrowdReport::LEVEL_RAMAI,
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ])->assertRedirect(route('login'));

        // JSON request ditolak 401
        $this->postJson(route('crowd-reports.store', $tempat->id), [
            'crowd_level' => CrowdReport::LEVEL_RAMAI,
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ])->assertStatus(401);

        $this->assertDatabaseCount('crowd_reports', 0);
    }

    public function test_authenticated_user_can_submit_report_and_user_id_comes_from_session(): void
    {
        $user1 = User::factory()->create(['role' => 'user']);
        $user2 = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        $response = $this->actingAs($user1)->postJson(route('crowd-reports.store', $tempat->id), [
            'crowd_level' => CrowdReport::LEVEL_RAMAI,
            'latitude' => -6.914744,
            'longitude' => 107.609810,
            'user_id' => $user2->id, // Mencoba memalsukan user_id orang lain
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('tempat_nugas_id', $tempat->id)
            ->assertJsonPath('crowd_status.level', CrowdReport::LEVEL_RAMAI)
            ->assertJsonPath('crowd_status.label', 'Ramai')
            ->assertJsonPath('crowd_status.active_reports_count', 1);

        $this->assertDatabaseHas('crowd_reports', [
            'tempat_nugas_id' => $tempat->id,
            'user_id' => $user1->id,
            'crowd_level' => CrowdReport::LEVEL_RAMAI,
        ]);
    }

    public function test_validation_rejects_invalid_crowd_level_and_coordinates(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create();

        $response = $this->actingAs($user)->postJson(route('crowd-reports.store', $tempat->id), [
            'crowd_level' => 5,
            'latitude' => -95,
            'longitude' => 190,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['crowd_level', 'latitude', 'longitude']);

        $this->assertDatabaseCount('crowd_reports', 0);
    }

    public function test_out_of_radius_and_cooldown_return_proper_error_codes(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        // Terlalu jauh (> 300 m) -> 422
        $this->actingAs($user)->postJson(route('crowd-reports.store', $tempat->id), [
            'crowd_level' => CrowdReport::LEVEL_SEPI,
            'latitude' => -6.900000,
            'longitude' => 107.609810,
        ])->assertStatus(422);

        $this->assertDatabaseCount('crowd_reports', 0);

        // Dalam radius -> 201
        $this->actingAs($user)->postJson(route('crowd-reports.store', $tempat->id), [
            'crowd_level' => CrowdReport::LEVEL_SEPI,
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ])->assertStatus(201);

        // Kirim lagi saat masih cooldown (< 15 menit) -> 429
        $this->actingAs($user)->postJson(route('crowd-reports.store', $tempat->id), [
            'crowd_level' => CrowdReport::LEVEL_RAMAI,
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ])->assertStatus(429);

        $this->assertDatabaseCount('crowd_reports', 1);
    }

    public function test_concurrent_request_from_same_user_is_blocked_by_cache_lock(): void
    {
        $user1 = User::factory()->create(['role' => 'user']);
        $user2 = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        // Simulasikan request pertama user1 masih memegang lock (sedang diproses)
        $inFlightLock = Cache::lock("crowd-report:{$user1->id}:{$tempat->id}", 10);
        $this->assertTrue($inFlightLock->get());

        try {
            // Request kedua yang masuk bersamaan dari user1 langsung ditolak 429
            $this->actingAs($user1)->postJson(route('crowd-reports.store', $tempat->id), [
                'crowd_level' => CrowdReport::LEVEL_RAMAI,
                'latitude' => -6.914744,
                'longitude' => 107.609810,
            ])->assertStatus(429);

            $this->assertDatabaseCount('crowd_reports', 0);

            // User lain (user2) tidak ikut terblokir oleh lock milik user1
            $this->actingAs($user2)->postJson(route('crowd-reports.store', $tempat->id), [
                'crowd_level' => CrowdReport::LEVEL_SEDANG,
                'latitude' => -6.914744,
                'longitude' => 107.609810,
            ])->assertStatus(201);

            $this->assertDatabaseCount('crowd_reports', 1);
        } finally {
            $inFlightLock->release();
        }

        // Setelah lock dilepas, request user1 bisa diproses normal
        $this->actingAs($user1)->postJson(route('crowd-reports.store', $tempat->id), [
            'crowd_level' => CrowdReport::LEVEL_RAMAI,
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ])->assertStatus(201);

        $this->assertDatabaseCount('crowd_reports', 2);
    }

    public function test_crowd_report_endpoint_is_rate_limited_by_throttle_middleware(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $places = TempatNugas::factory()->count(11)->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        // 10 laporan ke 10 tempat berbeda dalam 15 menit masih diizinkan
        foreach ($places->take(10) as $tempat) {
            $this->actingAs($user)->postJson(route('crowd-reports.store', $tempat->id), [
                'crowd_level' => CrowdReport::LEVEL_SEDANG,
                'latitude' => -6.914744,
                'longitude' => 107.609810,
            ])->assertStatus(201);
        }

        // Request ke-11 ditolak oleh middleware throttle:10,15
        $eleventhPlace = $places->last();
        $this->actingAs($user)->postJson(route('crowd-reports.store', $eleventhPlace->id), [
            'crowd_level' => CrowdReport::LEVEL_SEDANG,
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ])->assertStatus(429);

        $this->assertDatabaseCount('crowd_reports', 10);
    }

    public function test_public_status_endpoint_returns_current_crowd_status(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        $this->actingAs($user)->postJson(route('crowd-reports.store', $tempat->id), [
            'crowd_level' => CrowdReport::LEVEL_SEPI,
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ])->assertStatus(201);

        $this->getJson(route('crowd-reports.status', $tempat->id))
            ->assertStatus(200)
            ->assertJsonPath('tempat_nugas_id', $tempat->id)
            ->assertJsonPath('crowd_status.level', CrowdReport::LEVEL_SEPI)
            ->assertJsonPath('crowd_status.label', 'Sepi')
            ->assertJsonPath('crowd_status.active_reports_count', 1);
    }

    public function test_crowd_status_updated_event_is_dispatched_without_user_data(): void
    {
        Event::fake([CrowdStatusUpdated::class]);

        $user = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        $this->actingAs($user)->postJson(route('crowd-reports.store', $tempat->id), [
            'crowd_level' => CrowdReport::LEVEL_RAMAI,
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ])->assertStatus(201);

        Event::assertDispatched(CrowdStatusUpdated::class, function (CrowdStatusUpdated $event) use ($tempat) {
            $payload = $event->broadcastWith();
            $channelNames = array_map(fn ($ch) => $ch->name, $event->broadcastOn());

            $this->assertEquals(
                ['tempat_nugas_id', 'level', 'label', 'active_reports_count', 'last_reported_at'],
                array_keys($payload)
            );
            $this->assertArrayNotHasKey('user', $payload);
            $this->assertArrayNotHasKey('user_id', $payload);
            $this->assertArrayNotHasKey('latitude', $payload);
            $this->assertArrayNotHasKey('longitude', $payload);
            $this->assertContains('tempat-nugas', $channelNames);
            $this->assertContains("tempat-nugas.{$tempat->id}", $channelNames);

            return $payload['tempat_nugas_id'] === $tempat->id
                && $payload['level'] === CrowdReport::LEVEL_RAMAI
                && $payload['label'] === 'Ramai'
                && $payload['active_reports_count'] === 1
                && ! empty($payload['last_reported_at']);
        });
    }

    public function test_report_remains_saved_and_error_is_logged_when_broadcast_fails(): void
    {
        Broadcast::extend('failing', function () {
            return new class extends Broadcaster
            {
                public function auth($request)
                {
                    return null;
                }

                public function validAuthenticationResponse($request, $result)
                {
                    return null;
                }

                public function broadcast(array $channels, $event, array $payload = [])
                {
                    throw new BroadcastException('Koneksi ke server Reverb terputus.');
                }
            };
        });

        config([
            'broadcasting.default' => 'failing',
            'broadcasting.connections.failing' => ['driver' => 'failing'],
        ]);

        Log::spy();

        $user = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        $response = $this->actingAs($user)->postJson(route('crowd-reports.store', $tempat->id), [
            'crowd_level' => CrowdReport::LEVEL_SEDANG,
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        // Response tetap sukses 201 dan laporan tetap tersimpan di database
        $response->assertStatus(201)
            ->assertJsonPath('crowd_status.level', CrowdReport::LEVEL_SEDANG)
            ->assertJsonPath('crowd_status.label', 'Sedang');

        $this->assertDatabaseHas('crowd_reports', [
            'tempat_nugas_id' => $tempat->id,
            'user_id' => $user->id,
            'crowd_level' => CrowdReport::LEVEL_SEDANG,
        ]);

        // Kegagalan broadcast dicatat ke log error
        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn (string $message, array $context) => str_contains($message, 'Gagal mengirim broadcast status ramai')
                && ($context['tempat_nugas_id'] ?? null) === $tempat->id
                && str_contains($context['error'] ?? '', 'Koneksi ke server Reverb terputus')
            );
    }

    public function test_batch_statuses_endpoint_and_views_display_crowd_badges(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $tempatRamai = TempatNugas::factory()->create([
            'name' => 'Kafe Ramai Sekali',
            'latitude' => -6.914744,
            'longitude' => 107.609810,
            'open_time' => '08:00:00',
            'close_time' => '22:00:00',
        ]);
        $tempatKosong = TempatNugas::factory()->create([
            'name' => 'Kafe Belum Dilaporkan',
            'open_time' => '08:00:00',
            'close_time' => '22:00:00',
        ]);

        Event::fake([CrowdStatusUpdated::class]);

        $this->actingAs($user)->postJson(route('crowd-reports.store', $tempatRamai->id), [
            'crowd_level' => CrowdReport::LEVEL_RAMAI,
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ])->assertStatus(201);

        // Endpoint batch status untuk penyegaran berkala halaman daftar
        $this->getJson(route('crowd-reports.statuses', ['ids' => "{$tempatRamai->id},{$tempatKosong->id}"]))
            ->assertStatus(200)
            ->assertJsonPath("statuses.{$tempatRamai->id}.label", 'Ramai')
            ->assertJsonPath("statuses.{$tempatKosong->id}.label", 'Belum ada laporan terbaru');

        // Halaman daftar menampilkan badge status ramai
        $this->get(route('tempat-nugas.index', ['target_time' => '12:00']))
            ->assertStatus(200)
            ->assertSee('Ramai (1 laporan)')
            ->assertSee('Belum ada laporan terbaru');

        // Halaman detail menampilkan badge status dan tombol lapor Sepi/Sedang/Ramai
        $this->get(route('tempat-nugas.show', $tempatRamai->id))
            ->assertStatus(200)
            ->assertSee('Status Keramaian Real-Time')
            ->assertSee('1 pelapor aktif')
            ->assertSee('Sepi')
            ->assertSee('Sedang')
            ->assertSee('Ramai');
    }
}
