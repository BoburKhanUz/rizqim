<?php

return [

    // Entering a stock receipt from a photo of an invoice (App\Domain\StockPhoto, docs/STOCK_PHOTO.md). Off until the
    // switch is on, the service has its key and model (config/ai.php), and the store has the flag `stock_photo`.
    'photo' => [
        'enabled' => (bool) env('STOCK_PHOTO_ENABLED', false),
        // claude: the Claude API; fake: a fixed answer for tests, e2e and a local demo (never in production)
        'reader' => env('STOCK_PHOTO_READER') ?: 'claude',
        'effort' => env('STOCK_PHOTO_EFFORT') ?: 'medium',
        // Seconds for one photo, both tries together. Below the job's 140 s and the `reports` worker's 150 s
        'timeout' => min(125, max(10, (int) (env('STOCK_PHOTO_TIMEOUT') ?: 120))),
        'max_tokens' => 32000,
        // Where the pictures lie: a disk nobody reads without this application
        'disk' => env('STOCK_PHOTO_DISK') ?: 'local',
        'keep_days' => 30,
        // What one restaurant and the whole platform may ask for in a day, and one import in all (photos taken again too)
        'store_per_day' => (int) (env('STOCK_PHOTO_STORE_PER_DAY') ?: 10),
        'platform_per_day' => (int) (env('STOCK_PHOTO_PLATFORM_PER_DAY') ?: 100),
        'readings_per_import' => 12,
        // A photo whose reading began this long ago and never ended counts as failed; one that no worker took, after the second
        'stuck_minutes' => 10,
        'queued_minutes' => 30,
    ],

];
