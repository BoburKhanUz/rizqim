<?php

namespace Tests\Redis;

use App\Domain\Partner\Alerts\AlertQueue;
use App\Domain\Partner\Alerts\Jobs\RingOrderAlert;
use App\Domain\Partner\Alerts\OrderAlerts;
use App\Services\Admin\Monitoring\QueueInspector;
use Illuminate\Support\Facades\Queue;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.3): the order alarm pushes over a connection of its own with short timeouts
 * (AlertQueue). It must be the same queue to everybody else: the ordinary worker takes the job, a delay is kept, and
 * the monitoring sees it.
 */
class AlertQueueRedisTest extends RedisTestCase
{
    public function test_the_alarms_jobs_come_to_the_ordinary_worker_at_their_time(): void
    {
        config(['partner.alerts.queue' => 'alerts']);
        $alerts = app(OrderAlerts::class);
        $this->assertTrue($alerts->dispatch(new RingOrderAlert(41)));
        $this->assertTrue($alerts->dispatch((new RingOrderAlert(42))->delay(now()->addSeconds(30))));
        $this->assertSame([2, 2], [Queue::connection()->size('alerts'), Queue::connection(AlertQueue::CONNECTION)->size('alerts')]);

        $now = Queue::connection('redis')->pop('alerts');
        $this->assertNotNull($now);
        $this->assertSame(RingOrderAlert::class, $now->resolveName());
        $this->assertStringContainsString('"alertId";i:41', $now->payload()['data']['command']);
        $now->fire(); // no such alert: nothing to do, and nothing left behind
        $this->assertSame([true, false], [$now->isDeleted(), $now->hasFailed()]);
        $this->assertNull(Queue::connection('redis')->pop('alerts'), 'the other one waits');

        $this->travel(31)->seconds();
        $later = Queue::connection('redis')->pop('alerts');
        $this->assertStringContainsString('"alertId";i:42', $later?->payload()['data']['command'] ?? '');
        $later->delete();
        $this->travelBack();
        $this->assertNull(app(QueueInspector::class)->oldestAgeSeconds('alerts'));
    }
}
