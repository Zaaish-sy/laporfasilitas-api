<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Report;
use App\Models\ReportImage;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesReports;
use Tests\TestCase;

class ReportResubmissionApiTest extends TestCase
{
    use CreatesReports, DatabaseMigrations;

    private const FIXED_REASON = 'Pelapor memperbaiki laporan dan mengajukannya kembali.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_owner_resubmits_with_new_content_and_a_photo(): void
    {
        [$report, $owner] = $this->createNeedsRevisionReport();
        $startVersion = (int) $report->fresh()->version;
        $analysesBefore = DB::table('ai_analyses')->count();
        $media = $this->newMedia($owner);
        $otherCategory = Category::query()->where('slug', '!=', 'jalan-berlubang')->where('is_active', true)->firstOrFail();

        $this->resubmit($report, $owner, [
            'expected_version' => $startVersion,
            'title' => 'Jalan berlubang, sudah difoto ulang',
            'category_id' => $otherCategory->id,
            'images' => [['media_file_id' => $media->id]],
            'note' => 'Foto dari sudut kiri sudah ditambahkan.',
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Jalan berlubang, sudah difoto ulang')
            // One UPDATE for the content plus one for the status: the version moves by two.
            ->assertJsonPath('data.version', $startVersion + 2);

        $fresh = $report->fresh();
        $this->assertSame('pending_review', $fresh->moderation_status);
        $this->assertSame('unpublished', $fresh->publication_status);
        $this->assertSame($otherCategory->id, $fresh->category_id);

        $this->assertDatabaseHas('report_status_histories', [
            'report_id' => $report->id,
            'status_type' => 'moderation',
            'old_status' => 'needs_revision',
            'new_status' => 'pending_review',
            'changed_by' => $owner->id,
            'reason' => 'Foto dari sudut kiri sudah ditambahkan.',
        ]);
        $this->assertSame(1, DB::table('report_status_histories')
            ->where('report_id', $report->id)->where('new_status', 'pending_review')->where('old_status', 'needs_revision')->count());

        $this->assertDatabaseHas('report_images', [
            'report_id' => $report->id,
            'media_file_id' => $media->id,
            'display_order' => 1,
            'is_primary' => false,
        ]);
        $this->assertSame(1, ReportImage::where('report_id', $report->id)->where('is_primary', true)->count());
        $this->assertSame($analysesBefore, DB::table('ai_analyses')->count(), 'A resubmission never starts a new AI analysis.');

        $this->assertDatabaseHas('audit_logs', ['entity_id' => $report->id, 'action' => 'report.status_changed', 'actor_id' => $owner->id]);
        $revised = AuditLog::query()->where('entity_id', $report->id)->where('action', 'report.revised')->firstOrFail();
        $this->assertSame($owner->id, $revised->actor_id);
        $this->assertSame('Menunggu moderasi', $revised->before_data['title']);
        $this->assertSame($startVersion, $revised->before_data['version']);
        $this->assertSame('Jalan berlubang, sudah difoto ulang', $revised->after_data['title']);
        $this->assertSame([$media->id], $revised->after_data['added_media_file_ids']);

        // Moderation reviews belong to moderators: a resubmission adds none.
        $this->assertSame(1, DB::table('moderation_reviews')->where('report_id', $report->id)->count());

        // The guard still holds the owner from the request above.
        $this->app['auth']->forgetGuards();
        $admin = $this->createUserWithRole('admin');
        $this->withToken($this->tokenFor($admin))
            ->getJson('/api/v1/admin/reports/review-queue')
            ->assertOk()
            ->assertJsonPath('data.0.id', $report->id)
            ->assertJsonPath('data.0.moderation_status', 'pending_review');
    }

    public function test_a_blank_note_uses_the_fixed_sentence_and_a_note_only_resubmission_works(): void
    {
        [$report, $owner] = $this->createNeedsRevisionReport();
        $startVersion = (int) $report->fresh()->version;

        $this->resubmit($report, $owner, ['expected_version' => $startVersion, 'note' => '   '])
            ->assertOk()
            // Nothing but the status changed: one UPDATE, one version step.
            ->assertJsonPath('data.version', $startVersion + 1);

        $this->assertDatabaseHas('report_status_histories', [
            'report_id' => $report->id,
            'new_status' => 'pending_review',
            'reason' => self::FIXED_REASON,
        ]);
        $this->assertDatabaseMissing('audit_logs', ['entity_id' => $report->id, 'action' => 'report.revised']);
    }

    public function test_status_fields_sent_by_the_client_are_ignored(): void
    {
        [$report, $owner] = $this->createNeedsRevisionReport();

        $this->resubmit($report, $owner, [
            'expected_version' => (int) $report->fresh()->version,
            'moderation_status' => 'approved',
            'publication_status' => 'published',
            'resolution_status' => 'resolved',
            'version' => 99,
            'user_id' => $this->createUserWithRole('user')->id,
        ])->assertOk();

        $fresh = $report->fresh();
        $this->assertSame('pending_review', $fresh->moderation_status);
        $this->assertSame('unpublished', $fresh->publication_status);
        $this->assertSame('not_started', $fresh->resolution_status);
        $this->assertSame($owner->id, $fresh->user_id);
    }

    public function test_too_many_photos_are_refused_without_changing_anything(): void
    {
        [$report, $owner] = $this->createNeedsRevisionReport();
        foreach ([1, 2, 3] as $order) {
            ReportImage::create([
                'report_id' => $report->id,
                'media_file_id' => $this->newMedia($owner)->id,
                'display_order' => $order,
                'is_primary' => false,
            ]);
        }
        $before = $report->fresh();

        $this->resubmit($report, $owner, [
            'expected_version' => (int) $before->version,
            'title' => 'Judul baru',
            'images' => [['media_file_id' => $this->newMedia($owner)->id], ['media_file_id' => $this->newMedia($owner)->id]],
        ])->assertUnprocessable()->assertJsonValidationErrorFor('images', 'error.details');

        $this->assertUnchanged($report, $before, 4);
    }

    public function test_media_of_someone_else_or_already_attached_is_refused(): void
    {
        [$report, $owner] = $this->createNeedsRevisionReport();
        $before = $report->fresh();
        $strangers = $this->newMedia($this->createUserWithRole('user'));
        $attached = ReportImage::where('report_id', $report->id)->firstOrFail()->media_file_id;

        foreach ([$strangers->id, $attached] as $mediaId) {
            $this->resubmit($report, $owner, [
                'expected_version' => (int) $before->version,
                'images' => [['media_file_id' => $mediaId]],
            ])->assertUnprocessable()->assertJsonValidationErrorFor('images', 'error.details');
        }

        $this->assertUnchanged($report, $before, 1);
    }

    public function test_only_the_author_may_resubmit(): void
    {
        [$report, $owner] = $this->createNeedsRevisionReport();
        $version = (int) $report->fresh()->version;

        foreach (['user', 'volunteer', 'admin'] as $role) {
            $this->resubmit($report, $this->createUserWithRole($role), ['expected_version' => $version])
                ->assertForbidden()
                ->assertJsonPath('error.code', 'FORBIDDEN');
        }

        $owner->update(['account_status' => 'suspended']);
        $this->resubmit($report, $owner->fresh(), ['expected_version' => $version])->assertForbidden();

        $this->assertSame('needs_revision', $report->fresh()->moderation_status);
    }

    public function test_guest_is_unauthenticated(): void
    {
        [$report] = $this->createNeedsRevisionReport();

        $this->postJson("/api/v1/me/reports/{$report->id}/resubmissions", ['expected_version' => 1])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_a_report_that_is_not_waiting_for_revision_is_a_conflict(): void
    {
        [$pending, , $owner] = $this->createReportWithOwner('Menunggu moderasi', -0.5022, 117.1537, $this->unpublishedState());

        $this->resubmit($pending, $owner, ['expected_version' => (int) $pending->fresh()->version])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INVALID_STATUS_TRANSITION');
    }

    public function test_a_stale_version_is_rejected_without_side_effects(): void
    {
        [$report, $owner] = $this->createNeedsRevisionReport();
        $before = $report->fresh();

        $this->resubmit($report, $owner, ['expected_version' => (int) $before->version - 1, 'title' => 'Judul baru'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'VERSION_CONFLICT');

        $this->assertUnchanged($report, $before, 1);
    }

    public function test_required_fields_and_limits_are_validated(): void
    {
        [$report, $owner] = $this->createNeedsRevisionReport();
        $version = (int) $report->fresh()->version;

        $this->resubmit($report, $owner, [])->assertUnprocessable()->assertJsonValidationErrorFor('expected_version', 'error.details');
        $this->resubmit($report, $owner, ['expected_version' => $version, 'note' => str_repeat('a', 2001)])
            ->assertUnprocessable()->assertJsonValidationErrorFor('note', 'error.details');
        $this->resubmit($report, $owner, ['expected_version' => $version, 'title' => ''])
            ->assertUnprocessable()->assertJsonValidationErrorFor('title', 'error.details');

        // The limit is inclusive: exactly 2000 characters is accepted.
        $this->resubmit($report, $owner, ['expected_version' => $version, 'note' => str_repeat('a', 2000)])->assertOk();
    }

    public function test_idempotency_key_is_required_and_a_replay_does_not_repeat_the_work(): void
    {
        [$report, $owner] = $this->createNeedsRevisionReport();
        $payload = ['expected_version' => (int) $report->fresh()->version, 'note' => 'Sudah diperbaiki.'];
        $url = "/api/v1/me/reports/{$report->id}/resubmissions";

        $this->withToken($this->tokenFor($owner))->postJson($url, $payload)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'IDEMPOTENCY_KEY_REQUIRED');

        $headers = ['Idempotency-Key' => (string) Str::uuid()];
        $first = $this->withToken($this->tokenFor($owner))->postJson($url, $payload, $headers)->assertOk();
        $replay = $this->withToken($this->tokenFor($owner))->postJson($url, $payload, $headers)->assertOk();

        $this->assertSame($first->json('data.version'), $replay->json('data.version'));
        $this->assertSame(1, DB::table('report_status_histories')
            ->where('report_id', $report->id)->where('old_status', 'needs_revision')->count());
    }

    public function test_failure_after_the_status_change_rolls_everything_back(): void
    {
        [$report, $owner] = $this->createNeedsRevisionReport();
        $before = $report->fresh();
        $media = $this->newMedia($owner);

        AuditLog::creating(fn () => throw new \RuntimeException('Simulated failure'));

        $this->resubmit($report, $owner, [
            'expected_version' => (int) $before->version,
            'title' => 'Judul baru',
            'images' => [['media_file_id' => $media->id]],
        ])->assertStatus(500);

        $this->assertUnchanged($report, $before, 1);
        $this->assertDatabaseMissing('report_images', ['media_file_id' => $media->id]);
        $this->assertSame(0, DB::table('audit_logs')->where('entity_id', $report->id)->where('action', 'report.revised')->count());
    }

    public function test_resubmission_has_its_own_hourly_limit(): void
    {
        [$report, $owner] = $this->createNeedsRevisionReport();

        // Invalid requests count too, exactly as they do when creating a report.
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->resubmit($report, $owner, [])->assertUnprocessable();
        }

        $this->resubmit($report, $owner, [])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    /** @return array{Report, User} a report the admin has sent back to its author */
    private function createNeedsRevisionReport(): array
    {
        [$report, , $owner] = $this->createReportWithOwner('Menunggu moderasi', -0.5022, 117.1537, $this->unpublishedState());
        $admin = $this->createUserWithRole('admin');

        $this->withToken($this->tokenFor($admin))
            ->postJson("/api/v1/admin/reports/{$report->id}/moderation", [
                'decision' => 'request_revision',
                'notes' => 'Tambahkan foto dari sudut lain.',
            ])->assertOk();

        // The moderation request leaves its own token and cached user behind.
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return [$report->fresh(), $owner];
    }

    private function newMedia(User $uploader): MediaFile
    {
        return MediaFile::create([
            'uploaded_by' => $uploader->id,
            'storage_key' => 'test/' . Str::uuid() . '.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
        ]);
    }

    /** @param  array<string, mixed>  $payload */
    private function resubmit(Report $report, User $user, array $payload): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->tokenFor($user))
            ->postJson("/api/v1/me/reports/{$report->id}/resubmissions", $payload, ['Idempotency-Key' => (string) Str::uuid()]);
    }

    /** The report is exactly as it was: same row, same version, same photos. */
    private function assertUnchanged(Report $report, Report $before, int $expectedImages): void
    {
        $after = $report->fresh();

        $this->assertSame('needs_revision', $after->moderation_status);
        $this->assertSame($before->title, $after->title);
        $this->assertSame((int) $before->version, (int) $after->version);
        $this->assertSame($expectedImages, ReportImage::where('report_id', $report->id)->count());
        $this->assertDatabaseMissing('report_status_histories', [
            'report_id' => $report->id,
            'old_status' => 'needs_revision',
            'new_status' => 'pending_review',
        ]);
    }
}
