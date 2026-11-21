<?php

namespace Tests\Feature;

use App\Models\AiAnalysis;
use App\Models\Report;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Concerns\CreatesReports;
use Tests\TestCase;

class ReportDiscoveryApiTest extends TestCase
{
    use CreatesReports, DatabaseMigrations;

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
}
