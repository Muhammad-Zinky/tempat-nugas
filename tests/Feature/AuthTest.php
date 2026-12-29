<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_always_assigns_user_role(): void
    {
        $response = $this->post(route('register.submit'), [
            'name' => 'Mahasiswa Baru',
            'email' => 'mahasiswa@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin', // Mencoba menyisipkan role admin lewat request
        ]);

        $response->assertRedirect(route('home'));

        $this->assertDatabaseHas('users', [
            'email' => 'mahasiswa@example.com',
            'role' => 'user',
        ]);

        $this->assertAuthenticated();
        $this->assertSame('user', auth()->user()->role);
    }

    public function test_login_is_throttled_after_five_attempts(): void
    {
        User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->from(route('login'))->post(route('login.submit'), [
                'email' => 'user@example.com',
                'password' => 'password-salah',
            ]);

            $response->assertRedirect(route('login'));
            $response->assertSessionHasErrors('email');
        }

        // Percobaan ke-6 harus ditolak oleh middleware throttle:5,1
        $throttledResponse = $this->post(route('login.submit'), [
            'email' => 'user@example.com',
            'password' => 'password-salah',
        ]);

        $throttledResponse->assertStatus(429);
    }
}
