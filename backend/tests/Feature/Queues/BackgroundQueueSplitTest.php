<?php

namespace Tests\Feature\Queues;

use App\Enums\RecipeTarget;
use App\Jobs\AggregateFunnelJob;
use App\Jobs\CostSoldLines;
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

    public function test_monitoring_lists_both_background_queues(): void
    {
        $names = app(QueueInspector::class)->names();
        $this->assertContains('sweep', $names);
        $this->assertContains('reports', $names);
        $this->assertContains('default', $names);
    }
}
