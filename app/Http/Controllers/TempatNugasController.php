<?php

namespace App\Http\Controllers;

use App\Models\TempatNugas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TempatNugasController extends Controller
{
    // Public: List all tempat nugas
    public function index(Request $request)
    {
        $query = TempatNugas::query();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('city', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $tempatNugasList = $query->latest()->paginate(9)->withQueryString();

        return view('tempat-nugas.index', compact('tempatNugasList'));
    }

    // Public: Show detail tempat nugas
    public function show($id)
    {
        $tempatNugas = TempatNugas::with(['user', 'reviews.user'])->findOrFail($id);

        $averageRating = $tempatNugas->reviews->avg('rating');
        $totalReviews = $tempatNugas->reviews->count();

        return view('tempat-nugas.show', compact('tempatNugas', 'averageRating', 'totalReviews'));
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
