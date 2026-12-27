<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $tempatNugas->name }} - Tempat Nugas</title>
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
</head>
<body class="bg-gray-100 min-h-screen">
    <nav class="bg-white shadow-sm py-4 px-6 flex justify-between items-center">
        <a href="{{ route('tempat-nugas.index') }}" class="text-xl font-bold text-blue-600">← Kembali ke Daftar</a>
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
    </nav>

    <div class="max-w-4xl mx-auto px-4 py-8">
        @if(session('success'))
            <div class="mb-6 p-4 bg-green-100 text-green-700 rounded-md">
                {{ session('success') }}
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
                    <h1 class="text-3xl font-bold text-gray-800">{{ $tempatNugas->name }}</h1>
                    <span class="bg-blue-100 text-blue-800 px-3 py-1 rounded-full text-sm font-semibold">{{ $tempatNugas->city }}</span>
                </div>

                <p class="text-gray-700 mb-6 leading-relaxed">{{ $tempatNugas->description }}</p>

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
            </div>
        </div>
    </div>
</body>
</html>
