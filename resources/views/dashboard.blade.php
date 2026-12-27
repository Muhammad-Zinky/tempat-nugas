<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Tempat Nugas</title>
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
</head>
<body class="bg-gray-100 min-h-screen flex flex-col items-center justify-center">
    <div class="bg-white p-8 rounded-lg shadow-md w-full max-w-lg text-center">
        <h1 class="text-2xl font-bold mb-4 text-gray-800">Selamat Datang, {{ auth()->user()->name }}!</h1>
        <p class="text-gray-600 mb-2">Email: <strong>{{ auth()->user()->email }}</strong></p>
        <p class="text-gray-600 mb-6">Role: <span class="px-2 py-1 bg-blue-100 text-blue-800 rounded font-semibold text-sm">{{ auth()->user()->role }}</span></p>

        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit" class="bg-red-600 text-white font-bold py-2 px-4 rounded-md hover:bg-red-700 transition duration-200">
                Logout
            </button>
        </form>
    </div>
</body>
</html>
