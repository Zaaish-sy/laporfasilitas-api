<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesReports;
use Tests\TestCase;

/**
 * The moderator's notes reach the report's author through the status history, for rejecting and
 * asking for a revision only. Everywhere else they stay in moderation_reviews.
 */
class ModerationNotesTest extends TestCase
{
    use CreatesReports, DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_the_author_reads_the_notes_of_a_rejection_in_the_status_history(): void
    {
        [$report, , $owner] = $this->createPendingReport();
        $admin = $this->createUserWithRole('admin');
        $notes = 'Lokasi tidak dapat dipastikan dari foto dan keterangan yang diberikan.';

        $this->moderate($report, $admin, ['decision' => 'reject', 'notes' => $notes])->assertOk();

        $event = $this->historyEvent($report, $owner, 'rejected');
        $this->assertSame('moderation', $event['status_type']);
        $this->assertSame($notes, $event['reason']);
    }

    public function test_the_author_reads_the_notes_of_a_revision_request_in_the_status_history(): void
    {
        [$report, , $owner] = $this->createPendingReport();
        $admin = $this->createUserWithRole('admin');
        $notes = 'Mohon tambahkan keterangan lokasi yang lebih jelas dan foto dari sudut lain.';

        $this->moderate($report, $admin, ['decision' => 'request_revision', 'notes' => $notes])->assertOk();

        $this->assertSame($notes, $this->historyEvent($report, $owner, 'needs_revision')['reason']);
    }

    public function test_approving_and_hiding_keep_their_fixed_sentence_and_the_notes_stay_private(): void
    {
        [$report, , $owner] = $this->createPendingReport();
        $admin = $this->createUserWithRole('admin');

        $this->moderate($report, $admin, ['decision' => 'approve', 'notes' => 'Catatan internal persetujuan.'])->assertOk();
        $this->moderate($report, $admin, ['decision' => 'hide', 'notes' => 'Catatan internal penyembunyian.'])->assertOk();

        $this->assertSame(
            'Disetujui dan dipublikasikan oleh moderator',
            $this->historyEvent($report, $owner, 'approved')['reason'],
        );
        $this->assertSame(
            'Disembunyikan dari publik oleh admin',
            $this->historyEvent($report, $owner, 'hidden')['reason'],
        );
        $this->assertDatabaseMissing('report_status_histories', ['report_id' => $report->id, 'reason' => 'Catatan internal persetujuan.']);
        $this->assertDatabaseMissing('report_status_histories', ['report_id' => $report->id, 'reason' => 'Catatan internal penyembunyian.']);
    }

    public function test_notes_up_to_the_limit_are_stored_whole_in_the_history_and_the_review(): void
    {
        [$report] = $this->createPendingReport();
        $admin = $this->createUserWithRole('admin');
        $notes = str_repeat('a', 2000);

        $this->moderate($report, $admin, ['decision' => 'reject', 'notes' => $notes])->assertOk();

        $stored = DB::table('report_status_histories')
            ->where('report_id', $report->id)
            ->where('new_status', 'rejected')
            ->value('reason');
        $this->assertSame($notes, $stored);
        $this->assertDatabaseHas('moderation_reviews', ['report_id' => $report->id, 'notes' => $notes]);
    }

    public function test_guest_and_stranger_cannot_read_the_notes_of_an_unpublished_report(): void
    {
        [$report] = $this->createPendingReport();
        $admin = $this->createUserWithRole('admin');
        $stranger = $this->createUserWithRole('user');
        $notes = 'Catatan yang hanya untuk pelapor.';
        $url = "/api/v1/reports/{$report->id}/status-history";

        $this->moderate($report, $admin, ['decision' => 'reject', 'notes' => $notes])->assertOk();

        // Guest first. withToken() persists its header and the Sanctum guard remembers its user,
        // so both are reset before the request without a token.
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->getJson($url)->assertForbidden();

        $response = $this->withToken($this->tokenFor($stranger))->getJson($url)->assertForbidden();
        $this->assertStringNotContainsString($notes, $response->getContent());
    }

    public function test_a_volunteer_recommendation_writes_nothing_to_the_history(): void
    {
        [$report] = $this->createPendingReport();
        $volunteer = $this->createUserWithRole('volunteer');
        $notes = 'Saran relawan yang belum final.';
        $before = DB::table('report_status_histories')->where('report_id', $report->id)->count();

        $this->moderate($report, $volunteer, ['decision' => 'recommend_reject', 'notes' => $notes])->assertOk();

        $this->assertSame($before, DB::table('report_status_histories')->where('report_id', $report->id)->count());
        $this->assertDatabaseMissing('report_status_histories', ['report_id' => $report->id, 'reason' => $notes]);
        $this->assertDatabaseHas('moderation_reviews', ['report_id' => $report->id, 'notes' => $notes]);
    }

    /** @return array{Report, mixed, User} */
    private function createPendingReport(): array
    {
        return $this->createReportWithOwner('Menunggu moderasi', -0.5022, 117.1537, $this->unpublishedState());
    }

    /**
     * The history event of $report that moved a status to $newStatus, as $viewer sees it.
     *
     * @return array<string, mixed>
     */
    private function historyEvent(Report $report, User $viewer, string $newStatus): array
    {
        $events = $this->withToken($this->tokenFor($viewer))
            ->getJson("/api/v1/reports/{$report->id}/status-history")
            ->assertOk()
            ->json('data');

        $event = collect($events)->firstWhere('new_status', $newStatus);
        $this->assertNotNull($event, "No status history event moved a status to {$newStatus}.");

        return $event;
    }

    /** @param  array<string, mixed>  $payload */
    private function moderate(Report $report, User $reviewer, array $payload): TestResponse
    {
        return $this->withToken($this->tokenFor($reviewer))
            ->postJson("/api/v1/admin/reports/{$report->id}/moderation", $payload);
    }
}
