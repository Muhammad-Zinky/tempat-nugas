<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Tempat Nugas</title>
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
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
        <div class="flex flex-col md:flex-row justify-between items-center mb-8 gap-4">
            <h1 class="text-3xl font-bold text-gray-800">Rekomendasi Tempat Nugas</h1>
            
            <div class="flex gap-4 w-full md:w-auto">
                <form action="{{ route('tempat-nugas.index') }}" method="GET" class="flex gap-2 w-full md:w-auto">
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

        @if(session('success'))
            <div class="mb-6 p-4 bg-green-100 text-green-700 rounded-md">
                {{ session('success') }}
            </div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            @forelse($tempatNugasList as $tempat)
                <div class="bg-white rounded-lg shadow-md overflow-hidden flex flex-col justify-between">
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
                                <p>🕒 Jam Buka: {{ $tempat->open_time ? date('H:i', strtotime($tempat->open_time)) : '00:00' }} - {{ $tempat->close_time ? date('H:i', strtotime($tempat->close_time)) : '00:00' }}</p>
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
</body>
</html>
