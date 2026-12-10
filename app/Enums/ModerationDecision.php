<?php

namespace App\Enums;

use App\Models\Report;

enum ModerationDecision: string
{
    case Approve = 'approve';
    case Reject = 'reject';
    case RequestRevision = 'request_revision';
    case Hide = 'hide';
    case Unhide = 'unhide';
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
            self::Unhide => ['publication_status' => 'published'],
            self::RecommendApprove, self::RecommendReject => [],
        };
    }

    /**
     * Reason written to the status history. Approving and hiding keep a fixed sentence and their
     * notes stay in moderation_reviews. Rejecting and asking for a revision are addressed to the
     * report's author, who can only read the history, so for those the moderator's notes are the reason.
     */
    public function historyReason(?string $notes = null): string
    {
        return match ($this) {
            self::Approve => 'Disetujui dan dipublikasikan oleh moderator',
            self::Reject => self::notesOr($notes, 'Ditolak oleh moderator'),
            self::RequestRevision => self::notesOr($notes, 'Dikembalikan kepada pelapor untuk direvisi'),
            self::Hide => 'Disembunyikan dari publik oleh admin',
            self::Unhide => 'Dipulihkan ke publik oleh admin',
            self::RecommendApprove, self::RecommendReject => '',
        };
    }

    /** Notes are required for these decisions, so the fixed sentence is only a safety net. */
    private static function notesOr(?string $notes, string $fallback): string
    {
        $notes = trim((string) $notes);

        return $notes === '' ? $fallback : $notes;
    }

    public function isAllowedFor(Report $report): bool
    {
        return match ($this) {
            self::Hide => $report->moderation_status === 'approved'
                && $report->publication_status === 'published',
            self::Unhide => $report->moderation_status === 'approved'
                && $report->publication_status === 'hidden',
            default => $report->moderation_status === 'pending_review',
        };
    }
}
