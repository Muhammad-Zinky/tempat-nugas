<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Konfigurasi Google Gemini API (AI Studio)
    |--------------------------------------------------------------------------
    */
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (float) env('GEMINI_TIMEOUT', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pengaturan Ringkasan Review AI
    |--------------------------------------------------------------------------
    */
    'review_summary' => [
        'min_reviews' => (int) env('REVIEW_SUMMARY_MIN_REVIEWS', 3),
        'max_reviews_sent' => 30,
        'max_comment_length' => 500,
        'retry_tries' => 3,
        'retry_backoff_seconds' => [10, 30, 60],
    ],
];
