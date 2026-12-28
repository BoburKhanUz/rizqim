<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Enums\OrderAlertState;
use App\Models\Alert;
use App\Models\Store;
use App\Services\Admin\Monitoring\AlertEvaluator;
use App\Services\Admin\Monitoring\AlertKind;
use App\Services\Admin\Monitoring\Checks\QueueAgeCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\MonitoringFixtures;
use Tests\TestCase;

/**
 * Phase 8, H1-I (docs/PHASE8_PLAN.md 4.7): what the operator on duty is told of the alarm: that nobody answers
 * (`alerts_expired_spike`), and that its queue is behind (`alerts_queue_age`).
 */
class AlertMonitoringTest extends TestCase
{
    use MonitoringFixtures;
    use PartnerFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->setUpLifecycleStore();
    }

    private function open(AlertKind $kind): ?Alert
    {
        app(AlertEvaluator::class)->run();

        return Alert::query()->where('kind', $kind->value)->unresolved()->first();
    }

    private function expired(?Store $store = null, int $minutesAgo = 5): void
    {
        $order = $this->makeOrder(\App\Enums\OrderStatus::NEW, $store !== null ? ['store_id' => $store->id, 'branch_id' => null] : []);
        $closed = now()->subMinutes($minutesAgo);
        $this->alert([
            'state' => OrderAlertState::EXPIRED, 'next_ring_at' => null, 'started_at' => $closed->copy()->subMinutes(10), 'phone_ring_at' => $closed->copy()->subMinutes(10),
            'ring_until' => $closed, 'closed_at' => $closed, 'created_at' => $closed->copy()->subMinutes(10), 'tier' => 4,
        ], $order);
    }

    public function test_three_alarms_nobody_answered_warn_and_three_stores_are_critical(): void
    {
        $this->assertSame(['threshold' => 3, 'threshold_secondary' => 3, 'window_minutes' => 60], AlertKind::ALERTS_EXPIRED_SPIKE->defaults());
        $this->onlyRule(AlertKind::ALERTS_EXPIRED_SPIKE);
        $this->expired();
        $this->expired();
        $this->expired(minutesAgo: 61);
        $this->alert($this->acked());
        $this->assertNull($this->open(AlertKind::ALERTS_EXPIRED_SPIKE), 'two in the hour, one before it, one answered');

        $this->expired();
        $alert = $this->open(AlertKind::ALERTS_EXPIRED_SPIKE);
        $this->assertSame(['expired', 'warning'], [$alert?->subject_key, $alert?->severity]);
        $this->assertSame("Oxirgi 60 daqiqada 3 ta yangi buyurtma signaliga hech kim javob bermadi (1 ta ovqatxona)", $alert->title);
        $this->assertSame([3, 1, [['store_id' => $this->store->id, 'name' => 'Lifecycle Burger', 'alerts' => 3]]], [$alert->details['count'], $alert->details['store_count'], array_map(fn (array $row) => ['store_id' => $row['store_id'], 'name' => $row['name'], 'alerts' => $row['alerts']], $alert->details['stores'])]);

        foreach (['Ikkinchi', 'Uchinchi'] as $name) {
            $this->expired($this->makeStore($name));
        }
        $alert = $this->open(AlertKind::ALERTS_EXPIRED_SPIKE);
        $this->assertSame(['critical', 5, 3], [$alert?->severity, $alert->details['count'], $alert->details['store_count']]);

        $this->travel(61)->minutes();
        $this->assertNull($this->open(AlertKind::ALERTS_EXPIRED_SPIKE), 'an hour without one');
    }

    /** @return array<string, array{string}> */
    public static function queues(): array
    {
        return ['a queue of its own' => ['alerts'], 'the shared one' => ['default']];
    }

    #[DataProvider('queues')]
    public function test_the_alarms_queue_warns_at_two_minutes_and_is_critical_at_five(string $queue): void
    {
        config(['queue.default' => 'database', 'partner.alerts.queue' => $queue]);
        $this->onlyRule(AlertKind::ALERTS_QUEUE_AGE);
        $wait = fn (int $seconds, string $on) => DB::table('jobs')->insert(['queue' => $on, 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => time() - $seconds, 'created_at' => time() - $seconds]);
        $wait(180, $queue);
        $this->assertNull($this->open(AlertKind::ALERTS_QUEUE_AGE), 'no store has the app: an old job of the queue is no alarm that is late');

        $this->partnerApp(true);
        $alert = $this->open(AlertKind::ALERTS_QUEUE_AGE);
        $this->assertSame([$queue, 'warning'], [$alert?->subject_key, $alert?->severity]);
        $this->assertStringContainsString("Signal navbati ({$queue}) dagi eng eski vazifa 3 daqiqadan beri kutmoqda", $alert->title);
        $wait(301, $queue);
        $this->assertSame('critical', $this->open(AlertKind::ALERTS_QUEUE_AGE)?->severity);

        DB::table('jobs')->delete();
        $wait(110, $queue);
        $wait(500, 'reports');
        $this->assertNull($this->open(AlertKind::ALERTS_QUEUE_AGE));
        $this->assertSame((int) config('health.alerts_age_warn_minutes'), AlertKind::ALERTS_QUEUE_AGE->defaults()['threshold'], 'as /health');
    }

    /** The shared queue is not taken away from the rule that watches it for everybody else. */
    public function test_the_backlog_rule_leaves_only_a_queue_of_the_alarms_own(): void
    {
        config(['partner.alerts.queue' => 'default']);
        $this->assertNotContains('default', QueueAgeCheck::queues());
        config(['partner.alerts.queue' => 'broadcasts']);
        $this->assertNotContains('broadcasts', QueueAgeCheck::queues());
        config(['partner.alerts.queue' => 'alerts']);
        $this->assertContains('alerts', QueueAgeCheck::queues());
    }
}
