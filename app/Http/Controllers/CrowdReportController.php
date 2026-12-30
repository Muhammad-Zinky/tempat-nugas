<?php

namespace App\Http\Controllers;

use App\Events\CrowdStatusUpdated;
use App\Exceptions\CrowdReportException;
use App\Models\TempatNugas;
use App\Services\CrowdStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class CrowdReportController extends Controller
{
    public function __construct(
        private readonly CrowdStatusService $crowdStatusService
    ) {}

    /**
     * Public JSON: Ambil status ramai terkini untuk banyak tempat sekaligus.
     */
    public function statuses(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['nullable', 'string', 'max:1000'],
        ]);

        $ids = collect(explode(',', (string) ($validated['ids'] ?? '')))
            ->map(fn ($v) => trim($v))
            ->filter(fn ($v) => ctype_digit($v))
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->take(100)
            ->values()
            ->all();

        if (empty($ids)) {
            $ids = TempatNugas::query()->limit(100)->pluck('id')->all();
        }

        return response()->json([
            'statuses' => $this->crowdStatusService->getStatusesForPlaceIds($ids),
        ]);
    }

    /**
     * Public JSON: Ambil status ramai terkini untuk satu tempat nugas.
     */
    public function status(int $id)
    {
        $tempatNugas = TempatNugas::findOrFail($id);

        return response()->json([
            'tempat_nugas_id' => $tempatNugas->id,
            'crowd_status' => $this->crowdStatusService->getCurrentStatus($tempatNugas),
        ]);
    }

    /**
     * Auth: Simpan laporan status ramai baru dari user.
     */
    public function store(Request $request, int $id)
    {
        $tempatNugas = TempatNugas::findOrFail($id);

        $validated = $request->validate([
            'crowd_level' => ['required', 'integer', 'in:1,2,3'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        // Ambil user murni dari session login, abaikan user_id dari input request
        $user = $request->user();

        // Atomic lock per (user, tempat) untuk mencegah dua request bersamaan lolos cek cooldown
        $lock = Cache::lock("crowd-report:{$user->id}:{$tempatNugas->id}", 10);

        if (! $lock->get()) {
            return $this->errorResponse(
                $request,
                'Laporan Anda sedang diproses, silakan tunggu sebentar.',
                429
            );
        }

        try {
            $this->crowdStatusService->submitReport(
                $tempatNugas,
                $user,
                (int) $validated['crowd_level'],
                (float) $validated['latitude'],
                (float) $validated['longitude']
            );

            $currentStatus = $this->crowdStatusService->getCurrentStatus($tempatNugas);
        } catch (CrowdReportException $e) {
            return $this->errorResponse($request, $e->getMessage(), $e->statusCode);
        } finally {
            $lock->release();
        }

        try {
            CrowdStatusUpdated::dispatch($tempatNugas->id, $currentStatus);
        } catch (Throwable $e) {
            Log::error('Gagal mengirim broadcast status ramai.', [
                'tempat_nugas_id' => $tempatNugas->id,
                'error' => $e->getMessage(),
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Laporan status ramai berhasil dikirim.',
                'tempat_nugas_id' => $tempatNugas->id,
                'crowd_status' => $currentStatus,
            ], 201);
        }

        return redirect()
            ->route('tempat-nugas.show', $tempatNugas->id)
            ->with('success', 'Laporan status ramai berhasil dikirim.');
    }

    private function errorResponse(Request $request, string $message, int $statusCode)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'errors' => [
                    'crowd_report' => [$message],
                ],
            ], $statusCode);
        }

        return back()->withErrors(['crowd_report' => $message]);
    }
}
