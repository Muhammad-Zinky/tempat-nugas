@extends('layouts.app')

@section('title', 'Dashboard - Tempat Nugas')

@section('content')
<div class="flex items-center justify-center min-h-[75vh] px-4 py-8">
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
</div>
@endsection
