<?php

namespace Tests\Feature;

use App\Models\ModerationReview;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesReports;
use Tests\TestCase;

class ModerationApiTest extends TestCase
{
    use CreatesReports, DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_approval_publishes_report_and_writes_review_history_and_audit(): void
    {
        $report = $this->createPendingReport();
        $admin = $this->createUserWithRole('admin');

        $this->moderate($report, $admin, ['decision' => 'approve', 'notes' => 'Foto dan lokasi sesuai.'])
            ->assertOk()
            ->assertJsonPath('data.report.moderation_status', 'approved')
            ->assertJsonPath('data.report.publication_status', 'published')
            ->assertJsonPath('data.report.resolution_status', 'awaiting_action')
            ->assertJsonPath('data.review.decision', 'approve');

        $this->assertNotNull($report->fresh()->published_at);
        $this->assertDatabaseHas('moderation_reviews', [
            'report_id' => $report->id,
            'reviewer_id' => $admin->id,
            'decision' => 'approve',
            'notes' => 'Foto dan lokasi sesuai.',
        ]);
        $this->assertDatabaseHas('report_status_histories', [
            'report_id' => $report->id,
            'status_type' => 'moderation',
            'old_status' => 'pending_review',
            'new_status' => 'approved',
            'changed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'entity_id' => $report->id,
            'action' => 'report.status_changed',
            'actor_id' => $admin->id,
        ]);
        // Three initial events plus one per changed status.
        $this->assertSame(6, DB::table('report_status_histories')->where('report_id', $report->id)->count());

        // The report is public now, for guests as well.
        $this->actAsGuest();
        $this->getJson("/api/v1/reports/{$report->id}")->assertOk();
    }

