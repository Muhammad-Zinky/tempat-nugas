<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\TempatNugas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_submit_review(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create(['user_id' => $user->id]);

        $response = $this->post(route('reviews.store', $tempat->id), [
            'rating' => 5,
            'comment' => 'Tempatnya bagus.',
        ]);

        $response->assertRedirect(route('login'));
        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_authenticated_user_can_submit_review(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('reviews.store', $tempat->id), [
            'rating' => 4,
            'comment' => 'Sangat nyaman untuk nugas.',
        ]);

        $response->assertRedirect(route('tempat-nugas.show', $tempat->id));
        $this->assertDatabaseHas('reviews', [
            'user_id' => $user->id,
            'tempat_nugas_id' => $tempat->id,
            'rating' => 4,
            'comment' => 'Sangat nyaman untuk nugas.',
        ]);
    }

    public function test_user_cannot_submit_duplicate_review_for_same_place(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create(['user_id' => $user->id]);

        // First review
        Review::create([
            'user_id' => $user->id,
            'tempat_nugas_id' => $tempat->id,
            'rating' => 5,
            'comment' => 'Pertama.',
        ]);

        // Second review attempt
        $response = $this->actingAs($user)->post(route('reviews.store', $tempat->id), [
            'rating' => 3,
            'comment' => 'Kedua.',
        ]);

        $response->assertSessionHasErrors('review');
        $this->assertDatabaseCount('reviews', 1);
    }

    public function test_user_id_is_taken_from_session_not_form(): void
    {
        $user1 = User::factory()->create(['role' => 'user']);
        $user2 = User::factory()->create(['role' => 'user']);
        $tempat = TempatNugas::factory()->create(['user_id' => $user1->id]);

        // User 1 acts, but tries to inject user_id of User 2 in request (though not validated, controller uses auth()->id())
        $response = $this->actingAs($user1)->post(route('reviews.store', $tempat->id), [
            'rating' => 5,
            'comment' => 'Review user 1.',
            'user_id' => $user2->id,
        ]);

        $response->assertRedirect(route('tempat-nugas.show', $tempat->id));
        $this->assertDatabaseHas('reviews', [
            'user_id' => $user1->id, // Must be user1 from session
            'tempat_nugas_id' => $tempat->id,
        ]);
    }

    public function test_user_can_delete_own_review_and_admin_can_delete_any_review(): void
    {
        $user1 = User::factory()->create(['role' => 'user']);
        $user2 = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);
        $tempat = TempatNugas::factory()->create(['user_id' => $user1->id]);

        $review = Review::create([
            'user_id' => $user1->id,
            'tempat_nugas_id' => $tempat->id,
            'rating' => 5,
            'comment' => 'Bagus.',
        ]);

        // User 2 (other regular user) tries to delete user 1's review -> should fail with 403
        $response = $this->actingAs($user2)->delete(route('reviews.destroy', $review->id));
        $response->assertStatus(403);
        $this->assertDatabaseCount('reviews', 1);

        // User 1 (owner) deletes own review -> should succeed
        $response = $this->actingAs($user1)->delete(route('reviews.destroy', $review->id));
        $response->assertRedirect();
        $this->assertDatabaseCount('reviews', 0);

        // Recreate review for admin test
        $review2 = Review::create([
            'user_id' => $user1->id,
            'tempat_nugas_id' => $tempat->id,
            'rating' => 4,
            'comment' => 'Cukup bagus.',
        ]);

        // Admin deletes user 1's review -> should succeed
        $response = $this->actingAs($admin)->delete(route('reviews.destroy', $review2->id));
        $response->assertRedirect();
        $this->assertDatabaseCount('reviews', 0);
    }
}
