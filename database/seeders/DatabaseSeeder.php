<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $adminEmail = config('admin.email');
        $adminPassword = config('admin.password');
        $adminName = config('admin.name', 'Administrator');

        if (empty($adminEmail) || empty($adminPassword)) {
            throw new \Exception('Admin email and password must be set in environment variables (ADMIN_EMAIL, ADMIN_PASSWORD). Seeder aborted.');
        }

        User::updateOrCreate(
            ['email' => $adminEmail],
            [
                'name' => $adminName,
                'password' => bcrypt($adminPassword),
                'role' => 'admin',
            ]
        );

        $this->call([
            TempatNugasSeeder::class,
        ]);
    }
}
