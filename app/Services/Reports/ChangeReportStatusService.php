<?php

namespace App\Services\Reports;

use App\Models\Report;
use App\Models\User;
use App\Services\ReportStatusContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ChangeReportStatusService
{
    private const ALLOWED_FIELDS = [
        'moderation_status',
        'publication_status',
        'resolution_status',
        'published_at',
    ];

    public function __construct(private readonly ReportStatusContext $statusContext) {}

    /**
     * Internal application service only. Never bind this directly to a client request.
     * PostgreSQL triggers validate transitions and append report_status_histories.
     */
    public function handle(
        string $reportId,
        User $actor,
        array $changes,
        string $reason,
        int $expectedVersion
    ): Report {
        $changes = array_intersect_key($changes, array_flip(self::ALLOWED_FIELDS));

        if ($changes === [] || trim($reason) === '') {
            throw new \InvalidArgumentException('At least one allowed change and a reason are required.');
        }

        return DB::transaction(function () use ($reportId, $actor, $changes, $reason, $expectedVersion) {
            $report = Report::query()->lockForUpdate()->findOrFail($reportId);

            if ((int) $report->version !== $expectedVersion) {
                throw new ConflictHttpException('Laporan telah berubah. Muat ulang sebelum mencoba kembali.');
            }

            $before = [
                'moderation_status' => $report->moderation_status,
                'publication_status' => $report->publication_status,
                'resolution_status' => $report->resolution_status,
                'version' => (int) $report->version,
            ];

            $this->statusContext->set($actor->id, $reason);

            $affected = Report::query()
                ->whereKey($reportId)
                ->where('version', $expectedVersion)
                ->update($changes);

            if ($affected !== 1) {
                throw new ConflictHttpException('Laporan telah berubah. Muat ulang sebelum mencoba kembali.');
            }

            $updated = Report::query()->findOrFail($reportId);

            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(),
                'actor_id' => $actor->id,
                'action' => 'report.status_changed',
                'entity_type' => 'report',
                'entity_id' => $reportId,
                'before_data' => json_encode($before, JSON_THROW_ON_ERROR),
                'after_data' => json_encode([
                    'moderation_status' => $updated->moderation_status,
                    'publication_status' => $updated->publication_status,
                    'resolution_status' => $updated->resolution_status,
                    'version' => (int) $updated->version,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            return $updated;
        });
    }
}
