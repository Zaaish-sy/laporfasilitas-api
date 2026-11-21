<?php

namespace Tests\Feature;

use App\Models\AiAnalysis;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Report;
use App\Models\ReportImage;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportDiscoveryApiTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_nearby_endpoint_returns_only_published_reports_inside_radius(): void
    {
        $near = $this->createPublishedReport('Dekat titik pencarian', -0.5022, 117.1537);
        $this->createPublishedReport('Terlalu jauh', -0.6500, 117.1537);

        $this->getJson('/api/v1/reports/nearby?lat=-0.5022&lng=117.1537&radius_m=3000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $near->id)
            ->assertJsonPath('data.0.distance_m', 0);
    }

    public function test_public_status_history_hides_internal_moderation_event(): void
    {
        $report = $this->createPublishedReport('Laporan dengan timeline', -0.5022, 117.1537);

        $this->getJson("/api/v1/reports/{$report->id}/status-history")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['status_type' => 'moderation']);
    }

    public function test_owner_sees_internal_status_history_with_iso_timestamps(): void
    {
        [$report, , $owner] = $this->createReportWithOwner('Timeline pemilik', -0.5022, 117.1537);

        $response = $this->withToken($this->tokenFor($owner))
            ->getJson("/api/v1/reports/{$report->id}/status-history")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment(['status_type' => 'moderation'])
            ->assertJsonStructure([
                'data' => ['*' => ['id', 'status_type', 'old_status', 'new_status', 'reason', 'actor', 'created_at']],
            ]);

        // Regression: created_at must be serialised as ISO 8601 (it used to raise a 500).
        foreach ($response->json('data.*.created_at') as $createdAt) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?Z$/', $createdAt);
        }
    }

    public function test_admin_sees_internal_status_history_of_unpublished_report(): void
    {
        [$report] = $this->createReportWithOwner('Laporan menunggu', -0.5022, 117.1537, $this->unpublishedState());
        $admin = $this->createUserWithRole('admin');

        $this->withToken($this->tokenFor($admin))
            ->getJson("/api/v1/reports/{$report->id}/status-history")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment(['status_type' => 'moderation']);
    }

    public function test_stranger_and_guest_cannot_view_status_history_of_unpublished_report(): void
    {
        [$report] = $this->createReportWithOwner('Laporan privat', -0.5022, 117.1537, $this->unpublishedState());
        $stranger = $this->createUserWithRole('user');
        $url = "/api/v1/reports/{$report->id}/status-history";

        // Guest first: withToken() persists its header for the rest of the test.
        $this->getJson($url)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->withToken($this->tokenFor($stranger))
            ->getJson($url)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_report_owner_can_view_ai_analysis_but_not_raw_model_payload(): void
    {
        [$report, $image, $owner] = $this->createReportWithOwner('AI report', -0.5022, 117.1537);

        AiAnalysis::create([
            'report_image_id' => $image->id,
            'processing_status' => 'completed',
            'predicted_class' => 'road_pothole',
            'confidence_score' => 0.91,
            'category_match' => true,
            'image_quality' => 'good',
            'model_version' => 'test-model-1',
            'result_details' => ['internal_debug' => 'not-for-user'],
            'requested_at' => now(),
            'completed_at' => now(),
        ]);

        $this->withToken($this->tokenFor($owner))
            ->getJson("/api/v1/reports/{$report->id}/ai-analysis")
            ->assertOk()
            ->assertJsonPath('data.0.report_image_id', $image->id)
            ->assertJsonPath('data.0.predicted_class', 'road_pothole')
            ->assertJsonMissingPath('data.0.result_details');
    }

    private function createPublishedReport(string $title, float $lat, float $lng): Report
    {
        return $this->createReportWithOwner($title, $lat, $lng)[0];
    }

    /** @return array<string, string|null> */
    private function unpublishedState(): array
    {
        return [
            'moderation_status' => 'pending_review',
            'publication_status' => 'unpublished',
            'resolution_status' => 'not_started',
            'published_at' => null,
        ];
    }

    private function createUserWithRole(string $role): User
    {
        $user = User::create([
            'name' => 'Test ' . $role,
            'email' => Str::uuid() . '@example.test',
            'password_hash' => Hash::make('StrongPass123!'),
            'account_status' => 'active',
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('test-device', ['mobile'])->plainTextToken;
    }

    /**
     * Creates a report with one photo. Published by default; pass status overrides
     * (for example unpublishedState()) to create reports in other lifecycle states.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{Report, ReportImage, User}
     */
    private function createReportWithOwner(string $title, float $lat, float $lng, array $overrides = []): array
    {
        $owner = $this->createUserWithRole('user');
        $category = Category::query()->where('slug', 'jalan-berlubang')->firstOrFail();
        $media = MediaFile::create([
            'uploaded_by' => $owner->id,
            'storage_key' => 'test/' . Str::uuid() . '.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
        ]);

        [$report, $image] = DB::transaction(function () use ($owner, $category, $media, $title, $lat, $lng, $overrides) {
            $report = Report::create(array_merge([
                'user_id' => $owner->id,
                'category_id' => $category->id,
                'title' => $title,
                'description' => 'Deskripsi laporan untuk pengujian.',
                'latitude' => $lat,
                'longitude' => $lng,
                'moderation_status' => 'approved',
                'publication_status' => 'published',
                'resolution_status' => 'awaiting_action',
                'published_at' => now(),
            ], $overrides));

            $image = ReportImage::create([
                'report_id' => $report->id,
                'media_file_id' => $media->id,
                'display_order' => 0,
                'is_primary' => true,
            ]);

            return [$report, $image];
        });

        return [$report, $image, $owner];
    }
}
