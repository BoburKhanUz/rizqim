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

    // Entering a menu from photos (App\Domain\MenuPhoto, docs/MENU_PHOTO.md). Off until the switch is on, the reader has
    // a key and a model, and the store has the flag `menu_photo`.
    'photo' => [
        'enabled' => (bool) env('MENU_PHOTO_ENABLED', false),
        // claude: the Claude API; fake: a fixed answer for tests, e2e and a local demo (never in production)
        'reader' => env('MENU_PHOTO_READER') ?: 'claude',
        'api_key' => env('MENU_PHOTO_API_KEY'),
        // The exact model, no default: without it the feature is off
        'model' => env('MENU_PHOTO_MODEL'),
        'effort' => env('MENU_PHOTO_EFFORT') ?: 'medium',
        // Another address of the same API (a proxy); empty: the official one
        'base_url' => env('MENU_PHOTO_BASE_URL') ?: 'https://api.anthropic.com',
        // Seconds for one photo, both tries together. Below the job's 140 s and the `reports` worker's 150 s
        'timeout' => min(125, max(10, (int) (env('MENU_PHOTO_TIMEOUT') ?: 120))),
        'connect_timeout' => 10,
        'max_tokens' => 32000,
        // Where the pictures lie: a disk nobody reads without this application
        'disk' => env('MENU_PHOTO_DISK') ?: 'local',
        'keep_days' => 30,
        // What one restaurant and the whole platform may ask for in a day, and one import in all (photos taken again too)
        'store_per_day' => (int) (env('MENU_PHOTO_STORE_PER_DAY') ?: 5),
        'platform_per_day' => (int) (env('MENU_PHOTO_PLATFORM_PER_DAY') ?: 50),
        'readings_per_import' => 16,
        // A photo whose reading began this long ago and never ended counts as failed; one that no worker took, after the second
        'stuck_minutes' => 10,
        'queued_minutes' => 30,
    ],

];
