<?php

namespace Tests\Feature;

use App\Models\TempatNugas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TempatNugasTest extends TestCase
{
    use RefreshDatabase;

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Kopi Nugas Selatan',
            'description' => 'Tempat nyaman dengan banyak colokan dan wifi kencang.',
            'address' => 'Jl. Kampus No. 10',
            'city' => 'Bandung',
            'latitude' => -6.914744,
            'longitude' => 107.609810,
            'open_time' => '08:00',
            'close_time' => '22:00',
            'wifi_speed' => 50,
            'harga_min' => 20000,
            'power_outlets' => 3,
            'noise_level' => 1,
        ], $overrides);
    }

    public function test_guest_cannot_create_edit_update_or_delete_tempat_nugas(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tempat = TempatNugas::factory()->create(['user_id' => $admin->id]);

        // Create form
        $this->get(route('tempat-nugas.create'))
            ->assertRedirect(route('login'));

        // Store
        $this->post(route('tempat-nugas.store'), $this->validPayload())
            ->assertRedirect(route('login'));
        $this->assertDatabaseCount('tempat_nugas', 1);

        // Edit form
        $this->get(route('tempat-nugas.edit', $tempat->id))
            ->assertRedirect(route('login'));

        // Update
        $this->put(route('tempat-nugas.update', $tempat->id), $this->validPayload(['name' => 'Diubah Tamu']))
            ->assertRedirect(route('login'));
        $this->assertDatabaseHas('tempat_nugas', [
            'id' => $tempat->id,
            'name' => $tempat->name,
        ]);

        // Delete
        $this->delete(route('tempat-nugas.destroy', $tempat->id))
            ->assertRedirect(route('login'));
        $this->assertDatabaseHas('tempat_nugas', ['id' => $tempat->id]);
    }

    public function test_regular_user_cannot_create_edit_update_or_delete_tempat_nugas(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create(['user_id' => $admin->id]);

        // Create form
        $this->actingAs($user)
            ->get(route('tempat-nugas.create'))
            ->assertStatus(403);

        // Store
        $this->actingAs($user)
            ->post(route('tempat-nugas.store'), $this->validPayload())
            ->assertStatus(403);
        $this->assertDatabaseCount('tempat_nugas', 1);

        // Edit form
        $this->actingAs($user)
            ->get(route('tempat-nugas.edit', $tempat->id))
            ->assertStatus(403);

        // Update
        $this->actingAs($user)
            ->put(route('tempat-nugas.update', $tempat->id), $this->validPayload(['name' => 'Diubah User Biasa']))
            ->assertStatus(403);
        $this->assertDatabaseHas('tempat_nugas', [
            'id' => $tempat->id,
            'name' => $tempat->name,
        ]);

        // Delete
        $this->actingAs($user)
            ->delete(route('tempat-nugas.destroy', $tempat->id))
            ->assertStatus(403);
        $this->assertDatabaseHas('tempat_nugas', ['id' => $tempat->id]);
    }

    public function test_admin_can_create_edit_update_and_delete_tempat_nugas(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // Create form
        $this->actingAs($admin)
            ->get(route('tempat-nugas.create'))
            ->assertStatus(200);

        // Store
        $this->actingAs($admin)
            ->post(route('tempat-nugas.store'), $this->validPayload())
            ->assertRedirect(route('tempat-nugas.index'));

        $this->assertDatabaseHas('tempat_nugas', [
            'name' => 'Kopi Nugas Selatan',
            'city' => 'Bandung',
            'user_id' => $admin->id,
        ]);

        $tempat = TempatNugas::where('name', 'Kopi Nugas Selatan')->firstOrFail();

        // Edit form
        $this->actingAs($admin)
            ->get(route('tempat-nugas.edit', $tempat->id))
            ->assertStatus(200);

        // Update
        $this->actingAs($admin)
            ->put(route('tempat-nugas.update', $tempat->id), $this->validPayload([
                'name' => 'Kopi Nugas Selatan Updated',
                'city' => 'Yogyakarta',
            ]))
            ->assertRedirect(route('tempat-nugas.show', $tempat->id));

        $this->assertDatabaseHas('tempat_nugas', [
            'id' => $tempat->id,
            'name' => 'Kopi Nugas Selatan Updated',
            'city' => 'Yogyakarta',
        ]);

        // Delete
        $this->actingAs($admin)
            ->delete(route('tempat-nugas.destroy', $tempat->id))
            ->assertRedirect(route('tempat-nugas.index'));

        $this->assertDatabaseMissing('tempat_nugas', [
            'id' => $tempat->id,
        ]);
    }
}
