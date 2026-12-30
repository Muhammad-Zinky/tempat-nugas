<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Mesin Perhitungan Skor Rekomendasi
    |--------------------------------------------------------------------------
    | Pilihan driver: "php" (lokal RecommendationService) atau "rust" (service
    | HTTP Axum). Jika "rust" dipilih namun gagal dihubungi atau balasannya
    | tidak valid, aplikasi otomatis fallback ke "php".
    */
    'driver' => env('SCORING_DRIVER', 'php'),

    /*
    |--------------------------------------------------------------------------
    | URL Service Scoring Rust (Axum)
    |--------------------------------------------------------------------------
    */
    'rust_url' => env('SCORING_RUST_URL', 'http://127.0.0.1:8081'),

    /*
    |--------------------------------------------------------------------------
    | Batas Waktu Tunggu HTTP ke Rust (detik)
    |--------------------------------------------------------------------------
    */
    'timeout' => (float) env('SCORING_RUST_TIMEOUT', 2),
];
