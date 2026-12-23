<?php
// Kit-only wrapper of the `reports` queue worker (server.sh, RT=1; the compose service `queue-reports`):
//   php php/rt/reports-worker.php queue:work redis --queue=reports ...
// It runs the real `queue:work` in this process, with two additions that change nothing in what a job does to the database:
// 1. a Telegram sink: api.telegram.org is answered here with `{"ok":true}` (Http::fake) and a dummy bot token is set
//    for THIS process only, so the nightly owner report (App\Jobs\SendOwnerDailyReport) goes all the way through its
//    report, its profit message and its stock message instead of stopping at the first black-holed send;
// 2. one JSON line per job into $SCALE_JOBS_LOG: job class, store id, start (epoch ms), wall ms, SQL statements and
//    SQL ms, and the time spent waiting for the store's stock ledger lock (the pg_advisory_xact_lock statements of
//    App\Domain\Pos\Stock\StockLedger::locked), which load.mjs reads for its `sweep` and `nightly` scenarios.
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

$backend = getenv('BACKEND') ?: dirname(__DIR__, 4) . '/backend';
require $backend . '/vendor/autoload.php';
$app = require $backend . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

config(['services.telegram.bot_token' => 'scale-sink']);
Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200)]);

$log = getenv('SCALE_JOBS_LOG') ?: null;
$job = null;
DB::listen(function ($query) use (&$job) {
    if ($job === null) {
        return;
    }
    $job['stmts']++;
    $job['sql_ms'] += $query->time;
    if (str_contains($query->sql, 'pg_advisory_xact_lock')) {
        $job['lock_calls']++;
        $job['lock_ms'] += $query->time;
        $job['lock_max_ms'] = max($job['lock_max_ms'], $query->time);
    }
});
$events = $app->make('events');
$events->listen(JobProcessing::class, function (JobProcessing $event) use (&$job) {
    $body = (string) ($event->job->payload()['data']['command'] ?? '');
    $job = [
        'job' => class_basename($event->job->resolveName()),
        'store_id' => preg_match('/"storeId";i:(\d+)/', $body, $m) === 1 ? (int) $m[1] : null,
        'window' => str_contains($body, '"from";N;') || !str_contains($body, '"from"') ? null : 'from',
        'start_ms' => (int) round(microtime(true) * 1000), 't0' => hrtime(true),
        'stmts' => 0, 'sql_ms' => 0.0, 'lock_calls' => 0, 'lock_ms' => 0.0, 'lock_max_ms' => 0.0,
        'http' => count(Http::recorded()),
    ];
});
$done = function (string $status) use (&$job, $log) {
    if ($job === null) {
        return;
    }
    $row = $job;
    $job = null;
    $row['wall_ms'] = round((hrtime(true) - $row['t0']) / 1e6, 1);
    $row['telegram'] = count(Http::recorded()) - $row['http'];
    $row['sql_ms'] = round($row['sql_ms'], 1);
    $row['lock_ms'] = round($row['lock_ms'], 2);
    $row['lock_max_ms'] = round($row['lock_max_ms'], 2);
    $row['status'] = $status;
    unset($row['t0'], $row['http']);
    if ($log !== null) {
        file_put_contents($log, json_encode($row) . "\n", FILE_APPEND | LOCK_EX);
    }
};
$events->listen(JobProcessed::class, fn (JobProcessed $event) => $done($event->job->isReleased() ? 'released' : 'done'));
$events->listen(JobFailed::class, fn () => $done('failed'));

exit($kernel->handle(new Symfony\Component\Console\Input\ArgvInput($argv), new Symfony\Component\Console\Output\ConsoleOutput));
