<?php

namespace Tests\Unit;

use App\Services\Reports\ResubmitReportService;
use App\Support\ReportLimits;
use PHPUnit\Framework\TestCase;

/** The pure parts of a resubmission: the history reason and the display_order slots. */
class ResubmitReportServiceTest extends TestCase
{
    public function test_the_authors_note_is_the_reason_and_is_trimmed(): void
    {
        $this->assertSame('Foto sudut kiri sudah ditambah.', ResubmitReportService::historyReason("  Foto sudut kiri sudah ditambah.\n"));
    }

    public function test_a_missing_or_blank_note_falls_back_to_the_fixed_sentence(): void
    {
        $fixed = 'Pelapor memperbaiki laporan dan mengajukannya kembali.';

        $this->assertSame($fixed, ResubmitReportService::historyReason());
        $this->assertSame($fixed, ResubmitReportService::historyReason(null));
        $this->assertSame($fixed, ResubmitReportService::historyReason("  \n "));
    }

    public function test_new_photos_take_the_lowest_free_slots(): void
    {
        $this->assertSame([1, 2], ResubmitReportService::freeDisplayOrders([0], 2));
        $this->assertSame([1, 3], ResubmitReportService::freeDisplayOrders([0, 2, 4], 2));
    }

    public function test_slots_never_go_past_the_database_limit(): void
    {
        // The highest used slot is 4, yet there is still room: reuse the gaps, never use 5.
        $this->assertSame([1], ResubmitReportService::freeDisplayOrders([0, 4], 1));
        $this->assertSame([], ResubmitReportService::freeDisplayOrders([0, 1, 2, 3, 4], 1));
        $this->assertLessThan(ReportLimits::MAX_IMAGES, max(ResubmitReportService::freeDisplayOrders([], 5)));
    }

    public function test_nothing_to_add_needs_no_slots(): void
    {
        $this->assertSame([], ResubmitReportService::freeDisplayOrders([0], 0));
    }
}
