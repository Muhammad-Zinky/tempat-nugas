<?php

namespace Tests\Feature;

use App\Exceptions\ReviewSummaryRetryableException;
use App\Jobs\GenerateReviewSummaryJob;
use App\Models\Review;
use App\Models\TempatNugas;
use App\Models\User;
use App\Services\ReviewSummaryService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ReviewSummaryTest extends TestCase
{
    use RefreshDatabase;

    private function seedReviews(TempatNugas $tempat, int $count): array
    {
        $created = [];
        for ($i = 1; $i <= $count; $i++) {
            $user = User::factory()->create([
                'name' => "RahasiaUser{$i}",
                'email' => "rahasia{$i}@campus.ac.id",
                'role' => 'user',
            ]);

            $created[] = Review::create([
                'user_id' => $user->id,
                'tempat_nugas_id' => $tempat->id,
                'rating' => ($i % 2 === 0) ? 4 : 5,
                'comment' => "Ulasan ke-{$i}: WiFi kencang dan colokan banyak.",
            ]);
        }

        return $created;
    }

    private function geminiSuccessPayload(string $summaryText, bool $withThoughtPart = false): array
    {
        $parts = [];
        if ($withThoughtPart) {
            $parts[] = [
                'thought' => true,
                'text' => 'Mari analisis ketiga ulasan terlebih dahulu...',
            ];
        }
        $parts[] = [
            'text' => $summaryText,
        ];

        return [
            'candidates' => [
                [
                    'content' => [
                        'role' => 'model',
                        'parts' => $parts,
                    ],
                    'finishReason' => 'STOP',
                ],
            ],
        ];
    }

    public function test_opening_show_page_never_calls_gemini_api(): void
    {
        config(['ai.gemini.api_key' => 'dummy-test-key']);
        Http::fake();

        $tempat = TempatNugas::factory()->create([
            'review_summary' => 'Tempat tenang dengan WiFi cepat dan banyak colokan.',
            'review_summary_updated_at' => now(),
        ]);
        $this->seedReviews($tempat, 3);

        $this->get(route('tempat-nugas.show', $tempat->id))
            ->assertStatus(200)
            ->assertSee('Tempat tenang dengan WiFi cepat dan banyak colokan.');

        Http::assertNothingSent();
    }

    public function test_job_implements_unique_until_processing_and_triggers_only_at_minimum_three_reviews(): void
    {
        Queue::fake();

        $tempat = TempatNugas::factory()->create();
        $users = User::factory()->count(3)->create(['role' => 'user']);

        // Review ke-1 dan ke-2 belum memicu job
        $this->actingAs($users[0])->post(route('reviews.store', $tempat->id), [
            'rating' => 5,
            'comment' => 'Komentar satu',
        ])->assertRedirect();

        $this->actingAs($users[1])->post(route('reviews.store', $tempat->id), [
            'rating' => 4,
            'comment' => 'Komentar dua',
        ])->assertRedirect();

        Queue::assertNothingPushed();

        // Review ke-3 memicu GenerateReviewSummaryJob
        $this->actingAs($users[2])->post(route('reviews.store', $tempat->id), [
            'rating' => 5,
            'comment' => 'Komentar tiga',
        ])->assertRedirect();

        Queue::assertPushed(GenerateReviewSummaryJob::class, function (GenerateReviewSummaryJob $job) use ($tempat) {
            $this->assertInstanceOf(ShouldBeUniqueUntilProcessing::class, $job);
            $this->assertSame(3, $job->tries);
            $this->assertCount(3, $job->backoff());

            return $job->tempatNugasId === $tempat->id;
        });
    }

    public function test_gemini_request_uses_configured_model_strips_user_data_and_skips_unchanged_reviews(): void
    {
        config([
            'ai.gemini.api_key' => 'test-gemini-key',
            'ai.gemini.model' => 'gemini-3.5-flash-lite',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response(
                $this->geminiSuccessPayload('Pengunjung menyukai WiFi kencang dan colokan melimpah.', withThoughtPart: true),
                200
            ),
        ]);

        $tempat = TempatNugas::factory()->create();
        $this->seedReviews($tempat, 3);

        $service = new ReviewSummaryService();
        $service->refreshSummary($tempat);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $rawBody = $request->body();

            // Pastikan endpoint, header API key, dan systemInstruction anti-injection dipakai
            $hasHeader = $request->hasHeader('x-goog-api-key', 'test-gemini-key');
            $hasSystemInstruction = str_contains(
                (string) data_get($request->data(), 'systemInstruction.parts.0.text'),
                'DATA MENTAH'
            );

            // Pastikan TIDAK ADA nama user, email, atau user_id di dalam payload
            $noUserName = ! str_contains($rawBody, 'RahasiaUser');
            $noUserEmail = ! str_contains($rawBody, 'campus.ac.id');
            $noUserIdKey = ! str_contains($rawBody, 'user_id');

            return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent'
                && $hasHeader
                && $hasSystemInstruction
                && $noUserName
                && $noUserEmail
                && $noUserIdKey;
        });

        $tempat->refresh();
        // Pastikan blok thought diabaikan dan hanya teks ringkasan akhir yang disimpan
        $this->assertSame('Pengunjung menyukai WiFi kencang dan colokan melimpah.', $tempat->review_summary);
        $this->assertNotNull($tempat->review_summary_hash);

        // Panggilan kedua tanpa perubahan review TIDAK memanggil Gemini lagi
        $service->refreshSummary($tempat);
        Http::assertSentCount(1);
    }

    public function test_queue_retries_with_backoff_on_429_and_500_up_to_three_times(): void
    {
        config([
            'queue.default' => 'database',
            'ai.gemini.api_key' => 'test-gemini-key',
            'ai.gemini.model' => 'gemini-3.5-flash-lite',
            'ai.review_summary.retry_backoff_seconds' => [10, 30, 60],
        ]);

        Http::fakeSequence()
            ->push(['error' => ['message' => 'Resource exhausted']], 429)
            ->push(['error' => ['message' => 'Internal error']], 500)
            ->push($this->geminiSuccessPayload('Ringkasan berhasil pada percobaan ketiga.'), 200);

        $tempat = TempatNugas::factory()->create();
        $this->seedReviews($tempat, 3);

        GenerateReviewSummaryJob::dispatch($tempat->id);

        // Percobaan 1: kena 429 -> job dikembalikan ke antrean dengan jeda 10 detik
        Artisan::call('queue:work', ['--once' => true]);
        $this->assertSame(1, Http::recorded()->count());
        $this->assertNull($tempat->fresh()->review_summary);

        // Sebelum jeda 10 detik lewat, job belum diproses ulang
        Artisan::call('queue:work', ['--once' => true]);
        $this->assertSame(1, Http::recorded()->count());

        // Majukan waktu melewati jeda 10 detik -> Percobaan 2: kena 500 -> jeda 30 detik
        $this->travel(11)->seconds();
        Artisan::call('queue:work', ['--once' => true]);
        $this->assertSame(2, Http::recorded()->count());
        $this->assertNull($tempat->fresh()->review_summary);

        // Majukan waktu melewati jeda 30 detik -> Percobaan 3: sukses 200!
        $this->travel(31)->seconds();
        Artisan::call('queue:work', ['--once' => true]);
        $this->assertSame(3, Http::recorded()->count());
        $this->assertSame('Ringkasan berhasil pada percobaan ketiga.', $tempat->fresh()->review_summary);
    }

    public function test_stops_retrying_after_three_failures_including_timeout_and_page_still_works(): void
    {
        config([
            'queue.default' => 'database',
            'ai.gemini.api_key' => 'test-gemini-key',
            'ai.review_summary.retry_backoff_seconds' => [5, 10, 20],
        ]);

        Http::fakeSequence()
            ->pushStatus(429)
            ->pushStatus(500)
            ->whenEmpty(fn () => Http::failedConnection('Connection timed out'));

        $tempat = TempatNugas::factory()->create();
        $this->seedReviews($tempat, 3);

        GenerateReviewSummaryJob::dispatch($tempat->id);

        Artisan::call('queue:work', ['--once' => true]); // Attempt 1 (429)
        $this->travel(6)->seconds();
        Artisan::call('queue:work', ['--once' => true]); // Attempt 2 (500)
        $this->travel(11)->seconds();
        Artisan::call('queue:work', ['--once' => true]); // Attempt 3 (Timeout -> final failure)
        $this->travel(25)->seconds();
        Artisan::call('queue:work', ['--once' => true]); // Tidak ada percobaan ke-4

        Http::assertSentCount(3);

        // Halaman detail tetap jalan normal (200 OK) meskipun AI gagal total
        $this->get(route('tempat-nugas.show', $tempat->id))
            ->assertStatus(200)
            ->assertSee($tempat->name);
    }

    public function test_deleting_review_hides_old_summary_when_regeneration_fails(): void
    {
        config([
            'queue.default' => 'database',
            'ai.gemini.api_key' => 'test-gemini-key',
        ]);

        Http::fake([
            '*' => Http::response(['error' => 'Quota exceeded'], 429),
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $tempat = TempatNugas::factory()->create([
            'review_summary' => 'Ringkasan lama yang menyebut komentar yang sudah dihapus.',
            'review_summary_hash' => str_repeat('a', 64),
            'review_summary_updated_at' => now(),
        ]);

        // Buat 4 review supaya setelah dihapus 1, sisa review masih 3 (tetap memicu pembuatan ulang)
        $reviews = $this->seedReviews($tempat, 4);

        $this->actingAs($admin)
            ->delete(route('reviews.destroy', $reviews[0]->id))
            ->assertRedirect();

        // Worker mencoba memproses dan gagal karena kuota 429
        Artisan::call('queue:work', ['--once' => true]);

        // Ringkasan lama WAJIB tersembunyi dan halaman tetap tampil 200 OK
        $this->assertNull($tempat->fresh()->review_summary);
        $this->get(route('tempat-nugas.show', $tempat->id))
            ->assertStatus(200)
            ->assertDontSee('Ringkasan lama yang menyebut komentar yang sudah dihapus.');
    }

    public function test_summary_output_is_html_escaped_against_prompt_injection_xss(): void
    {
        $tempat = TempatNugas::factory()->create([
            'review_summary' => '<script>alert("xss")</script> WiFi tetap kencang.',
            'review_summary_updated_at' => now(),
        ]);
        $this->seedReviews($tempat, 3);

        $response = $this->get(route('tempat-nugas.show', $tempat->id));

        $response->assertStatus(200);
        // Tag <script> mentah tidak boleh muncul di HTML, harus ter-escape menjadi &lt;script&gt;
        $response->assertDontSee('<script>alert("xss")</script>', false);
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt; WiFi tetap kencang.', false);
    }

    public function test_service_throws_retryable_exception_on_transient_errors(): void
    {
        config(['ai.gemini.api_key' => 'test-gemini-key']);
        Http::fake(['*' => Http::response([], 503)]);

        $tempat = TempatNugas::factory()->create();
        $this->seedReviews($tempat, 3);

        $this->expectException(ReviewSummaryRetryableException::class);
        (new ReviewSummaryService())->refreshSummary($tempat);
    }
}
