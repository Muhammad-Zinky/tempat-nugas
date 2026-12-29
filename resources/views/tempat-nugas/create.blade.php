@extends('layouts.app')

@section('title', 'Tambah Tempat Nugas - Admin')

@push('styles')
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        #picker-map { height: 350px; width: 100%; border-radius: 0.5rem; }
    </style>
@endpush

@section('content')
    <div class="py-10 px-4">
        <div class="max-w-3xl mx-auto bg-white p-8 rounded-lg shadow-md">
            <h1 class="text-2xl font-bold mb-6 text-gray-800">Tambah Tempat Nugas Baru</h1>

            @if ($errors->any())
                <div class="mb-6 p-4 bg-red-100 text-red-700 rounded-md text-sm">
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>- {{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('tempat-nugas.store') }}" method="POST" enctype="multipart/form-data">
                @csrf

                <div class="mb-4">
                    <label class="block text-gray-700 font-bold mb-2">Nama Tempat</label>
                    <input type="text" name="name" value="{{ old('name') }}" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>

                <div class="mb-4">
                    <label class="block text-gray-700 font-bold mb-2">Kota</label>
                    <input type="text" name="city" value="{{ old('city') }}" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>

                <div class="mb-4">
                    <label class="block text-gray-700 font-bold mb-2">Alamat Lengkap</label>
                    <textarea name="address" rows="2" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">{{ old('address') }}</textarea>
                </div>

                <!-- Map Picker -->
                <div class="mb-4">
                    <label class="block text-gray-700 font-bold mb-2">Pilih Lokasi di Peta (Klik pada peta untuk mengisi Lat & Lng)</label>
                    <div id="picker-map" class="mb-2 border border-gray-300"></div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-gray-700 font-bold mb-2">Latitude (Wajib, -90 s/d 90)</label>
                        <input type="number" step="any" id="latitude" name="latitude" value="{{ old('latitude') }}" required
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-gray-700 font-bold mb-2">Longitude (Wajib, -180 s/d 180)</label>
                        <input type="number" step="any" id="longitude" name="longitude" value="{{ old('longitude') }}" required
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-gray-700 font-bold mb-2">Deskripsi</label>
                    <textarea name="description" rows="4" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">{{ old('description') }}</textarea>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-gray-700 font-bold mb-2">Jam Buka</label>
                        <input type="time" name="open_time" value="{{ old('open_time') }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-gray-700 font-bold mb-2">Jam Tutup (Bisa lewat tengah malam)</label>
                        <input type="time" name="close_time" value="{{ old('close_time') }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-gray-700 font-bold mb-2">Kecepatan WiFi (Mbps)</label>
                        <input type="number" step="0.1" name="wifi_speed" value="{{ old('wifi_speed') }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-gray-700 font-bold mb-2">Harga Termurah (Rp)</label>
                        <input type="number" name="harga_min" value="{{ old('harga_min') }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-gray-700 font-bold mb-2">Colokan Listrik</label>
                        <select name="power_outlets" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                            <option value="1" {{ old('power_outlets') == 1 ? 'selected' : '' }}>1 - Sedikit</option>
                            <option value="2" {{ old('power_outlets') == 2 ? 'selected' : '' }}>2 - Cukup</option>
                            <option value="3" {{ old('power_outlets') == 3 ? 'selected' : '' }}>3 - Banyak</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-gray-700 font-bold mb-2">Tingkat Kebisingan</label>
                        <select name="noise_level" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                            <option value="1" {{ old('noise_level') == 1 ? 'selected' : '' }}>1 - Tenang</option>
                            <option value="2" {{ old('noise_level') == 2 ? 'selected' : '' }}>2 - Sedang</option>
                            <option value="3" {{ old('noise_level') == 3 ? 'selected' : '' }}>3 - Bising</option>
                        </select>
                    </div>
                </div>

                <div class="mb-6">
                    <label class="block text-gray-700 font-bold mb-2">Gambar Tempat (Maks 2MB, JPG/PNG/WEBP)</label>
                    <input type="file" name="image" accept="image/jpeg,image/png,image/jpg,image/webp"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>

                <div class="flex justify-between items-center">
                    <a href="{{ route('tempat-nugas.index') }}" class="text-gray-600 hover:underline">Batal</a>
                    <button type="submit" class="bg-blue-600 text-white font-bold py-2 px-6 rounded-md hover:bg-blue-700">Simpan Tempat</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const defaultLat = -6.2088;
            const defaultLng = 106.8456;

            const map = L.map('picker-map').setView([defaultLat, defaultLng], 12);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
            }).addTo(map);

            let marker = null;
            const latInput = document.getElementById('latitude');
            const lngInput = document.getElementById('longitude');

            if (latInput.value && lngInput.value) {
                const lat = parseFloat(latInput.value);
                const lng = parseFloat(lngInput.value);
                marker = L.marker([lat, lng]).addTo(map);
                map.setView([lat, lng], 15);
            }

            map.on('click', function(e) {
                const lat = e.latlng.lat.toFixed(7);
                const lng = e.latlng.lng.toFixed(7);

                latInput.value = lat;
                lngInput.value = lng;

                if (marker) {
                    marker.setLatLng([lat, lng]);
                } else {
                    marker = L.marker([lat, lng]).addTo(map);
                }
            });
        });
    </script>
@endpush
