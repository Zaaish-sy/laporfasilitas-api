<?php

namespace App\Support;

/** Indonesian wording for the status codes the dashboard shows. An unknown code is shown as it is. */
final class ReportStatusLabels
{
    public static function moderation(?string $status): string
    {
        return match ($status) {
            'pending_review' => 'Menunggu review',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'needs_revision' => 'Perlu revisi',
            default => (string) $status,
        };
    }

    public static function publication(?string $status): string
    {
        return match ($status) {
            'unpublished' => 'Belum terbit',
            'published' => 'Terbit',
            'hidden' => 'Disembunyikan',
            default => (string) $status,
        };
    }

    public static function resolution(?string $status): string
    {
        return match ($status) {
            'not_started' => 'Belum dimulai',
            'awaiting_action' => 'Menunggu tindakan',
            'in_progress' => 'Sedang ditangani',
            'awaiting_confirmation' => 'Menunggu konfirmasi',
            'resolved' => 'Selesai',
            'reopened' => 'Dibuka kembali',
            default => (string) $status,
        };
    }

    public static function decision(?string $decision): string
    {
        return match ($decision) {
            'approve' => 'Disetujui',
            'reject' => 'Ditolak',
            'request_revision' => 'Diminta revisi',
            'hide' => 'Disembunyikan',
            'unhide' => 'Dipulihkan ke publik',
            'recommend_approve' => 'Direkomendasikan setuju',
            'recommend_reject' => 'Direkomendasikan tolak',
            default => (string) $decision,
        };
    }
}
