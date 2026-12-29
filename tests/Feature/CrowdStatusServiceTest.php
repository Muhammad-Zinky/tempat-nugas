<?php

namespace Tests\Feature;

use App\Exceptions\CrowdReportException;
use App\Models\CrowdReport;
use App\Models\TempatNugas;
use App\Models\User;
use App\Services\CrowdStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CrowdStatusServiceTest extends TestCase
{
    use RefreshDatabase;

    private CrowdStatusService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CrowdStatusService();
    }

    public function test_crowd_reports_table_does_not_store_user_coordinates(): void
    {
        $this->assertFalse(Schema::hasColumn('crowd_reports', 'latitude'));
        $this->assertFalse(Schema::hasColumn('crowd_reports', 'longitude'));
    }

    public function test_user_within_allowed_radius_can_submit_report(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        // Sekitar ~111 meter di utara lokasi tempat (masih di bawah 300 m)
        $report = $this->service->submitReport($tempat, $user, CrowdReport::LEVEL_RAMAI, -6.913744, 107.609810);

        $this->assertDatabaseHas('crowd_reports', [
            'id' => $report->id,
            'tempat_nugas_id' => $tempat->id,
            'user_id' => $user->id,
            'crowd_level' => CrowdReport::LEVEL_RAMAI,
        ]);

        $this->assertTrue($report->expires_at->greaterThan(now()->addMinutes(59)));
        $this->assertTrue($report->expires_at->lessThanOrEqualTo(now()->addMinutes(60)));
    }

    public function test_user_outside_allowed_radius_is_rejected_and_uses_config_radius(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        // Sekitar ~555 meter di utara (melebihi default 300 m)
        try {
            $this->service->submitReport($tempat, $user, CrowdReport::LEVEL_SEPI, -6.909744, 107.609810);
            $this->fail('Seharusnya melempar CrowdReportException karena jarak terlalu jauh.');
        } catch (CrowdReportException $e) {
            $this->assertSame(422, $e->statusCode);
        }

        $this->assertDatabaseCount('crowd_reports', 0);

        // Jika config radius diperbesar jadi 1000 m, titik yang sama sekarang diterima
        config(['crowd.max_distance_meters' => 1000]);
        $report = $this->service->submitReport($tempat, $user, CrowdReport::LEVEL_SEPI, -6.909744, 107.609810);
        $this->assertDatabaseHas('crowd_reports', ['id' => $report->id]);
    }

    public function test_same_user_must_wait_cooldown_before_reporting_again(): void
    {
        $user1 = User::factory()->create(['role' => 'user']);
        $user2 = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        $this->service->submitReport($tempat, $user1, CrowdReport::LEVEL_SEPI, -6.914744, 107.609810);

        // 5 menit kemudian, user1 ditolak (jeda 15 menit)
        $this->travel(5)->minutes();
        try {
            $this->service->submitReport($tempat, $user1, CrowdReport::LEVEL_RAMAI, -6.914744, 107.609810);
            $this->fail('Seharusnya melempar CrowdReportException karena masih dalam masa jeda.');
        } catch (CrowdReportException $e) {
            $this->assertSame(429, $e->statusCode);
        }

        // User lain (user2) tetap boleh melapor di tempat yang sama
        $this->service->submitReport($tempat, $user2, CrowdReport::LEVEL_SEDANG, -6.914744, 107.609810);
        $this->assertDatabaseCount('crowd_reports', 2);

        // Setelah total 16 menit sejak laporan pertama user1, user1 boleh melapor lagi
        $this->travel(11)->minutes();
        $this->service->submitReport($tempat, $user1, CrowdReport::LEVEL_RAMAI, -6.914744, 107.609810);
        $this->assertDatabaseCount('crowd_reports', 3);
    }

    public function test_expired_reports_are_excluded_from_current_status(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        $this->service->submitReport($tempat, $user, CrowdReport::LEVEL_RAMAI, -6.914744, 107.609810);

        // Menit ke-59 masih aktif
        $this->travel(59)->minutes();
        $activeStatus = $this->service->getCurrentStatus($tempat);
        $this->assertSame(CrowdReport::LEVEL_RAMAI, $activeStatus['level']);
        $this->assertSame('Ramai', $activeStatus['label']);
        $this->assertSame(1, $activeStatus['active_reports_count']);

        // Menit ke-61 sudah kedaluwarsa
        $this->travel(2)->minutes();
        $expiredStatus = $this->service->getCurrentStatus($tempat);
        $this->assertNull($expiredStatus['level']);
        $this->assertSame('Belum ada laporan terbaru', $expiredStatus['label']);
        $this->assertSame(0, $expiredStatus['active_reports_count']);
        $this->assertNull($expiredStatus['last_reported_at']);
    }

    public function test_aggregation_uses_only_latest_active_report_per_user(): void
    {
        $userA = User::factory()->create(['role' => 'user']);
        $userB = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create([
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        // Menit 0: User A melapor Sepi (1)
        $this->service->submitReport($tempat, $userA, CrowdReport::LEVEL_SEPI, -6.914744, 107.609810);

        // Menit 20 (lewat cooldown): User A memperbarui laporannya jadi Ramai (3)
        // Kedua laporan User A masih aktif (< 60 menit), tapi yang dihitung harus hanya laporan terbaru (3)
        $this->travel(20)->minutes();
        $this->service->submitReport($tempat, $userA, CrowdReport::LEVEL_RAMAI, -6.914744, 107.609810);

        $statusAfterUserAUpdate = $this->service->getCurrentStatus($tempat);
        $this->assertSame(CrowdReport::LEVEL_RAMAI, $statusAfterUserAUpdate['level']);
        $this->assertSame('Ramai', $statusAfterUserAUpdate['label']);
        $this->assertSame(1, $statusAfterUserAUpdate['active_reports_count']);

        // User B melapor Sepi (1) -> agregasi: (3 + 1) / 2 = 2.0 -> Sedang, 2 pelapor aktif
        $this->service->submitReport($tempat, $userB, CrowdReport::LEVEL_SEPI, -6.914744, 107.609810);

        $combinedStatus = $this->service->getCurrentStatus($tempat);
        $this->assertSame(CrowdReport::LEVEL_SEDANG, $combinedStatus['level']);
        $this->assertSame('Sedang', $combinedStatus['label']);
        $this->assertSame(2, $combinedStatus['active_reports_count']);
    }
}
