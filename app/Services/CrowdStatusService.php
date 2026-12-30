<?php

namespace App\Services;

use App\Exceptions\CrowdReportException;
use App\Models\CrowdReport;
use App\Models\TempatNugas;
use App\Models\User;
use InvalidArgumentException;

class CrowdStatusService
{
    /**
     * Hitung jarak antar dua titik koordinat dalam meter (rumus Haversine).
     */
    public function calculateDistanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusMeters = 6371000.0;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadiusMeters * $c;
    }

    /**
     * Cek apakah posisi user masih di dalam radius yang diizinkan dari tempat nugas.
     */
    public function isWithinAllowedRadius(TempatNugas $tempat, float $userLat, float $userLng): bool
    {
        $maxDistance = (int) config('crowd.max_distance_meters', 300);
        $distance = $this->calculateDistanceMeters(
            $userLat,
            $userLng,
            (float) $tempat->latitude,
            (float) $tempat->longitude
        );

        return $distance <= $maxDistance;
    }

    /**
     * Hitung sisa waktu jeda (dalam detik) sebelum user boleh melapor lagi di tempat yang sama.
     */
    public function remainingCooldownSeconds(TempatNugas $tempat, User $user): int
    {
        $cooldownMinutes = (int) config('crowd.cooldown_minutes', 15);

        $latestReport = CrowdReport::query()
            ->where('tempat_nugas_id', $tempat->id)
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if (! $latestReport) {
            return 0;
        }

        $cooldownEndsAt = $latestReport->created_at->copy()->addMinutes($cooldownMinutes);
        $remaining = now()->diffInSeconds($cooldownEndsAt, false);

        return $remaining > 0 ? (int) ceil($remaining) : 0;
    }

    /**
     * Validasi jarak & cooldown, lalu simpan laporan status ramai tanpa menyimpan koordinat user.
     */
    public function submitReport(
        TempatNugas $tempat,
        User $user,
        int $crowdLevel,
        float $userLat,
        float $userLng
    ): CrowdReport {
        if (! in_array($crowdLevel, [
            CrowdReport::LEVEL_SEPI,
            CrowdReport::LEVEL_SEDANG,
            CrowdReport::LEVEL_RAMAI,
        ], true)) {
            throw new InvalidArgumentException('Level keramaian harus bernilai 1 (Sepi), 2 (Sedang), atau 3 (Ramai).');
        }

        $maxDistance = (int) config('crowd.max_distance_meters', 300);
        if (! $this->isWithinAllowedRadius($tempat, $userLat, $userLng)) {
            throw new CrowdReportException(
                "Anda harus berada dalam radius {$maxDistance} meter dari tempat ini untuk melapor.",
                422
            );
        }

        $remainingSeconds = $this->remainingCooldownSeconds($tempat, $user);
        if ($remainingSeconds > 0) {
            $remainingMinutes = (int) ceil($remainingSeconds / 60);
            throw new CrowdReportException(
                "Tunggu {$remainingMinutes} menit lagi sebelum mengirim laporan baru untuk tempat ini.",
                429
            );
        }

        $expirationMinutes = (int) config('crowd.expiration_minutes', 60);

        return CrowdReport::create([
            'tempat_nugas_id' => $tempat->id,
            'user_id' => $user->id,
            'crowd_level' => $crowdLevel,
            'expires_at' => now()->addMinutes($expirationMinutes),
        ]);
    }

    /**
     * Hitung status ramai terkini dari laporan aktif terbaru milik masing-masing user.
     *
     * @return array{level: ?int, label: string, active_reports_count: int, last_reported_at: ?string}
     */
    public function getCurrentStatus(TempatNugas $tempat): array
    {
        $latestActivePerUser = CrowdReport::query()
            ->where('tempat_nugas_id', $tempat->id)
            ->active()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->unique('user_id')
            ->values();

        return $this->summarizeLatestReports($latestActivePerUser);
    }

    /**
     * Ambil status ramai terkini untuk banyak tempat sekaligus (1 query, tanpa N+1).
     *
     * @param  array<int, int>  $placeIds
     * @return array<int, array{level: ?int, label: string, active_reports_count: int, last_reported_at: ?string}>
     */
    public function getStatusesForPlaceIds(array $placeIds): array
    {
        if (empty($placeIds)) {
            return [];
        }

        $activeReportsByPlace = CrowdReport::query()
            ->whereIn('tempat_nugas_id', $placeIds)
            ->active()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('tempat_nugas_id');

        $statuses = [];

        foreach ($placeIds as $placeId) {
            $latestActivePerUser = ($activeReportsByPlace->get($placeId) ?? collect())
                ->unique('user_id')
                ->values();

            $statuses[(int) $placeId] = $this->summarizeLatestReports($latestActivePerUser);
        }

        return $statuses;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, CrowdReport>  $latestActivePerUser
     * @return array{level: ?int, label: string, active_reports_count: int, last_reported_at: ?string}
     */
    private function summarizeLatestReports($latestActivePerUser): array
    {
        if ($latestActivePerUser->isEmpty()) {
            return [
                'level' => null,
                'label' => 'Belum ada laporan terbaru',
                'active_reports_count' => 0,
                'last_reported_at' => null,
            ];
        }

        $average = (float) $latestActivePerUser->avg('crowd_level');

        if ($average <= 1.5) {
            $level = CrowdReport::LEVEL_SEPI;
            $label = 'Sepi';
        } elseif ($average <= 2.5) {
            $level = CrowdReport::LEVEL_SEDANG;
            $label = 'Sedang';
        } else {
            $level = CrowdReport::LEVEL_RAMAI;
            $label = 'Ramai';
        }

        return [
            'level' => $level,
            'label' => $label,
            'active_reports_count' => $latestActivePerUser->count(),
            'last_reported_at' => $latestActivePerUser->first()->created_at->toIso8601String(),
        ];
    }
}
