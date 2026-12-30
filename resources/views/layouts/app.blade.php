<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Tempat Nugas')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="bg-gray-100 min-h-screen text-gray-900 flex flex-col">
    <nav class="bg-white shadow-sm py-4 px-6 flex justify-between items-center">
        <a href="{{ route('home') }}" class="text-xl font-bold text-blue-600">Tempat Nugas</a>
        <div class="space-x-4 flex items-center">
            <a href="{{ route('tempat-nugas.index') }}" class="text-gray-600 hover:text-blue-600 text-sm font-medium">Daftar Tempat</a>
            @auth
                <a href="{{ route('dashboard') }}" class="text-gray-600 hover:text-blue-600 text-sm font-medium">Dashboard ({{ auth()->user()->role }})</a>
                <form action="{{ route('logout') }}" method="POST" class="inline">
                    @csrf
                    <button type="submit" class="text-red-600 hover:underline text-sm font-medium">Logout</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="text-blue-600 hover:underline text-sm font-medium">Login</a>
                <a href="{{ route('register') }}" class="bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 text-sm font-medium">Register</a>
            @endauth
        </div>
    </nav>

    <main class="flex-grow">
        @yield('content')
    </main>

    <footer class="bg-white border-t py-4 text-center text-xs text-gray-500 mt-12">
        &copy; {{ date('Y') }} Tempat Nugas. All rights reserved.
    </footer>

    @stack('scripts')
</body>
</html>
