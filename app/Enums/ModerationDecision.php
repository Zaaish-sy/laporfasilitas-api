<?php

namespace App\Enums;

use App\Models\Report;

enum ModerationDecision: string
{
    case Approve = 'approve';
    case Reject = 'reject';
    case RequestRevision = 'request_revision';
    case Hide = 'hide';
    case RecommendApprove = 'recommend_approve';
    case RecommendReject = 'recommend_reject';

    /** Decisions that move the report to a new status. Admin only. */
    public function changesStatus(): bool
    {
        return match ($this) {
            self::RecommendApprove, self::RecommendReject => false,
            default => true,
        };
    }

    public function requiresNotes(): bool
    {
        return match ($this) {
            self::Reject, self::RequestRevision => true,
            default => false,
        };
    }

    /**
     * Report columns written by this decision. Empty for recommendations.
     *
     * @return array<string, mixed>
     */
    public function statusChanges(): array
    {
        return match ($this) {
            self::Approve => [
                'moderation_status' => 'approved',
                'publication_status' => 'published',
                'resolution_status' => 'awaiting_action',
                'published_at' => now(),
            ],
            self::Reject => ['moderation_status' => 'rejected'],
            self::RequestRevision => ['moderation_status' => 'needs_revision'],
            self::Hide => ['publication_status' => 'hidden'],
            self::RecommendApprove, self::RecommendReject => [],
        };
    }

    /** Reason written to the status history. Free-text moderator notes stay in moderation_reviews. */
    public function historyReason(): string
    {
        return match ($this) {
            self::Approve => 'Disetujui dan dipublikasikan oleh moderator',
            self::Reject => 'Ditolak oleh moderator',
            self::RequestRevision => 'Dikembalikan kepada pelapor untuk direvisi',
            self::Hide => 'Disembunyikan dari publik oleh admin',
            self::RecommendApprove, self::RecommendReject => '',
        };
    }

    public function isAllowedFor(Report $report): bool
    {
        return match ($this) {
            self::Hide => $report->moderation_status === 'approved'
                && $report->publication_status === 'published',
            default => $report->moderation_status === 'pending_review',
        };
    }
}
