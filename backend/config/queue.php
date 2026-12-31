<?php

/*
| The `sweep` connection (wave S, review S1), built below from the default connection: the same Redis (or jobs table)
| and the same lists, so the health check and Monitoring read its queue as before; only `retry_after` differs. A queue
| hands a reserved job to another worker retry_after seconds after it was taken, and the default (180 s) is shorter than
| App\Jobs\CostSoldLines may run (240 s; the worker's --timeout is 250): with two sweep workers a long sweep was taken a
| second time, failed with MaxAttemptsExceeded and gave back its unique lock. Never below 300, whatever the env says.
| What counts is the connection the WORKER reads through (`queue:work sweep --queue=sweep`, compose `queue-sweep`).
*/
$sweepRetryAfter = max(300, (int) env('SWEEP_QUEUE_RETRY_AFTER', 300));

/*
| The `photos` connection, built the same way for the same reason: a photo may be read for 280 s (App\Jobs\ReadMenuPhoto;
| the worker's --timeout is 300, compose `queue-photos`), and nobody else may take it meanwhile.
*/
$photosRetryAfter = 360;

$queue = [

    /*
    |--------------------------------------------------------------------------
    | Default Queue Connection Name
    |--------------------------------------------------------------------------
    |
    | Laravel's queue supports a variety of backends via a single, unified
    | API, giving you convenient access to each backend using identical
    | syntax for each. The default queue connection is defined below.
    |
    */

    'default' => env('QUEUE_CONNECTION', 'database'),

    /*
    |--------------------------------------------------------------------------
    | Queue Connections
    |--------------------------------------------------------------------------
    |
    | Here you may configure the connection options for every queue backend
    | used by your application. An example configuration is provided for
    | each backend supported by Laravel. You're also free to add more.
    |
    | Drivers: "sync", "database", "beanstalkd", "sqs", "redis",
    |          "deferred", "background", "failover", "null"
    |
    */

    'connections' => [

        'sync' => [
            'driver' => 'sync',
        ],

        'database' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => env('DB_QUEUE_TABLE', 'jobs'),
            'queue' => env('DB_QUEUE', 'default'),
            // Must exceed the longest job timeout (SendOrderReport: 120 s), else a still-running job is handed to a second worker
            'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 180),
            'after_commit' => false,
        ],

        'beanstalkd' => [
            'driver' => 'beanstalkd',
            'host' => env('BEANSTALKD_QUEUE_HOST', 'localhost'),
            'queue' => env('BEANSTALKD_QUEUE', 'default'),
            'retry_after' => (int) env('BEANSTALKD_QUEUE_RETRY_AFTER', 90),
            'block_for' => 0,
            'after_commit' => false,
        ],

        'sqs' => [
            'driver' => 'sqs',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'prefix' => env('SQS_PREFIX', 'https://sqs.us-east-1.amazonaws.com/your-account-id'),
            'queue' => env('SQS_QUEUE', 'default'),
            'suffix' => env('SQS_SUFFIX'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            'after_commit' => false,
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => env('REDIS_QUEUE', 'default'),
            // Same rule as the database connection: longer than the longest job timeout (SendOrderReport: 120 s)
            'retry_after' => (int) env('REDIS_QUEUE_RETRY_AFTER', 180),
            'block_for' => null,
            // The database queue lives in the same Postgres as the order data, so a job pushed inside a transaction
            // only became visible to workers on commit and vanished on rollback. Redis has no such link: without this,
            // a worker could run a job before its transaction commits (stale rows) or after it rolled back.
            'after_commit' => true,
        ],

        'deferred' => [
            'driver' => 'deferred',
        ],

        'background' => [
            'driver' => 'background',
        ],

        'failover' => [
            'driver' => 'failover',
            'connections' => [
                'database',
                'deferred',
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Job Batching
    |--------------------------------------------------------------------------
    |
    | The following options configure the database and table that store job
    | batching information. These options can be updated to any database
    | connection and table which has been defined by your application.
    |
    */

    'batching' => [
        'database' => env('DB_CONNECTION', 'sqlite'),
        'table' => 'job_batches',
    ],

    /*
    |--------------------------------------------------------------------------
    | Failed Queue Jobs
    |--------------------------------------------------------------------------
    |
    | These options configure the behavior of failed queue job logging so you
    | can control how and where failed jobs are stored. Laravel ships with
    | support for storing failed jobs in a simple file or in a database.
    |
    | Supported drivers: "database-uuids", "dynamodb", "file", "null"
    |
    */

    'failed' => [
        'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        'database' => env('DB_CONNECTION', 'sqlite'),
        'table' => 'failed_jobs',
    ],

    /*
    |--------------------------------------------------------------------------
    | The cost and stock sweep's own queue (wave S)
    |--------------------------------------------------------------------------
    |
    | App\Jobs\CostSoldLines (`costing:sweep`, every five minutes: what the sold lines cost and what left the store
    | room) goes to this queue, served by a worker of its own (the compose service `queue-sweep`), so the owners'
    | nightly reports and the rollups on the `reports` queue (config('orders.reports.queue')) never make a sweep wait.
    | The worker reads through the `sweep` connection (top of this file: a longer retry_after than the default's).
    | SWEEP_QUEUE=reports (a server without the sweep worker) puts the jobs on `reports` again: `queue-reports` runs
    | them through the default connection, which is safe with ONE reports worker (nobody else takes a reserved job);
    | with more than one set REDIS_QUEUE_RETRY_AFTER (or DB_QUEUE_RETRY_AFTER) to 300 as well.
    | A queue nobody listens to keeps its jobs: no sale waits for them, but costs and stock stand still until a worker
    | of `--queue=<this name>` runs (Monitoring: "Sweep navbati kechikmoqda").
    |
    */

    'sweep' => [
        'queue' => env('SWEEP_QUEUE', 'sweep'),
        // The connection the job is pushed to and its worker reads through (connections.sweep, top of this file)
        'connection' => 'sweep',
    ],

    /*
    |--------------------------------------------------------------------------
    | Photos that are read (App\Domain\Ai)
    |--------------------------------------------------------------------------
    |
    | One dense page takes minutes, almost all of it waiting for an answer. Its own queue and worker (the compose service
    | `queue-photos`), so that neither the evening reports nor the sweep wait for somebody's menu. For every feature that reads
    | photos. How many at once: QUEUE_PHOTOS_WORKERS in the root .env (docker-compose.yml, two by default).
    |
    */

    'photos' => [
        'queue' => 'photos',
        'connection' => 'photos',
    ],

];

$default = $queue['connections'][$queue['default']] ?? $queue['connections']['database'];
$queue['connections']['sweep'] = ['retry_after' => $sweepRetryAfter] + $default;
$queue['connections']['photos'] = ['retry_after' => $photosRetryAfter] + $default;

return $queue;
