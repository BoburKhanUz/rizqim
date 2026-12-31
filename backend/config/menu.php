<?php

/*
| P1-21: menu model settings (docs/MENU.md).
*/

$defaultDisk = env('FILESYSTEM_DISK') === 's3' ? 's3' : 'public';

return [

    'images' => [
        // Where product and category images go. "s3" needs the S3 adapter (league/flysystem-aws-s3-v3) installed; while
        // it is missing, images fall back to the public disk (App\Services\Catalog\MenuImageService::disk()).
        'disk' => env('MENU_IMAGE_DISK') ?: $defaultDisk,
        // The stored original is resized to at most this width and saved as WebP
        'max_width' => 1200,
        'quality' => 80,
        // Thumbnails made by App\Jobs\GenerateMenuImageThumbnails (width in px)
        'thumbnails' => [
            'sm' => 160,
            'md' => 480,
        ],
        'queue' => env('MENU_IMAGE_QUEUE', 'default'),
    ],

    'idempotency' => [
        // How long a stored response is replayed for the same Idempotency-Key
        'ttl_hours' => (int) env('IDEMPOTENCY_TTL_HOURS', 24),
        // How long a repeat waits for the first request with its key to finish before answering 409
        'wait_seconds' => (int) env('IDEMPOTENCY_WAIT_SECONDS', 10),
        // A key still marked in progress after this long belongs to a request that died; the next one may take it
        'lock_seconds' => 60,
    ],

    // Entering a menu from photos (App\Domain\MenuPhoto, docs/MENU_PHOTO.md). Off until the switch is on, the
    // service has its key and model (config/ai.php), and the store has the flag `menu_photo`.
    'photo' => [
        'enabled' => (bool) env('MENU_PHOTO_ENABLED', false),
        // claude: the Claude API; fake: a fixed answer for tests, e2e and a local demo (never in production)
        'reader' => env('MENU_PHOTO_READER') ?: 'claude',
        'effort' => env('MENU_PHOTO_EFFORT') ?: 'medium',
        // Seconds for one photo, both tries together. Below the job's 280 s and the `photos` worker's 300 s
        'timeout' => min(240, max(10, (int) (env('MENU_PHOTO_TIMEOUT') ?: 240))),
        'max_tokens' => 32000,
        // Where the pictures lie: a disk nobody reads without this application
        'disk' => env('MENU_PHOTO_DISK') ?: 'local',
        'keep_days' => 30,
        // What one restaurant and the whole platform may ask for in a day, and one import in all (photos taken again too)
        'store_per_day' => (int) (env('MENU_PHOTO_STORE_PER_DAY') ?: 5),
        'platform_per_day' => (int) (env('MENU_PHOTO_PLATFORM_PER_DAY') ?: 50),
        'readings_per_import' => 16,
        // A photo whose reading began this long ago and never ended counts as failed. One that no worker took does so when the line
        // stands still, that is when no photo of the platform has begun for `still_minutes` (App\Domain\Ai\PhotoLine; longer than
        // one reading takes); in a line that moves, after `queued_minutes`. The alert `photos_queue_age` goes by the same two
        'stuck_minutes' => 10,
        'still_minutes' => 10,
        'queued_minutes' => 60,
    ],

];
