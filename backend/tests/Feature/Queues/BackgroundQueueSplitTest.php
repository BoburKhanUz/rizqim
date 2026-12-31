<?php

namespace Tests\Feature\Queues;

use App\Enums\RecipeTarget;
use App\Jobs\AggregateFunnelJob;
use App\Jobs\CostSoldLines;
use App\Jobs\ReadMenuPhoto;
use App\Jobs\ReadStockPhoto;
use App\Jobs\RefreshCampaignStatsJob;
use App\Jobs\SendOrderReport;
use App\Jobs\SendOwnerDailyReport;
use App\Jobs\SnapshotKeshbekJob;
use App\Services\Admin\Monitoring\QueueInspector;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Costing\Sweep\SoldLineFixtures;
use Tests\TestCase;

/**
 * Wave S: the five-minute cost and stock sweep has a queue of its own (`sweep`, worker `queue-sweep`), apart from the
 * owners' nightly reports and the rollups on `reports` (worker `queue-reports`): a night of reports at hundreds of
 * stores no longer makes the sweeps wait. The nightly reports keep their spread (reports.daily.rate_per_second).
 */
class BackgroundQueueSplitTest extends TestCase
{
    use RefreshDatabase;
    use SoldLineFixtures;

    public function test_the_sweep_job_goes_to_the_sweep_queue_and_the_reports_stay_on_reports(): void
    {
        $this->assertSame('sweep', config('queue.sweep.queue'));
        $this->assertSame('sweep', CostSoldLines::queueName());
        $this->assertSame('sweep', (new CostSoldLines(7))->queue);
        // A repair by hand and the nightly catch-up (a window) are sweeps too
        $this->assertSame('sweep', (new CostSoldLines(7, '2026-12-01 00:00:00'))->queue);

        $this->assertSame('reports', (new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, 7, '2026-12-01', 1))->queue);
        $this->assertSame('reports', (new SendOrderReport(1, 2, 'today', null, null, 100, \Carbon\CarbonImmutable::now()))->queue);
        $this->assertSame('reports', (new AggregateFunnelJob('2026-12-01'))->queue);
        $this->assertSame('reports', (new RefreshCampaignStatsJob('2026-12-01', 1))->queue);
        $this->assertSame('reports', (new SnapshotKeshbekJob)->queue);
    }

    public function test_the_queue_names_follow_the_configuration_and_an_empty_name_falls_back(): void
    {
        config(['queue.sweep.queue' => 'costing']);
        $this->assertSame('costing', (new CostSoldLines(7))->queue);
        // Both on one queue again (a server without the sweep worker: SWEEP_QUEUE=reports)
        config(['queue.sweep.queue' => 'reports']);
        $this->assertSame('reports', (new CostSoldLines(7))->queue);
        config(['queue.sweep.queue' => '']);
        $this->assertSame('sweep', (new CostSoldLines(7))->queue);
    }

    public function test_the_scheduled_command_pushes_onto_the_sweep_queue_only(): void
    {
        $this->setUpCostedMenu();
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 200, 'g']]);
        Queue::fake();

        $this->artisan('costing:sweep')->expectsOutputToContain('1 store(s) queued')->assertSuccessful();

        Queue::assertPushedOn('sweep', CostSoldLines::class);
        Queue::assertPushed(CostSoldLines::class, 1);
        $this->assertCount(0, Queue::pushed(CostSoldLines::class, fn (CostSoldLines $job) => $job->queue !== 'sweep'));
        $this->assertSame([CostSoldLines::class], array_keys(Queue::pushedJobs()));

        // The nightly catch-up is a sweep too
        $this->artisan('costing:sweep --catch-up')->assertSuccessful();
        $this->assertCount(2, Queue::pushed(CostSoldLines::class, fn (CostSoldLines $job) => $job->queue === 'sweep'));
    }

    public function test_the_schedule_still_runs_the_sweep_every_five_minutes_and_the_reports_dispatcher_every_minute(): void
    {
        $events = collect(app(Schedule::class)->events())->keyBy(fn ($event) => trim((string) preg_replace('/^.*artisan(\'|")?\s+/', '', (string) $event->command)));

        $this->assertSame('*/5 * * * *', $events['costing:sweep']->expression);
        $this->assertSame('17 4 * * *', $events['costing:sweep --catch-up']->expression);
        $this->assertSame('* * * * *', $events['reports:dispatch-daily']->expression);
    }

    public function test_the_nightly_reports_keep_their_five_a_second_spread(): void
    {
        $this->assertSame(5, config('reports.daily.rate_per_second'));
    }

    /**
     * Review S1: a queue hands a reserved job to another worker `retry_after` seconds after it was taken. The default
     * (180 s, sized for SendOrderReport's 120 s) is shorter than a sweep may run (CostSoldLines::$timeout, 240 s): with
     * two sweep workers a long run was taken a second time, failed with MaxAttemptsExceeded (tries 1) and gave its
     * unique lock back. The sweep worker reads through a connection of its own (`sweep`: the default connection's
     * settings, the same Redis or table, a longer retry_after).
     */
    public function test_the_sweep_connection_keeps_a_reserved_job_longer_than_the_job_and_its_worker_may_run(): void
    {
        $timeout = (new CostSoldLines(7))->timeout;
        $retryAfter = config('queue.connections.sweep.retry_after');
        $this->assertIsInt($retryAfter);
        $this->assertGreaterThanOrEqual($timeout + 30, $retryAfter);
        $this->assertSame('sweep', (new CostSoldLines(7))->connection);
        // A repair by hand too
        $this->assertSame('sweep', (new CostSoldLines(7, '2026-12-01 00:00:00'))->connection);

        // The worker of the compose file reads that connection, and its own --timeout lies between the two
        $compose = (string) file_get_contents(base_path('../docker-compose.yml'));
        $this->assertSame(1, preg_match('/^  queue-sweep:\n(?:    .*\n)*?    command: \[(.+)\]$/m', $compose, $match));
        $command = array_map(fn (string $part) => trim($part, ' "'), explode(',', $match[1]));
        $this->assertSame(['queue:work', 'sweep'], array_slice($command, array_search('queue:work', $command, true), 2));
        $this->assertContains('--queue=sweep', $command);
        $workerTimeout = (int) substr((string) collect($command)->first(fn (string $part) => str_starts_with($part, '--timeout=')), 10);
        $this->assertGreaterThan($timeout, $workerTimeout);
        $this->assertGreaterThanOrEqual($workerTimeout + 30, $retryAfter);
    }

    public function test_the_sweep_connection_is_the_default_one_with_its_own_retry_after(): void
    {
        $load = function (array $env): array {
            $before = [];
            foreach ($env as $name => $value) {
                $before[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];
                $_ENV[$name] = $_SERVER[$name] = $value;
            }
            try {
                return require config_path('queue.php');
            } finally {
                foreach ($before as $name => [$envValue, $serverValue]) {
                    if ($envValue === null) {
                        unset($_ENV[$name]);
                    } else {
                        $_ENV[$name] = $envValue;
                    }
                    if ($serverValue === null) {
                        unset($_SERVER[$name]);
                    } else {
                        $_SERVER[$name] = $serverValue;
                    }
                }
            }
        };

        // Production: Redis. Same Redis connection, same lists (queues:<name>), pushed after the commit like the rest
        $redis = $load(['QUEUE_CONNECTION' => 'redis']);
        $this->assertEquals(['retry_after' => 300] + $redis['connections']['redis'], $redis['connections']['sweep']);
        $this->assertSame(180, $redis['connections']['redis']['retry_after']);
        $this->assertTrue($redis['connections']['sweep']['after_commit']);

        // The fallback (QUEUE_CONNECTION=database): the same jobs table
        $database = $load(['QUEUE_CONNECTION' => 'database', 'SWEEP_QUEUE_RETRY_AFTER' => '420']);
        $this->assertEquals(['retry_after' => 420] + $database['connections']['database'], $database['connections']['sweep']);

        // Never below what the job needs, whatever the env says
        $this->assertSame(300, $load(['QUEUE_CONNECTION' => 'redis', 'SWEEP_QUEUE_RETRY_AFTER' => '60'])['connections']['sweep']['retry_after']);

        // The suite itself: sync, the job runs in place
        $this->assertSame('sync', config('queue.connections.sweep.driver'));
    }

    /**
     * Reading a photo (App\Jobs\ReadMenuPhoto, ReadStockPhoto) takes up to four minutes and a menu is eight of them: a queue and a worker of
     * their own, so that no evening report waits. In order: the reader's limit, the job's, the worker's, the time to stop, and
     * only then would the queue hand the photo to somebody else.
     */
    public function test_photos_are_read_on_a_queue_of_their_own_with_time_for_a_dense_page(): void
    {
        $job = new ReadMenuPhoto(1, 7);
        $stock = new ReadStockPhoto(1, 7);
        foreach ([$job, $stock] as $one) {
            $this->assertSame(['photos', 'photos'], [$one->connection, $one->queue]);
            $this->assertSame([1, $job->timeout], [$one->tries, $one->timeout]);
        }

        $compose = (string) file_get_contents(base_path('../docker-compose.yml'));
        $this->assertSame(1, preg_match('/^  queue-photos:\n((?:    .*\n)+)/m', $compose, $service));
        $this->assertStringContainsString('"queue:work", "photos", "--queue=photos"', $service[1]);
        $this->assertStringContainsString('"--tries=1"', $service[1]);
        $this->assertSame(1, preg_match('/"--timeout=(\d+)"/', $service[1], $worker));
        $this->assertSame(1, preg_match('/stop_grace_period: (\d+)s/', $service[1], $stop));
        foreach (['docker-compose.images.yml', 'docker-compose.staging.yml'] as $file) {
            $this->assertMatchesRegularExpression('/^  queue-photos:$/m', (string) file_get_contents(base_path("../{$file}")), $file);
        }

        // Two workers, the number in the file itself: `up -d` of the next deploy would undo a --scale by hand
        $this->assertStringContainsString("deploy:\n      replicas: \${QUEUE_PHOTOS_WORKERS:-2}\n", $service[1]);
        $this->assertStringNotContainsString('container_name', $service[1]);

        $reader = config('menu.photo.timeout');
        $this->assertSame([240, 240], [$reader, config('stock.photo.timeout')]);
        $steps = [$reader, $job->timeout, (int) $worker[1], (int) $stop[1], config('queue.connections.photos.retry_after')];
        foreach (array_slice($steps, 1) as $i => $step) {
            $this->assertGreaterThanOrEqual($steps[$i] + 10, $step, implode(' < ', $steps));
        }
        $this->assertGreaterThanOrEqual((int) $worker[1] + 30, config('queue.connections.photos.retry_after'));
        // One worker busy with a reading of full length is no line that stands still
        $this->assertGreaterThan((int) $stop[1], config('menu.photo.still_minutes') * 60);
        // A reading that is still going is not yet taken for a lost one
        $this->assertGreaterThan(config('queue.connections.photos.retry_after'), min(config('menu.photo.stuck_minutes'), config('stock.photo.stuck_minutes')) * 60);
    }

    public function test_the_reader_never_gets_more_time_than_its_job(): void
    {
        foreach (['menu', 'stock'] as $kind) {
            $name = strtoupper($kind) . '_PHOTO_TIMEOUT';
            $_ENV[$name] = $_SERVER[$name] = '900';
            try {
                $this->assertLessThanOrEqual((new ReadMenuPhoto(1, 7))->timeout - 30, (require config_path("{$kind}.php"))['photo']['timeout']);
            } finally {
                unset($_ENV[$name], $_SERVER[$name]);
            }
        }
    }

    public function test_monitoring_lists_the_background_queues(): void
    {
        $names = app(QueueInspector::class)->names();
        $this->assertContains('photos', $names);
        $this->assertContains('sweep', $names);
        $this->assertContains('reports', $names);
        $this->assertContains('default', $names);
    }
}
