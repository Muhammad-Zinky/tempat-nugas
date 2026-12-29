<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Batas Jarak Maksimal Laporan Ramai (meter)
    |--------------------------------------------------------------------------
    | User harus berada dalam radius ini dari lokasi tempat nugas agar
    | dapat mengirim laporan status ramai.
    */
    'max_distance_meters' => (int) env('CROWD_MAX_DISTANCE_METERS', 300),

    /*
    |--------------------------------------------------------------------------
    | Masa Berlaku Laporan (menit)
    |--------------------------------------------------------------------------
    | Setelah melewati durasi ini, laporan dianggap kedaluwarsa dan tidak
    | lagi dihitung dalam status ramai terkini.
    */
    'expiration_minutes' => (int) env('CROWD_EXPIRATION_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Jeda Antar Laporan / Cooldown (menit)
    |--------------------------------------------------------------------------
    | User yang sama harus menunggu selama durasi ini sebelum dapat mengirim
    | laporan baru untuk tempat nugas yang sama.
    */
    'cooldown_minutes' => (int) env('CROWD_COOLDOWN_MINUTES', 15),
];
