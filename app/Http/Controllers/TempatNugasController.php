<?php

namespace App\Http\Controllers;

use App\Models\TempatNugas;
use App\Services\CrowdStatusService;
use App\Services\RecommendationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TempatNugasController extends Controller
{
    // Public: List all tempat nugas with recommendation scoring
    public function index(Request $request)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'weights' => ['nullable', 'array', 'size:5'],
            'weights.*' => ['numeric', 'min:0'],
            'target_time' => ['nullable', 'date_format:H:i'],
            'user_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'user_lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $query = TempatNugas::query();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('city', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $places = $query->get()->toArray();

        $crowdStatusService = new CrowdStatusService();
        $crowdStatuses = $crowdStatusService->getStatusesForPlaceIds(array_column($places, 'id'));
        foreach ($places as &$place) {
            $place['crowd_status'] = $crowdStatuses[$place['id']] ?? [
                'level' => null,
                'label' => 'Belum ada laporan terbaru',
                'active_reports_count' => 0,
                'last_reported_at' => null,
            ];
        }
        unset($place);

        // Default weights: [distance, price, wifi, outlets, noise]
        $weights = $request->input('weights', [0.2, 0.2, 0.2, 0.2, 0.2]);
        $weights = array_map('floatval', $weights);

        $userLat = $request->input('user_lat');
        $userLng = $request->input('user_lng');
        $targetTime = $request->input('target_time');

        $recommendationService = new RecommendationService();
        $result = $recommendationService->getRecommendations(
            $places,
            $weights,
            $userLat !== null ? (float)$userLat : null,
            $userLng !== null ? (float)$userLng : null,
            $targetTime
        );

        $rankedPlaces = $result['ranked_places'];
        $closedPlaces = $result['closed_places'];

        return view('tempat-nugas.index', compact('rankedPlaces', 'closedPlaces', 'weights'));
    }

    // Public: Show detail tempat nugas
    public function show($id)
    {
        $tempatNugas = TempatNugas::with(['user'])->findOrFail($id);

        $averageRating = 0;
        $totalReviews = 0;
        if (class_exists(\App\Models\Review::class)) {
            $tempatNugas->load('reviews.user');
            $averageRating = $tempatNugas->reviews->avg('rating');
            $totalReviews = $tempatNugas->reviews->count();
        }

        $crowdStatus = (new CrowdStatusService())->getCurrentStatus($tempatNugas);

        return view('tempat-nugas.show', compact('tempatNugas', 'averageRating', 'totalReviews', 'crowdStatus'));
    }

    // Admin: Show create form
    public function create()
    {
        $this->authorizeAdmin();

        return view('tempat-nugas.create');
    }

    // Admin: Store new tempat nugas
    public function store(Request $request)
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'address' => ['required', 'string'],
            'city' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'open_time' => ['nullable', 'date_format:H:i'],
            'close_time' => ['nullable', 'date_format:H:i'],
            'wifi_speed' => ['nullable', 'numeric', 'min:0'],
            'harga_min' => ['nullable', 'integer', 'min:0'],
            'power_outlets' => ['required', 'in:1,2,3'],
            'noise_level' => ['required', 'in:1,2,3'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        $validated['slug'] = Str::slug($validated['name']) . '-' . uniqid();
        $validated['user_id'] = auth()->id();

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('tempat-nugas', 'public');
        }

        TempatNugas::create($validated);

        return redirect()->route('tempat-nugas.index')->with('success', 'Tempat nugas berhasil ditambahkan.');
    }

    // Admin: Show edit form
    public function edit($id)
    {
        $this->authorizeAdmin();

        $tempatNugas = TempatNugas::findOrFail($id);

        return view('tempat-nugas.edit', compact('tempatNugas'));
    }

    // Admin: Update tempat nugas
    public function update(Request $request, $id)
    {
        $this->authorizeAdmin();

        $tempatNugas = TempatNugas::findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'address' => ['required', 'string'],
            'city' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'open_time' => ['nullable', 'date_format:H:i'],
            'close_time' => ['nullable', 'date_format:H:i'],
            'wifi_speed' => ['nullable', 'numeric', 'min:0'],
            'harga_min' => ['nullable', 'integer', 'min:0'],
            'power_outlets' => ['required', 'in:1,2,3'],
            'noise_level' => ['required', 'in:1,2,3'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        if ($request->hasFile('image')) {
            if ($tempatNugas->image) {
                Storage::disk('public')->delete($tempatNugas->image);
            }
            $validated['image'] = $request->file('image')->store('tempat-nugas', 'public');
        }

        $tempatNugas->update($validated);

        return redirect()->route('tempat-nugas.show', $tempatNugas->id)->with('success', 'Tempat nugas berhasil diperbarui.');
    }

    // Admin: Delete tempat nugas
    public function destroy($id)
    {
        $this->authorizeAdmin();

        $tempatNugas = TempatNugas::findOrFail($id);

        if ($tempatNugas->image) {
            Storage::disk('public')->delete($tempatNugas->image);
        }

        $tempatNugas->delete();

        return redirect()->route('tempat-nugas.index')->with('success', 'Tempat nugas berhasil dihapus.');
    }

    // Helper to enforce admin check on server side
    private function authorizeAdmin()
    {
        if (!auth()->check() || auth()->user()->role !== 'admin') {
            abort(403, 'Unauthorized. Hanya admin yang dapat mengakses halaman ini.');
        }
    }
}
