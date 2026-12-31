@extends('layouts.app')

@section('title', $tempatNugas->name . ' - Tempat Nugas')

@section('content')
    <div class="max-w-4xl mx-auto px-4 py-8">
        <div class="flex justify-between items-center mb-6">
            <a href="{{ route('tempat-nugas.index') }}" class="text-blue-600 hover:underline font-medium text-sm">← Kembali ke Daftar</a>
            @auth
                @if(auth()->user()->role === 'admin')
                    <div class="space-x-2">
                        <a href="{{ route('tempat-nugas.edit', $tempatNugas->id) }}" class="bg-yellow-500 text-white px-3 py-1.5 rounded-md hover:bg-yellow-600 text-sm">Edit</a>
                        <form action="{{ route('tempat-nugas.destroy', $tempatNugas->id) }}" method="POST" class="inline" onsubmit="return confirm('Yakin ingin menghapus tempat ini?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="bg-red-600 text-white px-3 py-1.5 rounded-md hover:bg-red-700 text-sm">Hapus</button>
                        </form>
                    </div>
                @endif
            @endauth
        </div>

        @if(session('success'))
            <div class="mb-6 p-4 bg-green-100 text-green-700 rounded-md">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="mb-6 p-4 bg-red-100 text-red-700 rounded-md">
                <ul>
                    @foreach($errors->all() as $error)
                        <li>- {{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="bg-white rounded-lg shadow-md overflow-hidden mb-8">
            @if($tempatNugas->image)
                <img src="{{ asset('storage/' . $tempatNugas->image) }}" alt="{{ $tempatNugas->name }}" class="w-full h-96 object-cover">
            @else
                <div class="w-full h-64 bg-gray-200 flex items-center justify-center text-gray-400">Tidak ada gambar</div>
            @endif

            <div class="p-8">
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">{{ $tempatNugas->name }}</h1>
                        <div class="flex items-center gap-2 text-sm text-gray-600">
                            <span class="bg-yellow-100 text-yellow-800 px-2 py-0.5 rounded font-bold">⭐ {{ $totalReviews > 0 ? number_format($averageRating, 1) : 'Belum ada rating' }}</span>
                            <span>({{ $totalReviews }} ulasan)</span>
                        </div>
                    </div>
                    <span class="bg-blue-100 text-blue-800 px-3 py-1 rounded-full text-sm font-semibold">{{ $tempatNugas->city }}</span>
                </div>

                <p class="text-gray-700 mb-6 leading-relaxed">{{ $tempatNugas->description }}</p>

                @php
                    $crowdLevel = $crowdStatus['level'] ?? null;
                    $crowdLabel = $crowdStatus['label'] ?? 'Belum ada laporan terbaru';
                    $crowdCount = (int) ($crowdStatus['active_reports_count'] ?? 0);
                    $crowdBadgeClass = match ($crowdLevel) {
                        1 => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                        2 => 'bg-amber-100 text-amber-800 border-amber-200',
                        3 => 'bg-rose-100 text-rose-800 border-rose-200',
                        default => 'bg-gray-100 text-gray-600 border-gray-200',
                    };
                    $crowdIcon = match ($crowdLevel) {
                        1 => '🟢',
                        2 => '🟡',
                        3 => '🔴',
                        default => '⚪',
                    };
                @endphp

                <!-- Live Crowd Status & Report Panel -->
                <div id="crowd-report-panel"
                     data-place-id="{{ $tempatNugas->id }}"
                     data-report-url="{{ route('crowd-reports.store', $tempatNugas->id) }}"
                     data-status-url="{{ route('crowd-reports.status', $tempatNugas->id) }}"
                     data-login-url="{{ route('login') }}"
                     data-authenticated="{{ auth()->check() ? '1' : '0' }}"
                     class="bg-blue-50/60 border border-blue-100 rounded-lg p-6 mb-6">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                        <div>
                            <h3 class="font-bold text-gray-800 text-base mb-1">👥 Status Keramaian Real-Time</h3>
                            <div class="flex flex-wrap items-center gap-2">
                                <span data-crowd-badge="{{ $tempatNugas->id }}"
                                      data-crowd-variant="detail"
                                      class="inline-flex items-center px-3 py-1 rounded-full text-sm font-semibold border {{ $crowdBadgeClass }}">
                                    {{ $crowdIcon }} {{ $crowdLabel }}
                                </span>
                                <span data-crowd-meta="{{ $tempatNugas->id }}" class="text-xs text-gray-600">
                                    @if($crowdLevel && $crowdCount > 0)
                                        {{ $crowdCount }} pelapor aktif · diperbarui {{ !empty($crowdStatus['last_reported_at']) ? \Carbon\Carbon::parse($crowdStatus['last_reported_at'])->diffForHumans() : 'baru saja' }}
                                    @else
                                        Belum ada laporan dalam {{ config('crowd.expiration_minutes', 60) }} menit terakhir
                                    @endif
                                </span>
                            </div>
                        </div>

                        <div>
                            <p class="text-xs font-semibold text-gray-700 mb-2">
                                Sedang di sini? Laporkan kondisi sekarang (radius {{ config('crowd.max_distance_meters', 300) }}m):
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <button type="button"
                                        data-crowd-report-btn
                                        data-level="1"
                                        class="px-3.5 py-2 rounded-md text-sm font-semibold bg-emerald-600 text-white hover:bg-emerald-700 transition cursor-pointer">
                                    🟢 Sepi
                                </button>
                                <button type="button"
                                        data-crowd-report-btn
                                        data-level="2"
                                        class="px-3.5 py-2 rounded-md text-sm font-semibold bg-amber-500 text-white hover:bg-amber-600 transition cursor-pointer">
                                    🟡 Sedang
                                </button>
                                <button type="button"
                                        data-crowd-report-btn
                                        data-level="3"
                                        class="px-3.5 py-2 rounded-md text-sm font-semibold bg-rose-600 text-white hover:bg-rose-700 transition cursor-pointer">
                                    🔴 Ramai
                                </button>
                            </div>
                            @guest
                                <p class="text-xs text-gray-500 mt-1.5">
                                    Klik salah satu tombol di atas untuk <a href="{{ route('login') }}" class="text-blue-600 underline">login</a> terlebih dahulu.
                                </p>
                            @endguest
                        </div>
                    </div>

                    <div id="crowd-report-feedback" class="hidden" role="status" aria-live="polite"></div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-gray-50 p-6 rounded-lg mb-6">
                    <div>
                        <h3 class="font-bold text-gray-800 mb-2">📍 Alamat & Lokasi</h3>
                        <p class="text-gray-600 text-sm mb-2">{{ $tempatNugas->address }}</p>
                        <p class="text-gray-500 text-xs">Lat: {{ $tempatNugas->latitude }}, Lng: {{ $tempatNugas->longitude }}</p>
                    </div>

                    <div>
                        <h3 class="font-bold text-gray-800 mb-2">🕒 Jam Operasional</h3>
                        <p class="text-gray-600 text-sm">
                            {{ $tempatNugas->open_time ? date('H:i', strtotime($tempatNugas->open_time)) : '00:00' }} -
                            {{ $tempatNugas->close_time ? date('H:i', strtotime($tempatNugas->close_time)) : '00:00' }}
                        </p>
                        @if($tempatNugas->close_time && $tempatNugas->open_time && $tempatNugas->close_time < $tempatNugas->open_time)
                            <span class="text-xs text-orange-600 italic">Buka melewati tengah malam</span>
                        @endif
                    </div>

                    <div>
                        <h3 class="font-bold text-gray-800 mb-2">⚡ Fasilitas & Suasana</h3>
                        <p class="text-gray-600 text-sm">📶 WiFi: <strong>{{ $tempatNugas->wifi_speed ? $tempatNugas->wifi_speed . ' Mbps' : '-' }}</strong></p>
                        <p class="text-gray-600 text-sm">🔌 Colokan Listrik:
                            <strong>
                                @if($tempatNugas->power_outlets == 1) Sedikit
                                @elseif($tempatNugas->power_outlets == 2) Cukup
                                @elseif($tempatNugas->power_outlets == 3) Banyak
                                @endif
                            </strong>
                        </p>
                        <p class="text-gray-600 text-sm">🔊 Kebisingan:
                            <strong>
                                @if($tempatNugas->noise_level == 1) Tenang
                                @elseif($tempatNugas->noise_level == 2) Sedang
                                @elseif($tempatNugas->noise_level == 3) Bising
                                @endif
                            </strong>
                        </p>
                    </div>

                    <div>
                        <h3 class="font-bold text-gray-800 mb-2">💰 Harga</h3>
                        <p class="text-gray-600 text-sm">Harga Min: <strong>{{ $tempatNugas->harga_min ? 'Rp ' . number_format($tempatNugas->harga_min, 0, ',', '.') : '-' }}</strong></p>
                    </div>
                </div>

                <!-- Reviews Section -->
                <div class="mt-10 border-t pt-8">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6">Ulasan & Rating ({{ $totalReviews }})</h2>

                    @php
                        $minSummaryReviews = (int) config('ai.review_summary.min_reviews', 3);
                    @endphp

                    <!-- AI Review Summary Box -->
                    <div id="ai-review-summary" class="mb-8 rounded-lg border border-indigo-100 bg-indigo-50/60 p-5">
                        <div class="flex items-center justify-between gap-2 mb-2">
                            <h3 class="text-sm font-bold text-indigo-900">✨ Ringkasan Ulasan AI</h3>
                            @if($totalReviews >= $minSummaryReviews && filled($tempatNugas->review_summary) && $tempatNugas->review_summary_updated_at)
                                <span class="text-xs text-indigo-600">
                                    Diperbarui {{ $tempatNugas->review_summary_updated_at->diffForHumans() }}
                                </span>
                            @endif
                        </div>

                        @if($totalReviews >= $minSummaryReviews && filled($tempatNugas->review_summary))
                            <p class="text-sm text-gray-700 leading-relaxed">{{ $tempatNugas->review_summary }}</p>
                        @elseif($totalReviews < $minSummaryReviews)
                            <p class="text-xs text-gray-600">
                                Ringkasan otomatis akan muncul setelah minimal {{ $minSummaryReviews }} ulasan (saat ini {{ $totalReviews }} ulasan).
                            </p>
                        @else
                            <p class="text-xs text-gray-600">
                                Ringkasan AI untuk ulasan terbaru belum tersedia saat ini.
                            </p>
                        @endif
                    </div>

                    @auth
                        @php
                            $userReview = $tempatNugas->reviews->where('user_id', auth()->id())->first();
                        @endphp

                        @if(!$userReview)
                            <div class="bg-gray-50 p-6 rounded-lg mb-8">
                                <h3 class="font-bold text-gray-700 mb-4">Tulis Ulasan Anda</h3>
                                <form action="{{ route('reviews.store', $tempatNugas->id) }}" method="POST">
                                    @csrf
                                    <div class="mb-4">
                                        <label class="block text-sm font-bold text-gray-700 mb-1">Rating (1 - 5)</label>
                                        <select name="rating" required class="w-full md:w-48 px-3 py-2 border border-gray-300 rounded-md">
                                            <option value="5">⭐⭐⭐⭐⭐ (5)</option>
                                            <option value="4">⭐⭐⭐⭐ (4)</option>
                                            <option value="3">⭐⭐⭐ (3)</option>
                                            <option value="2">⭐⭐ (2)</option>
                                            <option value="1">⭐ (1)</option>
                                        </select>
                                    </div>
                                    <div class="mb-4">
                                        <label class="block text-sm font-bold text-gray-700 mb-1">Komentar / Pengalaman</label>
                                        <textarea name="comment" rows="3" required placeholder="Bagaimana suasana dan fasilitasnya untuk nugas?" class="w-full px-3 py-2 border border-gray-300 rounded-md"></textarea>
                                    </div>
                                    <button type="submit" class="bg-blue-600 text-white font-bold px-4 py-2 rounded-md hover:bg-blue-700">Kirim Ulasan</button>
                                </form>
                            </div>
                        @else
                            <div class="mb-8 p-4 bg-blue-50 text-blue-800 rounded-md text-sm">
                                Anda sudah memberikan ulasan untuk tempat ini.
                            </div>
                        @endif
                    @else
                        <p class="mb-8 text-gray-600 text-sm">Silakan <a href="{{ route('login') }}" class="text-blue-600 underline">login</a> untuk menulis ulasan.</p>
                    @endauth

                    <!-- Review List -->
                    <div class="space-y-4">
                        @forelse($tempatNugas->reviews as $review)
                            <div class="bg-gray-50 p-4 rounded-lg flex justify-between items-start">
                                <div>
                                    <div class="flex items-center gap-2 mb-1">
                                        <strong class="text-gray-800">{{ $review->user->name ?? 'User' }}</strong>
                                        <span class="text-yellow-500 text-sm">
                                            @for($i = 0; $i < $review->rating; $i++) ⭐ @endfor
                                        </span>
                                    </div>
                                    <p class="text-gray-600 text-sm">{{ $review->comment }}</p>
                                    <span class="text-gray-400 text-xs mt-2 block">{{ $review->created_at->diffForHumans() }}</span>
                                </div>

                                @auth
                                    @if(auth()->id() === $review->user_id || auth()->user()->role === 'admin')
                                        <form action="{{ route('reviews.destroy', $review->id) }}" method="POST" onsubmit="return confirm('Hapus ulasan ini?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-600 hover:text-red-800 text-xs font-semibold">Hapus</button>
                                        </form>
                                    @endif
                                @endauth
                            </div>
                        @empty
                            <p class="text-gray-500 text-sm">Belum ada ulasan untuk tempat nugas ini.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
