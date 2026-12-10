<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesReports;
use Tests\TestCase;

/** Restoring a hidden report: the API decision and the dashboard tab and button. */
class UnhideDecisionTest extends TestCase
{
    use CreatesReports, DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    // --- API ------------------------------------------------------------------------------

    public function test_admin_restores_a_hidden_report_and_it_is_public_again(): void
    {
        $report = $this->hiddenReport();
        $admin = $this->createUserWithRole('admin');
        $this->actAsGuest();
        $this->getJson("/api/v1/reports/{$report->id}")->assertForbidden();

        $this->moderate($report, $admin, ['decision' => 'unhide', 'expected_version' => $this->versionOf($report)])
            ->assertOk()
            ->assertJsonPath('data.report.publication_status', 'published')
            ->assertJsonPath('data.report.moderation_status', 'approved')
            ->assertJsonPath('data.review.decision', 'unhide');

        $this->assertDatabaseHas('moderation_reviews', [
            'report_id' => $report->id,
            'reviewer_id' => $admin->id,
            'decision' => 'unhide',
        ]);
        $this->assertDatabaseHas('report_status_histories', [
            'report_id' => $report->id,
            'status_type' => 'publication',
            'old_status' => 'hidden',
            'new_status' => 'published',
            'changed_by' => $admin->id,
            'reason' => 'Dipulihkan ke publik oleh admin',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'entity_id' => $report->id,
            'action' => 'report.status_changed',
            'actor_id' => $admin->id,
        ]);

        $this->actAsGuest();
        $this->getJson("/api/v1/reports/{$report->id}")->assertOk();
    }

    public function test_restoring_keeps_the_original_publication_date(): void
    {
        $report = $this->hiddenReport();
        $publishedAt = $report->fresh()->published_at;

        $this->moderate($report, $this->createUserWithRole('admin'), ['decision' => 'unhide'])->assertOk();

        $this->assertEquals($publishedAt, $report->fresh()->published_at);
    }

    public function test_restoring_a_report_that_is_not_hidden_is_refused(): void
    {
        $admin = $this->createUserWithRole('admin');
        [$published] = $this->createReportWithOwner('Sudah terbit', -0.5022, 117.1537);
        $pending = $this->createReportWithOwner('Menunggu', -0.5022, 117.1537, $this->unpublishedState())[0];

        foreach ([$published, $pending] as $report) {
            $this->moderate($report, $admin, ['decision' => 'unhide'])
                ->assertStatus(409)
                ->assertJsonPath('error.code', 'INVALID_STATUS_TRANSITION');
        }

        $this->assertSame('published', $published->fresh()->publication_status);
        $this->assertDatabaseMissing('moderation_reviews', ['decision' => 'unhide']);
    }

    public function test_volunteer_cannot_restore_a_hidden_report(): void
    {
        $report = $this->hiddenReport();

        $this->moderate($report, $this->createUserWithRole('volunteer'), ['decision' => 'unhide'])
            ->assertForbidden();

        $this->assertSame('hidden', $report->fresh()->publication_status);
    }

    public function test_a_stale_version_is_refused_without_side_effects(): void
    {
        $report = $this->hiddenReport();

        $this->moderate($report, $this->createUserWithRole('admin'), [
            'decision' => 'unhide',
            'expected_version' => $this->versionOf($report) + 1,
        ])->assertStatus(409)->assertJsonPath('error.code', 'VERSION_CONFLICT');

        $this->assertSame('hidden', $report->fresh()->publication_status);
    }

    // --- Dashboard ------------------------------------------------------------------------

    public function test_hidden_tab_lists_only_hidden_reports(): void
    {
        $this->createReportWithOwner('Sudah terbit', -0.5022, 117.1537);
        $this->createReportWithOwner('Sedang tersembunyi', -0.5022, 117.1537, ['publication_status' => 'hidden']);

        $this->actingAs($this->createUserWithRole('admin'))
            ->get('/admin/disembunyikan')
            ->assertOk()
            ->assertSee('Sedang tersembunyi')
            ->assertDontSee('Sudah terbit');
    }

