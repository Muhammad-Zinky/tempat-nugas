<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CrowdReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\TempatNugasController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

// Guest routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit')->middleware('throttle:5,1');
    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.submit')->middleware('throttle:5,1');
});

// Authenticated routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');

    // Admin Tempat Nugas CRUD routes (Server-side check inside controller)
    // Note: Static routes MUST be defined before wildcard {id} routes
    Route::get('/tempat-nugas/create', [TempatNugasController::class, 'create'])->name('tempat-nugas.create');
    Route::post('/tempat-nugas', [TempatNugasController::class, 'store'])->name('tempat-nugas.store');
    Route::get('/tempat-nugas/{id}/edit', [TempatNugasController::class, 'edit'])->name('tempat-nugas.edit')->whereNumber('id');
    Route::put('/tempat-nugas/{id}', [TempatNugasController::class, 'update'])->name('tempat-nugas.update')->whereNumber('id');
    Route::delete('/tempat-nugas/{id}', [TempatNugasController::class, 'destroy'])->name('tempat-nugas.destroy')->whereNumber('id');

    // Review routes
    Route::post('/tempat-nugas/{id}/reviews', [ReviewController::class, 'store'])->name('reviews.store')->whereNumber('id');
    Route::delete('/reviews/{id}', [ReviewController::class, 'destroy'])->name('reviews.destroy')->whereNumber('id');

    // Crowd report route
    Route::post('/tempat-nugas/{id}/crowd-reports', [CrowdReportController::class, 'store'])
        ->name('crowd-reports.store')
        ->whereNumber('id')
        ->middleware('throttle:10,15');
});

// Public Tempat Nugas routes
Route::get('/tempat-nugas', [TempatNugasController::class, 'index'])->name('tempat-nugas.index');
Route::get('/tempat-nugas/crowd-statuses', [CrowdReportController::class, 'statuses'])->name('crowd-reports.statuses');
Route::get('/tempat-nugas/{id}', [TempatNugasController::class, 'show'])->name('tempat-nugas.show')->whereNumber('id');
Route::get('/tempat-nugas/{id}/crowd-status', [CrowdReportController::class, 'status'])->name('crowd-reports.status')->whereNumber('id');
