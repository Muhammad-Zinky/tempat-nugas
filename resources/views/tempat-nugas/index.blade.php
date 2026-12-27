<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Tempat Nugas - Peta</title>
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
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

    <div class="max-w-7xl mx-auto px-4 py-8">
        <div class="flex flex-col md:flex-row justify-between items-center mb-6 gap-4">
            <h1 class="text-3xl font-bold text-gray-800">Peta & Daftar Tempat Nugas</h1>
            
            <div class="flex flex-wrap gap-2 w-full md:w-auto items-center">
                <button id="btn-location" class="bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 text-sm font-semibold flex items-center gap-2">
                    📍 Lokasi Saya
                </button>

                <form action="{{ route('tempat-nugas.index') }}" method="GET" class="flex gap-2">
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama, kota..."
                        class="px-4 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 w-full md:w-64">
                    <button type="submit" class="bg-gray-800 text-white px-4 py-2 rounded-md hover:bg-gray-700">Cari</button>
                </form>

                @auth
                    @if(auth()->user()->role === 'admin')
                        <a href="{{ route('tempat-nugas.create') }}" class="bg-green-600 text-white px-4 py-2 rounded-md hover:bg-green-700 whitespace-nowrap">+ Tambah Tempat</a>
                    @endif
                @endauth
            </div>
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

        <div id="places-grid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            @forelse($tempatNugasList as $tempat)
                <div class="place-card bg-white rounded-lg shadow-md overflow-hidden flex flex-col justify-between"
                     data-id="{{ $tempat->id }}"
                     data-lat="{{ $tempat->latitude }}"
                     data-lng="{{ $tempat->longitude }}">
                    <div>
                        @if($tempat->image)
                            <img src="{{ asset('storage/' . $tempat->image) }}" alt="{{ $tempat->name }}" class="w-full h-48 object-cover">
                        @else
                            <div class="w-full h-48 bg-gray-200 flex items-center justify-center text-gray-400">Tidak ada gambar</div>
                        @endif
                        <div class="p-6">
                            <div class="flex justify-between items-start mb-2">
                                <h2 class="text-xl font-bold text-gray-800">{{ $tempat->name }}</h2>
                                <span class="bg-blue-100 text-blue-800 text-xs px-2.5 py-0.5 rounded">{{ $tempat->city }}</span>
                            </div>
                            <p class="text-gray-600 text-sm mb-4 line-clamp-2">{{ $tempat->description }}</p>
                            <div class="text-xs text-gray-500 space-y-1">
                                <p>📶 WiFi: {{ $tempat->wifi_speed ? $tempat->wifi_speed . ' Mbps' : 'Tidak ada info' }}</p>
                                <p>☕ Harga Mulai: {{ $tempat->harga_min ? 'Rp ' . number_format($tempat->harga_min, 0, ',', '.') : 'Tidak ada info' }}</p>
                                <p class="distance-text font-semibold text-blue-600 hidden"></p>
                            </div>
                        </div>
                    </div>
                    <div class="p-6 pt-0">
                        <a href="{{ route('tempat-nugas.show', $tempat->id) }}" class="block w-full text-center bg-blue-600 text-white py-2 rounded-md hover:bg-blue-700 transition">Lihat Detail</a>
                    </div>
                </div>
            @empty
                <div class="col-span-full text-center py-12 text-gray-500">
                    Belum ada tempat nugas yang ditemukan.
                </div>
            @endforelse
        </div>

        <div class="mt-8">
            {{ $tempatNugasList->links() }}
        </div>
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

            const markers = {};
            const placeCards = document.querySelectorAll('.place-card');
            const bounds = [];

            placeCards.forEach(card => {
                const id = card.dataset.id;
                const lat = parseFloat(card.dataset.lat);
                const lng = parseFloat(card.dataset.lng);
                const name = card.querySelector('h2').innerText;

                if (!isNaN(lat) && !isNaN(lng)) {
                    const marker = L.marker([lat, lng]).addTo(map);
                    marker.bindPopup(`<b>${name}</b><br><a href="/tempat-nugas/${id}" class="text-blue-600 underline">Lihat Detail</a>`);
                    markers[id] = marker;
                    bounds.push([lat, lng]);
                }
            });

            if (bounds.length > 0) {
                map.fitBounds(bounds, { padding: [50, 50], maxZoom: 15 });
            }

            const btnLocation = document.getElementById('btn-location');
            const locationStatus = document.getElementById('location-status');
            let userMarker = null;

            btnLocation.addEventListener('click', function () {
                if (!navigator.geolocation) {
                    alert('Geolocation tidak didukung oleh browser Anda.');
                    return;
                }

                locationStatus.classList.remove('hidden');
                locationStatus.innerText = 'Mendapatkan lokasi Anda...';

                navigator.geolocation.getCurrentPosition(
                    function (position) {
                        const userLat = position.coords.latitude;
                        const userLng = position.coords.longitude;

                        locationStatus.innerText = 'Lokasi ditemukan! Mengurutkan tempat terdekat...';

                        if (userMarker) {
                            userMarker.setLatLng([userLat, userLng]);
                        } else {
                            userMarker = L.marker([userLat, userLng], {
                                icon: L.divIcon({
                                    className: 'custom-user-marker',
                                    html: '<div style="background-color: #ef4444; width: 16px; height: 16px; border-radius: 50%; border: 2px solid white; box-shadow: 0 0 5px rgba(0,0,0,0.5);"></div>',
                                    iconSize: [16, 16]
                                })
                            }).addTo(map).bindPopup('Lokasi Anda');
                        }

                        map.setView([userLat, userLng], 13);

                        const grid = document.getElementById('places-grid');
                        const cardsArray = Array.from(placeCards);

                        cardsArray.forEach(card => {
                            const lat = parseFloat(card.dataset.lat);
                            const lng = parseFloat(card.dataset.lng);
                            const distance = calculateDistance(userLat, userLng, lat, lng);
                            card.dataset.distance = distance;

                            const distanceText = card.querySelector('.distance-text');
                            distanceText.classList.remove('hidden');
                            distanceText.innerText = `📍 Jarak: ${distance.toFixed(2)} km`;
                        });

                        cardsArray.sort((a, b) => parseFloat(a.dataset.distance) - parseFloat(b.dataset.distance));

                        cardsArray.forEach(card => grid.appendChild(card));
                    },
                    function (error) {
                        locationStatus.innerText = 'Izin lokasi ditolak atau gagal mendeteksi lokasi. Halaman tetap berfungsi normal.';
                        console.warn('Geolocation error:', error.message);
                    },
                    { timeout: 10000 }
                );
            });

            function calculateDistance(lat1, lon1, lat2, lon2) {
                const R = 6371; // Radius of earth in km
                const dLat = deg2rad(lat2 - lat1);
                const dLon = deg2rad(lon2 - lon1);
                const a =
                    Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                    Math.cos(deg2rad(lat1)) * Math.cos(deg2rad(lat2)) *
                    Math.sin(dLon / 2) * Math.sin(dLon / 2)
                ;
                const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
                return R * c;
            }

            function deg2rad(deg) {
                return deg * (Math.PI / 180);
            }
        });
    </script>
</body>
</html>
