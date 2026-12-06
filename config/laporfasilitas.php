<?php

return [
    'media_disk' => env('LAPORFASILITAS_MEDIA_DISK', 'supabase'),
    'media_max_kb' => 4096,
    'rate_limits' => [
        // Per user. Separate from report creation so a revision never uses up the create allowance.
        'report_resubmit_per_hour' => (int) env('RATE_LIMIT_REPORT_RESUBMIT_PER_HOUR', 5),
    ],
    'ai' => [
        // Do not dispatch a database-queue job until a real worker is deployed.
        'dispatch_enabled' => (bool) env('AI_DISPATCH_ENABLED', false),
        'endpoint' => env('COMPUTER_VISION_URL'),
        'token' => env('COMPUTER_VISION_TOKEN'),
        'timeout' => (int) env('COMPUTER_VISION_TIMEOUT', 45),
        // Draft threshold only. Calibrate against a labeled validation dataset before use.
        'confidence_threshold' => (float) env('AI_CONFIDENCE_THRESHOLD', 0.80),
    ],
];
