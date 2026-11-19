<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A media file may be attached to only one report.
     * This database constraint closes the race condition that application-level
     * whereDoesntHave() checks alone cannot prevent under concurrent requests.
     */
    public function up(): void
    {
        $hasDuplicates = DB::table('laporfasilitas.report_images')
            ->select('media_file_id')
            ->groupBy('media_file_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicates) {
            throw new RuntimeException(
                'Cannot add report_images_media_file_uq: duplicate media_file_id values already exist. ' .
                'Review duplicate report-image attachments before rerunning this migration.'
            );
        }

        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS report_images_media_file_uq ' .
            'ON laporfasilitas.report_images (media_file_id)'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS laporfasilitas.report_images_media_file_uq');
    }
};