    public function test_hidden_tab_is_closed_to_guests_and_regular_users(): void
    {
        $this->get('/admin/disembunyikan')->assertRedirect(route('admin.login'));

        $this->actingAs($this->createUserWithRole('user'))
            ->get('/admin/disembunyikan')
            ->assertForbidden();
    }

    public function test_restore_button_is_offered_to_admins_for_hidden_reports_only(): void
    {
        $hidden = $this->hiddenReport();
        [$published] = $this->createReportWithOwner('Sudah terbit', -0.5022, 117.1537);

        $this->actingAs($this->createUserWithRole('admin'))
            ->get(route('admin.reports.show', $hidden))
            ->assertOk()
            ->assertSee('Pulihkan ke publik')
            ->assertDontSee('Sembunyikan dari publik');

        $this->get(route('admin.reports.show', $published))
            ->assertSee('Sembunyikan dari publik')
            ->assertDontSee('Pulihkan ke publik');

        $this->actingAs($this->createUserWithRole('volunteer'))
            ->get(route('admin.reports.show', $hidden))
            ->assertOk()
            ->assertDontSee('Pulihkan ke publik');
    }

    public function test_admin_restores_from_the_dashboard_and_lands_on_the_published_tab(): void
    {
        $report = $this->hiddenReport();

        $this->actingAs($this->createUserWithRole('admin'))
            ->post(route('admin.reports.moderation', $report), [
                'decision' => 'unhide',
                'expected_version' => $this->versionOf($report),
            ])
            ->assertRedirect(route('admin.published'))
            ->assertSessionHas('status', 'Laporan dipulihkan ke publik.');

        $this->assertSame('published', $report->fresh()->publication_status);
    }

    public function test_restoring_a_report_that_is_not_hidden_from_the_dashboard_shows_an_error(): void
    {
        [$published] = $this->createReportWithOwner('Sudah terbit', -0.5022, 117.1537);

        $this->actingAs($this->createUserWithRole('admin'))
            ->post(route('admin.reports.moderation', $published), [
                'decision' => 'unhide',
                'expected_version' => $this->versionOf($published),
            ])
            ->assertRedirect(route('admin.reports.show', $published))
            ->assertSessionHas('error');
    }

    // --- Migration ------------------------------------------------------------------------

    public function test_the_database_accepts_the_unhide_decision(): void
    {
        $report = $this->hiddenReport();
        $admin = $this->createUserWithRole('admin');

        DB::table('moderation_reviews')->insert([
            'report_id' => $report->id,
            'reviewer_id' => $admin->id,
            'decision' => 'unhide',
        ]);

        $this->assertDatabaseHas('moderation_reviews', ['report_id' => $report->id, 'decision' => 'unhide']);
    }

    public function test_the_database_still_rejects_an_unknown_decision(): void
    {
        $report = $this->hiddenReport();
        $admin = $this->createUserWithRole('admin');

        $this->expectException(\Illuminate\Database\QueryException::class);

        DB::table('moderation_reviews')->insert([
            'report_id' => $report->id,
            'reviewer_id' => $admin->id,
            'decision' => 'delete_everything',
        ]);
    }

    // --- Helpers --------------------------------------------------------------------------

    private function hiddenReport(): Report
    {
        return $this->createReportWithOwner('Laporan tersembunyi', -0.5022, 117.1537, ['publication_status' => 'hidden'])[0];
    }

    /** A model returned by create() lacks the defaults the database filled in, so read the version back. */
    private function versionOf(Report $report): int
    {
        return (int) $report->fresh()->version;
    }

    private function actAsGuest(): void
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
    }

    /** @param  array<string, mixed>  $payload */
    private function moderate(Report $report, User $reviewer, array $payload): TestResponse
    {
        return $this->withToken($this->tokenFor($reviewer))
            ->postJson("/api/v1/admin/reports/{$report->id}/moderation", $payload);
    }
}
