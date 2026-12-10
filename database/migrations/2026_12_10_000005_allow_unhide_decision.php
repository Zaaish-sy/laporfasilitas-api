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
        $this->replaceDecisionConstraint(self::WITH_UNHIDE, validateExistingRows: true);
    }

    /**
     * The old list goes back as NOT VALID: it applies to new rows only, so rows that already use
     * 'unhide' stay as they are. A rollback must neither fail (the test suite rolls back after
     * every test) nor delete history.
     */
    public function down(): void
    {
        $this->replaceDecisionConstraint(self::WITHOUT_UNHIDE, validateExistingRows: false);
    }

    /** Looks the old constraint up by its content, so its generated name does not matter. */
    private function replaceDecisionConstraint(string $allowed, bool $validateExistingRows): void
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
        ADD CONSTRAINT moderation_reviews_decision_check CHECK (decision IN (__ALLOWED__)) __NOT_VALID__;
END
$$;
SQL;

        DB::unprepared(str_replace(
            ['__ALLOWED__', '__NOT_VALID__'],
            [$allowed, $validateExistingRows ? '' : 'NOT VALID'],
            $sql,
        ));
    }
};