    public function test_rejection_requires_notes_and_keeps_report_unpublished(): void
    {
        $report = $this->createPendingReport();
        $admin = $this->createUserWithRole('admin');

        $this->moderate($report, $admin, ['decision' => 'reject'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrorFor('notes', 'error.details');

        $this->moderate($report, $admin, ['decision' => 'reject', 'notes' => 'Foto tidak menunjukkan kerusakan.'])
            ->assertOk()
            ->assertJsonPath('data.report.moderation_status', 'rejected')
            ->assertJsonPath('data.report.publication_status', 'unpublished');
    }

    public function test_request_revision_returns_report_to_the_owner(): void
    {
        $report = $this->createPendingReport();
        $admin = $this->createUserWithRole('admin');

        $this->moderate($report, $admin, ['decision' => 'request_revision', 'notes' => 'Tambahkan foto yang lebih jelas.'])
            ->assertOk()
            ->assertJsonPath('data.report.moderation_status', 'needs_revision')
            ->assertJsonPath('data.report.publication_status', 'unpublished');
    }

    public function test_admin_can_hide_a_published_report(): void
    {
        [$report] = $this->createReportWithOwner('Laporan terbit', -0.5022, 117.1537);
        $admin = $this->createUserWithRole('admin');

        $this->moderate($report, $admin, ['decision' => 'hide'])
            ->assertOk()
            ->assertJsonPath('data.report.publication_status', 'hidden')
            ->assertJsonPath('data.report.moderation_status', 'approved');

        $this->actAsGuest();
        $this->getJson("/api/v1/reports/{$report->id}")->assertForbidden();
    }

    public function test_volunteer_can_recommend_but_cannot_finalise(): void
    {
        $report = $this->createPendingReport();
        $volunteer = $this->createUserWithRole('volunteer');

        $this->moderate($report, $volunteer, ['decision' => 'recommend_approve', 'notes' => 'Tampak valid.'])
            ->assertOk()
            ->assertJsonPath('data.report.moderation_status', 'pending_review');

        $this->assertDatabaseHas('moderation_reviews', [
            'report_id' => $report->id,
            'reviewer_id' => $volunteer->id,
            'decision' => 'recommend_approve',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'entity_id' => $report->id,
            'action' => 'report.moderation_recommended',
        ]);

        $this->moderate($report, $volunteer, ['decision' => 'approve'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertSame('pending_review', $report->fresh()->moderation_status);
    }

    public function test_guest_and_regular_user_cannot_moderate_or_read_the_queue(): void
    {
        $report = $this->createPendingReport();
        $user = $this->createUserWithRole('user');
        $url = "/api/v1/admin/reports/{$report->id}/moderation";

        $this->postJson($url, ['decision' => 'approve'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->moderate($report, $user, ['decision' => 'approve'])->assertForbidden();
        $this->getJson('/api/v1/admin/reports/review-queue')->assertForbidden();

        $this->assertSame('pending_review', $report->fresh()->moderation_status);
    }

    public function test_unsupported_decision_is_rejected(): void
    {
        $report = $this->createPendingReport();
        $admin = $this->createUserWithRole('admin');

        $this->moderate($report, $admin, ['decision' => 'flag_duplicate'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_decision_that_does_not_fit_the_current_status_is_a_conflict(): void
    {
        [$published] = $this->createReportWithOwner('Sudah terbit', -0.5022, 117.1537);
        $pending = $this->createPendingReport();
        $admin = $this->createUserWithRole('admin');

        $this->moderate($published, $admin, ['decision' => 'approve'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INVALID_STATUS_TRANSITION');

        $this->moderate($pending, $admin, ['decision' => 'hide'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INVALID_STATUS_TRANSITION');
    }

    public function test_stale_expected_version_is_rejected_without_side_effects(): void
    {
        $report = $this->createPendingReport();
        $admin = $this->createUserWithRole('admin');

        $this->moderate($report, $admin, ['decision' => 'approve', 'expected_version' => 999])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'VERSION_CONFLICT');

        $this->assertSame('pending_review', $report->fresh()->moderation_status);
        $this->assertDatabaseMissing('moderation_reviews', ['report_id' => $report->id]);

        $this->moderate($report, $admin, ['decision' => 'approve', 'expected_version' => (int) $report->fresh()->version])
            ->assertOk();
    }

    public function test_failure_after_the_status_change_rolls_everything_back(): void
    {
        $report = $this->createPendingReport();
        $admin = $this->createUserWithRole('admin');

        ModerationReview::creating(fn () => throw new \RuntimeException('Simulated failure'));

        $this->moderate($report, $admin, ['decision' => 'approve'])->assertStatus(500);

        $this->assertSame('pending_review', $report->fresh()->moderation_status);
        $this->assertSame('unpublished', $report->fresh()->publication_status);
        $this->assertSame(3, DB::table('report_status_histories')->where('report_id', $report->id)->count());
        $this->assertDatabaseMissing('audit_logs', ['entity_id' => $report->id]);
    }

    public function test_review_queue_lists_only_pending_reports_with_their_version(): void
    {
        $pending = $this->createPendingReport();
        $this->createReportWithOwner('Sudah terbit', -0.5022, 117.1537);
        $admin = $this->createUserWithRole('admin');

        $this->withToken($this->tokenFor($admin))
            ->getJson('/api/v1/admin/reports/review-queue')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.0.moderation_status', 'pending_review')
            ->assertJsonPath('data.0.version', 1);
    }

    /**
     * Drops the bearer header and the guard's cached user. Without the second step the
     * Sanctum guard keeps the previous request's user and "guest" requests stay authenticated.
     */
    private function actAsGuest(): void
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
    }

    private function createPendingReport(): Report
    {
        return $this->createReportWithOwner('Menunggu moderasi', -0.5022, 117.1537, $this->unpublishedState())[0];
    }

    /** @param  array<string, mixed>  $payload */
    private function moderate(Report $report, User $reviewer, array $payload): TestResponse
    {
        return $this->withToken($this->tokenFor($reviewer))
            ->postJson("/api/v1/admin/reports/{$report->id}/moderation", $payload);
    }
}
