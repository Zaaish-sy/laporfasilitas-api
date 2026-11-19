<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use DatabaseMigrations;

    private User $user;
    private Category $category;
    private MediaFile $media;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->user = User::create([
            'name' => 'Report Owner',
            'email' => 'reporter@example.com',
            'password_hash' => Hash::make('StrongPass123!'),
            'account_status' => 'active',
        ]);
        $this->user->assignRole('user');

        $this->category = Category::query()->where('slug', 'jalan-berlubang')->firstOrFail();
        $this->media = MediaFile::create([
            'uploaded_by' => $this->user->id,
            'storage_key' => 'test/road.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'checksum_sha256' => hash('sha256', 'fixture-image'),
        ]);
    }

    public function test_user_can_create_report_and_ai_analysis_is_queued_for_specific_photo(): void
    {
        Queue::fake();
        $token = $this->user->createToken('test-device', ['mobile'])->plainTextToken;

        $payload = [
            'category_id' => $this->category->id,
            'title' => 'Jalan berlubang dekat taman',
            'description' => 'Terdapat lubang pada permukaan jalan.',
            'location' => [
                'latitude' => -0.5022,
                'longitude' => 117.1537,
                'address' => 'Samarinda, Kalimantan Timur',
            ],
            'images' => [[
                'media_file_id' => $this->media->id,
                'display_order' => 0,
                'is_primary' => true,
            ]],
        ];

        $response = $this->withToken($token)->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/reports', $payload);

        $response->assertAccepted()
            ->assertJsonPath('data.moderation_status', 'pending_review')
            ->assertJsonPath('data.publication_status', 'unpublished')
            ->assertJsonPath('data.resolution_status', 'not_started')
            ->assertJsonPath('data.ai_processing_status', 'queued');

        $reportId = $response->json('data.id');
        $this->assertDatabaseHas('reports', ['id' => $reportId, 'user_id' => $this->user->id]);
        $this->assertDatabaseHas('ai_analyses', [
            'report_image_id' => \App\Models\ReportImage::query()->where('report_id', $reportId)->value('id'),
            'processing_status' => 'queued',
        ]);
    }


    public function test_same_idempotency_key_replays_success_without_creating_duplicate_report(): void
    {
        Queue::fake();
        $token = $this->user->createToken('idempotency-test', ['mobile'])->plainTextToken;
        $key = (string) Str::uuid();
        $payload = [
            'category_id' => $this->category->id,
            'title' => 'Laporan idempotent',
            'description' => 'Deskripsi laporan yang sama.',
            'location' => ['latitude' => -0.5022, 'longitude' => 117.1537],
            'images' => [[
                'media_file_id' => $this->media->id,
                'display_order' => 0,
                'is_primary' => true,
            ]],
        ];

        $first = $this->withToken($token)->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/reports', $payload)->assertAccepted();
        $second = $this->withToken($token)->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/reports', $payload)->assertAccepted();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('reports', 1);
    }

    public function test_same_idempotency_key_with_different_payload_returns_conflict(): void
    {
        Queue::fake();
        $token = $this->user->createToken('idempotency-conflict-test', ['mobile'])->plainTextToken;
        $key = (string) Str::uuid();
        $base = [
            'category_id' => $this->category->id,
            'title' => 'Laporan pertama',
            'description' => 'Deskripsi laporan.',
            'location' => ['latitude' => -0.5022, 'longitude' => 117.1537],
            'images' => [[
                'media_file_id' => $this->media->id,
                'display_order' => 0,
                'is_primary' => true,
            ]],
        ];

        $this->withToken($token)->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/reports', $base)->assertAccepted();

        $base['title'] = 'Payload berbeda';
        $this->withToken($token)->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/reports', $base)->assertConflict();

        $this->assertDatabaseCount('reports', 1);
    }

    public function test_create_report_rejects_media_uploaded_by_another_user(): void
    {
        Queue::fake();
        $other = User::create([
            'name' => 'Other User', 'email' => 'other@example.com',
            'password_hash' => Hash::make('StrongPass123!'), 'account_status' => 'active',
        ]);
        $otherMedia = MediaFile::create([
            'uploaded_by' => $other->id, 'storage_key' => 'test/other.jpg',
            'mime_type' => 'image/jpeg', 'file_size' => 1024,
        ]);
        $token = $this->user->createToken('test-device', ['mobile'])->plainTextToken;

        $this->withToken($token)->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/reports', [
                'category_id' => $this->category->id,
                'title' => 'Jalan rusak',
                'description' => 'Deskripsi cukup.',
                'location' => ['latitude' => -0.5, 'longitude' => 117.1],
                'images' => [['media_file_id' => $otherMedia->id, 'display_order' => 0, 'is_primary' => true]],
            ])->assertUnprocessable();

        $this->assertDatabaseCount('reports', 0);
    }
}
