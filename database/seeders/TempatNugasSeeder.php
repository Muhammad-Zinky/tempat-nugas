<?php

namespace Database\Seeders;

use App\Models\TempatNugas;
use Illuminate\Database\Seeder;

class TempatNugasSeeder extends Seeder
{
    public function run(): void
    {
        TempatNugas::factory(5)->create();
    }
}
