<?php

namespace Tests\Unit;

use App\Enums\ModerationDecision;
use PHPUnit\Framework\TestCase;

/** What each moderation decision writes as the reason of its status history event. */
class ModerationDecisionTest extends TestCase
{
    public function test_rejecting_and_asking_for_a_revision_use_the_notes_as_the_reason(): void
    {
        $this->assertSame('Foto kabur.', ModerationDecision::Reject->historyReason('Foto kabur.'));
        $this->assertSame('Tambahkan foto.', ModerationDecision::RequestRevision->historyReason('Tambahkan foto.'));
    }

    public function test_notes_are_trimmed(): void
    {
        $this->assertSame('Foto kabur.', ModerationDecision::Reject->historyReason("  Foto kabur.\n"));
    }

    public function test_missing_or_blank_notes_fall_back_to_the_fixed_sentence(): void
    {
        $this->assertSame('Ditolak oleh moderator', ModerationDecision::Reject->historyReason());
        $this->assertSame('Ditolak oleh moderator', ModerationDecision::Reject->historyReason('   '));
        $this->assertSame(
            'Dikembalikan kepada pelapor untuk direvisi',
            ModerationDecision::RequestRevision->historyReason(null),
        );
    }

    public function test_approving_and_hiding_keep_their_fixed_sentence_and_ignore_notes(): void
    {
        $this->assertSame(
            'Disetujui dan dipublikasikan oleh moderator',
            ModerationDecision::Approve->historyReason('Catatan internal'),
        );
        $this->assertSame(
            'Disembunyikan dari publik oleh admin',
            ModerationDecision::Hide->historyReason('Catatan internal'),
        );
    }

    public function test_recommendations_write_no_reason_at_all(): void
    {
        $this->assertSame('', ModerationDecision::RecommendApprove->historyReason('Setuju'));
        $this->assertSame('', ModerationDecision::RecommendReject->historyReason('Tolak'));
    }
}
