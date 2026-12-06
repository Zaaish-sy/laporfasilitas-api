<?php

namespace App\Support;

/** Limits shared by more than one request or service. One place, one number. */
final class ReportLimits
{
    /** Longest note a moderator or a reporter may write (moderation and resubmission). */
    public const NOTE_MAX = 2000;

    /** Photos allowed on one report. Matches the database CHECK on display_order (0..4). */
    public const MAX_IMAGES = 5;
}
