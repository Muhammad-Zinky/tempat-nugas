<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\TempatNugas;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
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

        return redirect()->route('tempat-nugas.show', $tempatNugas->id)->with('success', 'Ulasan berhasil dikirim.');
    }

    public function destroy($id)
    {
        $review = Review::findOrFail($id);

        // User can only delete own review, or admin can delete any review
        if (auth()->id() !== $review->user_id && auth()->user()->role !== 'admin') {
            abort(403, 'Unauthorized. Anda tidak memiliki hak untuk menghapus ulasan ini.');
        }

        $review->delete();

        return back()->with('success', 'Ulasan berhasil dihapus.');
    }
}
