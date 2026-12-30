<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekomendasi Tempat Nugas - Peta & Skor</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        #map { height: 400px; width: 100%; border-radius: 0.5rem; z-index: 10; }
    </style>
</head>
<body class="bg-gray-100 min-h-screen">
    <nav class="bg-white shadow-sm py-4 px-6 flex justify-between items-center">
        <a href="{{ route('home') }}" class="text-xl font-bold text-blue-600">Tempat Nugas</a>
        <div class="space-x-4">
            <a href="{{ route('tempat-nugas.index') }}" class="text-gray-600 hover:text-blue-600">Daftar Tempat</a>
            @auth
                <a href="{{ route('dashboard') }}" class="text-gray-600 hover:text-blue-600">Dashboard ({{ auth()->user()->role }})</a>
                <form action="{{ route('logout') }}" method="POST" class="inline">
                    @csrf
                    <button type="submit" class="text-red-600 hover:underline">Logout</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="text-blue-600 hover:underline">Login</a>
                <a href="{{ route('register') }}" class="bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700">Register</a>
            @endauth
        </div>
    </nav>

    <div class="max-w-7xl mx-auto px-4 py-8" data-crowd-statuses-url="{{ route('crowd-reports.statuses') }}">
        <div class="flex flex-col md:flex-row justify-between items-center mb-6 gap-4">
            <h1 class="text-3xl font-bold text-gray-800">Rekomendasi Tempat Nugas & Peta</h1>
            
            <div class="flex flex-wrap gap-2 w-full md:w-auto items-center">
                @auth
                    @if(auth()->user()->role === 'admin')
                        <a href="{{ route('tempat-nugas.create') }}" class="bg-green-600 text-white px-4 py-2 rounded-md hover:bg-green-700 whitespace-nowrap">+ Tambah Tempat</a>
                    @endif
                @endauth
            </div>
        </div>

        @if($errors->any())
            <div class="mb-6 p-4 bg-red-100 text-red-700 rounded-md text-sm">
                <ul>
                    @foreach($errors->all() as $error)
                        <li>- {{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Recommendation Weights & Filters Form -->
        <div class="bg-white p-6 rounded-lg shadow-md mb-8">
            <h2 class="text-xl font-bold text-gray-800 mb-4">⚙️ Pengaturan Preferensi Skor Rekomendasi</h2>
            <form action="{{ route('tempat-nugas.index') }}" method="GET" id="filter-form">
                <input type="hidden" name="user_lat" id="user_lat" value="{{ request('user_lat') }}">
                <input type="hidden" name="user_lng" id="user_lng" value="{{ request('user_lng') }}">

                <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-4 mb-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Cari Nama/Kota</label>
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari..."
                            class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Jam Target</label>
                        <input type="time" name="target_time" value="{{ request('target_time', date('H:i')) }}"
                            class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Bobot Jarak ({{ $weights[0] ?? 0.2 }})</label>
                        <input type="number" step="0.1" min="0" max="1" name="weights[0]" value="{{ $weights[0] ?? 0.2 }}"
                            class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Bobot Harga ({{ $weights[1] ?? 0.2 }})</label>
                        <input type="number" step="0.1" min="0" max="1" name="weights[1]" value="{{ $weights[1] ?? 0.2 }}"
                            class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Bobot WiFi ({{ $weights[2] ?? 0.2 }})</label>
                        <input type="number" step="0.1" min="0" max="1" name="weights[2]" value="{{ $weights[2] ?? 0.2 }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Bobot Colokan ({{ $weights[3] ?? 0.2 }})</label>
                        <input type="number" step="0.1" min="0" max="1" name="weights[3]" value="{{ $weights[3] ?? 0.2 }}"
                            class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm">
                    </div>
                </div>

                <div class="flex flex-wrap justify-between items-center gap-4">
                    <div class="flex items-center gap-2">
                        <label class="text-xs font-bold text-gray-700">Bobot Kebisingan:</label>
                        <input type="number" step="0.1" min="0" max="1" name="weights[4]" value="{{ $weights[4] ?? 0.2 }}"
                            class="w-24 px-3 py-1.5 border border-gray-300 rounded-md text-sm">
                    </div>

                    <div class="flex gap-2">
                        <button type="button" id="btn-location" class="bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 text-sm font-semibold flex items-center gap-2">
                            📍 Lokasi Saya & Hitung Jarak
                        </button>
                        <button type="submit" class="bg-gray-800 text-white px-4 py-2 rounded-md hover:bg-gray-700 text-sm font-semibold">
                            Terapkan Skor & Filter
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div id="location-status" class="mb-4 text-sm text-gray-600 hidden"></div>

        <!-- Map Container -->
        <div class="mb-8 bg-white p-4 rounded-lg shadow-md">
            <div id="map"></div>
        </div>

        @if(session('success'))
            <div class="mb-6 p-4 bg-green-100 text-green-700 rounded-md">
                {{ session('success') }}
            </div>
        @endif

        <!-- Ranked Places (Open) -->
        <h2 class="text-2xl font-bold text-gray-800 mb-4">🏆 Tempat Nugas Direkomendasikan (Buka)</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-12">
            @forelse($rankedPlaces as $tempat)
                <div class="place-card bg-white rounded-lg shadow-md overflow-hidden flex flex-col justify-between border-2 border-blue-100"
                     data-lat="{{ $tempat['latitude'] }}"
                     data-lng="{{ $tempat['longitude'] }}">
                    <div>
                        @if(!empty($tempat['image']))
                            <img src="{{ asset('storage/' . $tempat['image']) }}" alt="{{ $tempat['name'] }}" class="w-full h-48 object-cover">
                        @else
                            <div class="w-full h-48 bg-gray-200 flex items-center justify-center text-gray-400">Tidak ada gambar</div>
                        @endif
                        <div class="p-6">
                            <div class="flex justify-between items-start mb-2">
                                <h3 class="text-xl font-bold text-gray-800">{{ $tempat['name'] }}</h3>
                                <span class="bg-green-100 text-green-800 text-xs px-2.5 py-0.5 rounded font-bold">Skor: {{ number_format($tempat['score'], 2) }}</span>
                            </div>
                            @php
                                $cStatus = $tempat['crowd_status'] ?? ['level' => null, 'label' => 'Belum ada laporan terbaru', 'active_reports_count' => 0];
                                $cLevel = $cStatus['level'] ?? null;
                                $cBadgeClass = match ($cLevel) {
                                    1 => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                    2 => 'bg-amber-100 text-amber-800 border-amber-200',
                                    3 => 'bg-rose-100 text-rose-800 border-rose-200',
                                    default => 'bg-gray-100 text-gray-600 border-gray-200',
                                };
                                $cIcon = match ($cLevel) {
                                    1 => '🟢',
                                    2 => '🟡',
                                    3 => '🔴',
                                    default => '⚪',
                                };
                            @endphp
                            <div class="mb-3">
                                <span data-crowd-badge="{{ $tempat['id'] }}"
                                      data-crowd-variant="compact"
                                      class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $cBadgeClass }}">
                                    @if($cLevel)
                                        {{ $cIcon }} {{ $cStatus['label'] }} ({{ (int) $cStatus['active_reports_count'] }} laporan)
                                    @else
                                        {{ $cIcon }} Belum ada laporan terbaru
                                    @endif
                                </span>
                            </div>
                            <p class="text-gray-600 text-sm mb-4 line-clamp-2">{{ $tempat['description'] }}</p>
                            <div class="text-xs text-gray-500 space-y-1">
                                <p>📍 Kota: {{ $tempat['city'] }}</p>
                                <p>📶 WiFi: {{ $tempat['wifi_speed'] ? $tempat['wifi_speed'] . ' Mbps' : 'Tidak ada info' }}</p>
                                <p>☕ Harga Min: {{ $tempat['harga_min'] ? 'Rp ' . number_format($tempat['harga_min'], 0, ',', '.') : 'Tidak ada info' }}</p>
                                <p>🕒 Jam Buka: {{ $tempat['open_time'] ? date('H:i', strtotime($tempat['open_time'])) : '00:00' }} - {{ $tempat['close_time'] ? date('H:i', strtotime($tempat['close_time'])) : '00:00' }} <span class="text-green-600 font-semibold">({{ $tempat['status_label'] }})</span></p>
                                @if(isset($tempat['distance']) && $tempat['distance'] !== null)
                                    <p class="font-semibold text-blue-600">📍 Jarak: {{ number_format($tempat['distance'], 2) }} km</p>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="p-6 pt-0">
                        <a href="{{ route('tempat-nugas.show', $tempat['id']) }}" class="block w-full text-center bg-blue-600 text-white py-2 rounded-md hover:bg-blue-700 transition">Lihat Detail</a>
                    </div>
                </div>
            @empty
                <div class="col-span-full text-center py-12 text-gray-500 bg-white rounded-lg shadow-sm">
                    Tidak ada tempat nugas yang buka pada jam tersebut.
                </div>
            @endforelse
        </div>

        <!-- Closed Places -->
        @if(count($closedPlaces) > 0)
            <h2 class="text-2xl font-bold text-gray-800 mb-4 text-gray-500">🔒 Tempat Nugas (Tutup)</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 opacity-75">
                @foreach($closedPlaces as $tempat)
                    <div class="bg-white rounded-lg shadow-md overflow-hidden flex flex-col justify-between border-2 border-red-100">
                        <div>
                            @if(!empty($tempat['image']))
                                <img src="{{ asset('storage/' . $tempat['image']) }}" alt="{{ $tempat['name'] }}" class="w-full h-48 object-cover grayscale">
                            @else
                                <div class="w-full h-48 bg-gray-200 flex items-center justify-center text-gray-400">Tidak ada gambar</div>
                            @endif
                            <div class="p-6">
                                <div class="flex justify-between items-start mb-2">
                                    <h3 class="text-xl font-bold text-gray-700">{{ $tempat['name'] }}</h3>
                                    <span class="bg-red-100 text-red-800 text-xs px-2.5 py-0.5 rounded font-bold">Tutup</span>
                                </div>
                                @php
                                    $cStatus = $tempat['crowd_status'] ?? ['level' => null, 'label' => 'Belum ada laporan terbaru', 'active_reports_count' => 0];
                                    $cLevel = $cStatus['level'] ?? null;
                                    $cBadgeClass = match ($cLevel) {
                                        1 => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                        2 => 'bg-amber-100 text-amber-800 border-amber-200',
                                        3 => 'bg-rose-100 text-rose-800 border-rose-200',
                                        default => 'bg-gray-100 text-gray-600 border-gray-200',
                                    };
                                    $cIcon = match ($cLevel) {
                                        1 => '🟢',
                                        2 => '🟡',
                                        3 => '🔴',
                                        default => '⚪',
                                    };
                                @endphp
                                <div class="mb-3">
                                    <span data-crowd-badge="{{ $tempat['id'] }}"
                                          data-crowd-variant="compact"
                                          class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $cBadgeClass }}">
                                        @if($cLevel)
                                            {{ $cIcon }} {{ $cStatus['label'] }} ({{ (int) $cStatus['active_reports_count'] }} laporan)
                                        @else
                                            {{ $cIcon }} Belum ada laporan terbaru
                                        @endif
                                    </span>
                                </div>
                                <p class="text-gray-500 text-sm mb-4 line-clamp-2">{{ $tempat['description'] }}</p>
                                <div class="text-xs text-gray-400 space-y-1">
                                    <p>📍 Kota: {{ $tempat['city'] }}</p>
                                    <p>🕒 Jam Buka: {{ $tempat['open_time'] ? date('H:i', strtotime($tempat['open_time'])) : '00:00' }} - {{ $tempat['close_time'] ? date('H:i', strtotime($tempat['close_time'])) : '00:00' }}</p>
                                </div>
                            </div>
                        </div>
                        <div class="p-6 pt-0">
                            <a href="{{ route('tempat-nugas.show', $tempat['id']) }}" class="block w-full text-center bg-gray-400 text-white py-2 rounded-md hover:bg-gray-500 transition">Lihat Detail</a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const defaultLat = -2.548926;
            const defaultLng = 118.014863;
            const defaultZoom = 5;

            const map = L.map('map').setView([defaultLat, defaultLng], defaultZoom);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
            }).addTo(map);

            const placeCards = document.querySelectorAll('.place-card');
            const bounds = [];

            placeCards.forEach(card => {
                const lat = parseFloat(card.dataset.lat);
                const lng = parseFloat(card.dataset.lng);
                const name = card.querySelector('h3').innerText;

                if (!isNaN(lat) && !isNaN(lng)) {
                    const marker = L.marker([lat, lng]).addTo(map);
                    marker.bindPopup(`<b>${name}</b>`);
                    bounds.push([lat, lng]);
                }
            });

            const userLat = document.getElementById('user_lat').value;
            const userLng = document.getElementById('user_lng').value;
            if (userLat && userLng) {
                L.marker([parseFloat(userLat), parseFloat(userLng)], {
                    icon: L.divIcon({
                        className: 'custom-user-marker',
                        html: '<div style="background-color: #ef4444; width: 16px; height: 16px; border-radius: 50%; border: 2px solid white; box-shadow: 0 0 5px rgba(0,0,0,0.5);"></div>',
                        iconSize: [16, 16]
                    })
                }).addTo(map).bindPopup('Lokasi Anda');
                map.setView([parseFloat(userLat), parseFloat(userLng)], 13);
            } else if (bounds.length > 0) {
                map.fitBounds(bounds, { padding: [50, 50], maxZoom: 15 });
            }

            const btnLocation = document.getElementById('btn-location');
            const locationStatus = document.getElementById('location-status');

            btnLocation.addEventListener('click', function () {
                if (!navigator.geolocation) {
                    alert('Geolocation tidak didukung oleh browser Anda.');
                    return;
                }

                locationStatus.classList.remove('hidden');
                locationStatus.innerText = 'Mendapatkan lokasi Anda...';

                navigator.geolocation.getCurrentPosition(
                    function (position) {
                        const lat = position.coords.latitude;
                        const lng = position.coords.longitude;

                        document.getElementById('user_lat').value = lat;
                        document.getElementById('user_lng').value = lng;

                        locationStatus.innerText = 'Lokasi ditemukan! Menghitung ulang rekomendasi...';

                        document.getElementById('filter-form').submit();
                    },
                    function (error) {
                        locationStatus.innerText = 'Izin lokasi ditolak atau gagal mendeteksi lokasi. Halaman tetap berfungsi normal.';
                        console.warn('Geolocation error:', error.message);
                    },
                    { timeout: 10000 }
                );
            });
        });
    </script>
</body>
</html>
