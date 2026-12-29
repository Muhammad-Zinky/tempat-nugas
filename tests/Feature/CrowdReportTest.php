<?php

namespace Tests\Feature;

use App\Models\CrowdReport;
use App\Models\TempatNugas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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
}
