<?php

namespace Database\Factories;

use App\Models\TempatNugas;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TempatNugasFactory extends Factory
{
    protected $model = TempatNugas::class;

    public function definition(): array
    {
        $name = '[Dummy] ' . $this->faker->company . ' Cafe';
        return [
            'user_id' => User::where('role', 'admin')->first()?->id ?? User::factory(),
            'name' => $name,
            'slug' => Str::slug($name) . '-' . uniqid(),
            'description' => 'Ini adalah deskripsi dummy tempat nugas yang nyaman untuk mengerjakan tugas dan skripsi.',
            'address' => $this->faker->address,
            'city' => $this->faker->city,
            'latitude' => $this->faker->latitude(-8.5, -6.0), // Around Indonesia latitudes
            'longitude' => $this->faker->longitude(106.0, 115.0), // Around Indonesia longitudes
            'open_time' => '08:00:00',
            'close_time' => '22:00:00',
            'wifi_speed' => $this->faker->randomFloat(2, 10, 100),
            'harga_min' => $this->faker->numberBetween(15000, 35000),
            'power_outlets' => $this->faker->numberBetween(1, 3),
            'noise_level' => $this->faker->numberBetween(1, 3),
            'image' => null,
        ];
    }
}
