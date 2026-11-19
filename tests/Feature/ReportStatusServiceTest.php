<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Report;
use App\Models\ReportImage;
use App\Models\User;
use App\Services\Reports\ChangeReportStatusService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class ReportStatusServiceTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_status_changes_history_and_audit_are_committed_together(): void
    {
        [$report, $admin] = $this->createPendingReport();

        $updated = app(ChangeReportStatusService::class)->handle(
            $report->id,
            $admin,
            [
                'moderation_status' => 'approved',
                'publication_status' => 'published',
                'resolution_status' => 'awaiting_action',
                'published_at' => now(),
            ],
            'Approved after manual review',
            1
        );

        $this->assertSame('approved', $updated->moderation_status);
        $this->assertSame('published', $updated->publication_status);
        $this->assertSame('awaiting_action', $updated->resolution_status);
        $this->assertSame(2, (int) $updated->version);
        $this->assertDatabaseCount('report_status_histories', 6); // 3 initial + 3 changes
        $this->assertDatabaseHas('report_status_histories', [
            'report_id' => $report->id,
            'changed_by' => $admin->id,
            'status_type' => 'moderation',
            'old_status' => 'pending_review',
            'new_status' => 'approved',
            'reason' => 'Approved after manual review',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'report.status_changed',
            'entity_type' => 'report',
            'entity_id' => $report->id,
        ]);
    }

    public function test_stale_report_version_is_rejected(): void
    {
        [$report, $admin] = $this->createPendingReport();
        $service = app(ChangeReportStatusService::class);

        $service->handle(
            $report->id,
            $admin,
            ['moderation_status' => 'approved'],
            'First review',
            1
        );

        $this->expectException(ConflictHttpException::class);
        $service->handle(
            $report->id,
            $admin,
            ['publication_status' => 'published', 'published_at' => now()],
            'Stale update',
            1
        );
    }

    public function test_invalid_transition_rolls_back_report_history_and_audit(): void
    {
        [$report, $admin] = $this->createPendingReport();
        $initialHistoryCount = DB::table('report_status_histories')->where('report_id', $report->id)->count();

        try {
            app(ChangeReportStatusService::class)->handle(
                $report->id,
                $admin,
                ['moderation_status' => 'approved', 'publication_status' => 'archived'],
                'This transition must fail',
                1
            );
            $this->fail('Expected PostgreSQL to reject the invalid publication transition.');
        } catch (\Illuminate\Database\QueryException) {
            // Expected: database trigger rejects unpublished -> archived.
        }

        $fresh = Report::query()->findOrFail($report->id);
        $this->assertSame('pending_review', $fresh->moderation_status);
        $this->assertSame('unpublished', $fresh->publication_status);
        $this->assertSame(1, (int) $fresh->version);
        $this->assertSame($initialHistoryCount, DB::table('report_status_histories')->where('report_id', $report->id)->count());
        $this->assertDatabaseMissing('audit_logs', [
            'entity_type' => 'report',
            'entity_id' => $report->id,
        ]);
    }

    /** @return array{Report, User} */
    private function createPendingReport(): array
    {
        $admin = User::create([
            'name' => 'Platform Admin',
            'email' => Str::uuid() . '@example.test',
            'password_hash' => Hash::make('StrongPass123!'),
            'account_status' => 'active',
        ]);
        $admin->assignRole('admin');

        $category = Category::query()->where('slug', 'jalan-berlubang')->firstOrFail();
        $media = MediaFile::create([
            'uploaded_by' => $admin->id,
            'storage_key' => 'test/' . Str::uuid() . '.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
        ]);

        $report = DB::transaction(function () use ($admin, $category, $media) {
            $report = Report::create([
                'user_id' => $admin->id,
                'category_id' => $category->id,
                'title' => 'Laporan menunggu moderasi',
                'description' => 'Deskripsi laporan untuk uji status.',
                'latitude' => -0.5022,
                'longitude' => 117.1537,
                'moderation_status' => 'pending_review',
                'publication_status' => 'unpublished',
                'resolution_status' => 'not_started',
            ]);

            ReportImage::create([
                'report_id' => $report->id,
                'media_file_id' => $media->id,
                'display_order' => 0,
                'is_primary' => true,
            ]);

            return $report;
        });

        return [$report, $admin];
    }
}
