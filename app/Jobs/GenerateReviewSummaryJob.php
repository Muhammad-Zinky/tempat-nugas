<?php

namespace App\Jobs;

use App\Models\TempatNugas;
use App\Services\ReviewSummaryService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateReviewSummaryJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /**
     * Maksimal 3 percobaan saat gagal sementara (429 / 5xx / timeout).
     */
    public int $tries = 3;

    /**
     * Masa berlaku kunci unik sebelum worker mulai memproses job (detik).
     */
    public int $uniqueFor = 120;

    public function __construct(
        public readonly int $tempatNugasId,
    ) {
        $this->tries = (int) config('ai.review_summary.retry_tries', 3);
    }

    public function uniqueId(): string
    {
        return 'review-summary:' . $this->tempatNugasId;
    }

    /**
     * Jeda antar percobaan ulang (detik).
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return config('ai.review_summary.retry_backoff_seconds', [10, 30, 60]);
    }

    public function handle(ReviewSummaryService $reviewSummaryService): void
    {
        $tempat = TempatNugas::find($this->tempatNugasId);
        if (! $tempat) {
            return;
        }

        $reviewSummaryService->refreshSummary($tempat);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Pembuatan ringkasan review AI gagal setelah mencapai batas percobaan ulang.', [
            'tempat_nugas_id' => $this->tempatNugasId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
