<?php

namespace App\Services\Reports;

use App\Enums\ModerationDecision;
use App\Exceptions\InvalidStatusTransitionException;
use App\Exceptions\VersionConflictException;
use App\Models\AuditLog;
use App\Models\ModerationReview;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ModerateReportService
{
    public function __construct(private readonly ChangeReportStatusService $changeStatus) {}

    /**
     * Applies one moderation decision. The report status (and its history, written by
     * database triggers), the moderation review, and the audit log are committed or
     * rolled back together. Authorization is the caller's responsibility.
     *
     * @return array{Report, ModerationReview}
     */
    public function handle(
        string $reportId,
        User $reviewer,
        ModerationDecision $decision,
        ?string $notes,
        ?int $expectedVersion = null,
    ): array {
        return DB::transaction(function () use ($reportId, $reviewer, $decision, $notes, $expectedVersion) {
            $report = Report::query()->lockForUpdate()->findOrFail($reportId);

            if ($expectedVersion !== null && (int) $report->version !== $expectedVersion) {
                throw new VersionConflictException();
            }

            if (! $decision->isAllowedFor($report)) {
                throw new InvalidStatusTransitionException();
            }

            if ($decision->changesStatus()) {
                $report = $this->changeStatus->handle(
                    $report->id,
                    $reviewer,
                    $decision->statusChanges(),
                    $decision->historyReason($notes),
                    (int) $report->version,
                );
            }

            $review = ModerationReview::create([
                'report_id' => $report->id,
                'reviewer_id' => $reviewer->id,
                'decision' => $decision->value,
                'notes' => $notes,
            ]);

            // Status changes are already audited by ChangeReportStatusService.
            if (! $decision->changesStatus()) {
                AuditLog::create([
                    'actor_id' => $reviewer->id,
                    'action' => 'report.moderation_recommended',
                    'entity_type' => 'report',
                    'entity_id' => $report->id,
                    'before_data' => null,
                    'after_data' => ['decision' => $decision->value, 'review_id' => $review->id],
                ]);
            }

            return [$report, $review];
        });
    }
}
