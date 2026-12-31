<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateReviewSummaryJob;
use App\Models\Review;
use App\Models\TempatNugas;
use App\Services\ReviewSummaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReviewController extends Controller
{
    public function __construct(
        private readonly ReviewSummaryService $reviewSummaryService = new ReviewSummaryService(),
    ) {}

    public function store(Request $request, $id)
    {
        $tempatNugas = TempatNugas::findOrFail($id);

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string'],
        ]);

        // Check if user already reviewed this place
        $existingReview = Review::where('user_id', auth()->id())
            ->where('tempat_nugas_id', $tempatNugas->id)
            ->first();

        if ($existingReview) {
            return back()->withErrors(['review' => 'Anda sudah memberikan ulasan untuk tempat ini. Satu user hanya dapat memberikan satu ulasan per tempat.']);
        }

        Review::create([
            'user_id' => auth()->id(), // Taken from session, not form
            'tempat_nugas_id' => $tempatNugas->id,
            'rating' => $validated['rating'],
            'comment' => $validated['comment'],
        ]);

        $this->dispatchSummaryIfEligible($tempatNugas);

        return redirect()->route('tempat-nugas.show', $tempatNugas->id)->with('success', 'Ulasan berhasil dikirim.');
    }

    public function destroy($id)
    {
        $review = Review::findOrFail($id);

        // User can only delete own review, or admin can delete any review
        if (auth()->id() !== $review->user_id && auth()->user()->role !== 'admin') {
            abort(403, 'Unauthorized. Anda tidak memiliki hak untuk menghapus ulasan ini.');
        }

        $tempatNugas = $review->tempatNugas;
        $review->delete();

        if ($tempatNugas) {
            // Sembunyikan ringkasan lama segera setelah ada ulasan dihapus agar tidak menampilkan isi basi
            // meskipun ringkasan baru masih dalam antrean atau gagal dibuat.
            $this->reviewSummaryService->clearSummary($tempatNugas);
            $this->dispatchSummaryIfEligible($tempatNugas);
        }

        return back()->with('success', 'Ulasan berhasil dihapus.');
    }

    private function dispatchSummaryIfEligible(TempatNugas $tempatNugas): void
    {
        $minReviews = (int) config('ai.review_summary.min_reviews', 3);
        $reviewCount = Review::where('tempat_nugas_id', $tempatNugas->id)->count();

        if ($reviewCount < $minReviews) {
            return;
        }

        try {
            GenerateReviewSummaryJob::dispatch($tempatNugas->id);
        } catch (Throwable $e) {
            Log::warning('Gagal menjadwalkan atau memproses ringkasan review AI.', [
                'tempat_nugas_id' => $tempatNugas->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
