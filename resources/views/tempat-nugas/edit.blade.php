<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Tempat Nugas - Admin</title>
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
</head>
<body class="bg-gray-100 min-h-screen py-10">
    <div class="max-w-3xl mx-auto bg-white p-8 rounded-lg shadow-md">
        <h1 class="text-2xl font-bold mb-6 text-gray-800">Edit Tempat Nugas</h1>

        @if ($errors->any())
            <div class="mb-6 p-4 bg-red-100 text-red-700 rounded-md text-sm">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>- {{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('tempat-nugas.update', $tempatNugas->id) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <div class="mb-4">
                <label class="block text-gray-700 font-bold mb-2">Nama Tempat</label>
                <input type="text" name="name" value="{{ old('name', $tempatNugas->name) }}" required
                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
            </div>

            <div class="mb-4">
                <label class="block text-gray-700 font-bold mb-2">Kota</label>
                <input type="text" name="city" value="{{ old('city', $tempatNugas->city) }}" required
                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
            </div>

            <div class="mb-4">
                <label class="block text-gray-700 font-bold mb-2">Alamat Lengkap</label>
                <textarea name="address" rows="2" required
                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">{{ old('address', $tempatNugas->address) }}</textarea>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-gray-700 font-bold mb-2">Latitude (Wajib, -90 s/d 90)</label>
                    <input type="number" step="any" name="latitude" value="{{ old('latitude', $tempatNugas->latitude) }}" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-gray-700 font-bold mb-2">Longitude (Wajib, -180 s/d 180)</label>
                    <input type="number" step="any" name="longitude" value="{{ old('longitude', $tempatNugas->longitude) }}" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div class="mb-4">
                <label class="block text-gray-700 font-bold mb-2">Deskripsi</label>
                <textarea name="description" rows="4" required
                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">{{ old('description', $tempatNugas->description) }}</textarea>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-gray-700 font-bold mb-2">Jam Buka</label>
                    <input type="time" name="open_time" value="{{ old('open_time', $tempatNugas->open_time ? date('H:i', strtotime($tempatNugas->open_time)) : '') }}"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-gray-700 font-bold mb-2">Jam Tutup (Bisa lewat tengah malam)</label>
                    <input type="time" name="close_time" value="{{ old('close_time', $tempatNugas->close_time ? date('H:i', strtotime($tempatNugas->close_time)) : '') }}"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-gray-700 font-bold mb-2">Kecepatan WiFi (Mbps)</label>
                    <input type="number" step="0.1" name="wifi_speed" value="{{ old('wifi_speed', $tempatNugas->wifi_speed) }}"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-gray-700 font-bold mb-2">Harga Termurah (Rp)</label>
                    <input type="number" name="harga_min" value="{{ old('harga_min', $tempatNugas->harga_min) }}"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-gray-700 font-bold mb-2">Colokan Listrik</label>
                    <select name="power_outlets" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                        <option value="1" {{ old('power_outlets', $tempatNugas->power_outlets) == 1 ? 'selected' : '' }}>1 - Sedikit</option>
                        <option value="2" {{ old('power_outlets', $tempatNugas->power_outlets) == 2 ? 'selected' : '' }}>2 - Cukup</option>
                        <option value="3" {{ old('power_outlets', $tempatNugas->power_outlets) == 3 ? 'selected' : '' }}>3 - Banyak</option>
                    </select>
                </div>
                <div>
                    <label class="block text-gray-700 font-bold mb-2">Tingkat Kebisingan</label>
                    <select name="noise_level" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                        <option value="1" {{ old('noise_level', $tempatNugas->noise_level) == 1 ? 'selected' : '' }}>1 - Tenang</option>
                        <option value="2" {{ old('noise_level', $tempatNugas->noise_level) == 2 ? 'selected' : '' }}>2 - Sedang</option>
                        <option value="3" {{ old('noise_level', $tempatNugas->noise_level) == 3 ? 'selected' : '' }}>3 - Bising</option>
                    </select>
                </div>
            </div>

            <div class="mb-6">
                <label class="block text-gray-700 font-bold mb-2">Ganti Gambar (Opsional, Maks 2MB)</label>
                @if($tempatNugas->image)
                    <div class="mb-2">
                        <img src="{{ asset('storage/' . $tempatNugas->image) }}" alt="Preview" class="w-32 h-20 object-cover rounded">
                    </div>
                @endif
                <input type="file" name="image" accept="image/jpeg,image/png,image/jpg,image/webp"
                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
            </div>

            <div class="flex justify-between items-center">
                <a href="{{ route('tempat-nugas.show', $tempatNugas->id) }}" class="text-gray-600 hover:underline">Batal</a>
                <button type="submit" class="bg-blue-600 text-white font-bold py-2 px-6 rounded-md hover:bg-blue-700">Perbarui Tempat</button>
            </div>
        </form>
    </div>
</body>
</html>
