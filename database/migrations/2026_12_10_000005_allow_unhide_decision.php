<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const WITH_UNHIDE = "'recommend_approve', 'recommend_reject', 'request_revision', 'approve', 'reject', 'flag_duplicate', 'hide', 'unhide'";

    private const WITHOUT_UNHIDE = "'recommend_approve', 'recommend_reject', 'request_revision', 'approve', 'reject', 'flag_duplicate', 'hide'";

    /**
     * Restoring a hidden report is a new moderation decision, and moderation_reviews lists the
     * decisions it accepts. The status trigger already allows hidden -> published.
     */
    public function up(): void
    {
        $this->replaceDecisionConstraint(self::WITH_UNHIDE);
    }

    public function down(): void
    {
        // Rows that already use 'unhide' would break the old list. Stop rather than lose history.
        if (DB::table('laporfasilitas.moderation_reviews')->where('decision', 'unhide')->exists()) {
            throw new RuntimeException('Cannot roll back: moderation_reviews already holds unhide decisions.');
        }

        $this->replaceDecisionConstraint(self::WITHOUT_UNHIDE);
    }

    /** Looks the old constraint up by its content, so its generated name does not matter. */
    private function replaceDecisionConstraint(string $allowed): void
    {
        $sql = <<<'SQL'
DO $$
DECLARE
    existing record;
BEGIN
    FOR existing IN
        SELECT conname FROM pg_constraint
        WHERE conrelid = 'laporfasilitas.moderation_reviews'::regclass
          AND contype = 'c'
          AND pg_get_constraintdef(oid) LIKE '%recommend_approve%'
    LOOP
        EXECUTE format('ALTER TABLE laporfasilitas.moderation_reviews DROP CONSTRAINT %I', existing.conname);
    END LOOP;

    ALTER TABLE laporfasilitas.moderation_reviews
        ADD CONSTRAINT moderation_reviews_decision_check CHECK (decision IN (__ALLOWED__));
END
$$;
SQL;

        DB::unprepared(str_replace('__ALLOWED__', $allowed, $sql));
    }
};
