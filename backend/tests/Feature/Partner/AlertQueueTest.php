<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Alerts\Jobs\RingOrderAlert;
use App\Domain\Partner\Alerts\Jobs\SendAlertRing;
use App\Domain\Partner\Alerts\OrderAlerts;
use App\Domain\Partner\Enums\OrderAlertAckVia;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Support\ClockQueue;
use Tests\TestCase;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.4): the alarm on a queue with real delays: jobs that come late, early, twice or never,
 * a worker that is behind, a queue that is gone and a push service that refuses. The phone rings on in each.
 */
class AlertQueueTest extends TestCase
{
    use AlertEngineFixtures;
    use RefreshDatabase;

    private ClockQueue $queue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAlarm();
        config(['broadcasting.default' => 'null']);
        $this->queue = ClockQueue::install();
    }

    private function at(int $seconds): Carbon
    {
        return $this->start->copy()->addSeconds($seconds);
    }

    /** @return list<int> the seconds after the start at which rings were handed to FCM */
    private function ringTimes(): array
    {
        return OrderAlertDelivery::query()->rings()->sent()->orderBy('id')->get()->map(fn (OrderAlertDelivery $row) => (int) $this->start->diffInSeconds($row->sent_at))->all();
    }

    /** @return list<int> the seconds until each waiting step */
    private function steps(): array
    {
        return array_values(array_map(fn (array $job) => $job[1], array_filter($this->queue->waiting(), fn (array $job) => $job[0] === 'RingOrderAlert')));
    }

    public function test_with_a_worker_in_time_it_rings_every_thirty_seconds_to_the_end(): void
    {
        $this->ready($this->manager);
        $order = $this->placed();
        $this->assertSame([], $this->ringTimes(), 'nothing rings in the checkout itself');
        $this->queue->run($this->at(599));
        $this->assertSame(range(0, 570, 30), $this->ringTimes());
        $this->assertSame([1], $this->steps(), 'one step waits, never more');
        $this->queue->run($this->at(700));
        $this->assertSame(OrderAlertState::EXPIRED, $this->alertOf($order)->state);
        $this->assertSame([], $this->queue->waiting());
        $this->assertSame([], $this->queue->failures);
    }

    public function test_a_step_is_queued_before_its_sends(): void
    {
        $this->ready($this->manager);
        $this->placed();
        $this->queue->pushed = [];
        $this->queue->acceptThenDie = 1; // the queue goes away right after the first job of the step
        $this->queue->run($this->at(1));
        $this->assertSame([RingOrderAlert::class], $this->queue->pushed);
        $this->queue->down = false;
        $this->queue->run($this->at(35));
        $this->assertSame([30], $this->ringTimes(), 'one ring lost, not the alarm');
    }

    public function test_a_step_that_runs_a_little_early_is_put_back_to_its_time(): void
    {
        $this->ready($this->manager);
        $this->placed();
        $this->queue->run($this->at(27));
        $this->queue->runNow(RingOrderAlert::class);
        $this->assertSame([0], $this->ringTimes());
        $this->assertSame([3], $this->steps());
        $this->queue->run($this->at(29));
        $this->queue->runNow(RingOrderAlert::class);
        $this->assertSame([1], $this->steps());
        $this->queue->run($this->at(60));
        $this->assertSame([0, 30, 60], $this->ringTimes());
        $this->assertSame([30], $this->steps(), 'and still one chain');
    }

    public function test_a_second_step_of_the_same_alert_does_not_start_a_second_chain(): void
    {
        $this->ready($this->manager);
        $alert = $this->alertOf($this->placed());
        foreach ([10, 28, 30, 45] as $second) {
            $this->queue->run($this->at($second));
            RingOrderAlert::dispatch($alert->id);
        }
        $this->queue->run($this->at(300));
        $this->assertSame(range(0, 300, 30), $this->ringTimes());
        $this->assertSame([30], $this->steps());
    }

    public function test_a_lost_step_is_found_by_the_sweep(): void
    {
        $this->ready($this->manager);
        $this->placed();
        $this->queue->run($this->at(5));
        $this->queue->forget();
        $this->queue->run($this->at(60));
        $this->artisan('alerts:sweep')->assertSuccessful();
        $this->queue->run($this->at(100));
        $this->assertSame([0, 60, 90], $this->ringTimes());
    }

    public function test_a_ring_that_waited_too_long_is_dropped_and_a_new_one_goes_out_at_once(): void
    {
        $phone = $this->ready($this->manager);
        $alert = $this->alertOf($this->placed());
        $this->queue->run($this->at(29));
        Carbon::setTestNow($this->at(30));
        $this->queue->runNow(RingOrderAlert::class); // number 2 waits for a worker
        Carbon::setTestNow($this->at(66));
        $this->queue->runNow(SendAlertRing::class);

        $this->assertSame([0, 66], $this->ringTimes());
        $rows = OrderAlertDelivery::query()->where('device_id', $phone->id)->orderBy('seq')->get();
        $this->assertSame([[1, 'sent'], [2, 'dropped'], [3, 'sent']], $rows->map(fn (OrderAlertDelivery $row) => [$row->seq, $row->provider_status?->value])->all());
        $this->queue->run($this->at(100));
        $this->assertSame([0, 66, 90], $this->ringTimes(), 'on from there, one ring each (at 90 s the escalation has its own)');
        $this->assertSame([20], $this->steps());
        $this->assertSame(4, $alert->refresh()->rings_sent);
    }

    public function test_a_ring_overtaken_by_the_next_step_gives_the_phone_the_newer_number(): void
    {
        $phone = $this->ready($this->manager);
        $alert = $this->alertOf($this->placed());
        $this->queue->run($this->at(1));
        $alert->refresh()->update(['rings_sent' => 2]); // the step of another worker, whose own sends are still waiting
        SendAlertRing::dispatch($alert->id, $phone->id, $this->manager->id, 1, 1);
        OrderAlertDelivery::query()->delete();
        $this->queue->run($this->at(2));
        $this->assertSame([[1, 'dropped'], [2, 'sent']], OrderAlertDelivery::query()->orderBy('seq')->get()->map(fn (OrderAlertDelivery $row) => [$row->seq, $row->provider_status?->value])->all());
        SendAlertRing::dispatch($alert->id, $phone->id, $this->manager->id, 1, 2);
        $this->queue->run($this->at(3));
        $this->assertCount(2, $this->rung()[$phone->push_token], 'number 2 once');
    }

    public function test_a_stale_ring_of_someone_who_is_off_by_now_brings_no_new_one(): void
    {
        $this->ready($this->manager);
        $this->placed();
        $this->queue->run($this->at(29));
        Carbon::setTestNow($this->at(30));
        $this->queue->runNow(RingOrderAlert::class);
        OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->manager->id, 'mode' => 'off']);
        Carbon::setTestNow($this->at(66));
        $this->queue->runNow(SendAlertRing::class);
        $this->assertSame([0], $this->ringTimes());
    }

    public function test_a_stale_ring_of_an_answered_order_only_closes_the_alert(): void
    {
        $this->ready($this->manager);
        $order = $this->placed();
        $this->queue->run($this->at(29));
        Carbon::setTestNow($this->at(30));
        $this->queue->runNow(RingOrderAlert::class);
        $order->newQuery()->whereKey($order->id)->update(['status' => OrderStatus::ACCEPTED->value]); // its listener failed
        Carbon::setTestNow($this->at(66));
        $this->queue->runNow(SendAlertRing::class);
        $this->assertSame([0], $this->ringTimes());
        $this->assertSame(OrderAlertState::ACKED, $this->alertOf($order)->state);
    }

    /** The shared `default` queue on a busy evening: everything 40 seconds late, longer than a ring lives. */
    public function test_a_worker_that_is_always_forty_seconds_behind_still_rings(): void
    {
        $this->ready($this->manager);
        $this->queue->lag = 40;
        $this->placed();
        $this->queue->run($this->at(400));
        $times = $this->ringTimes();
        $this->assertNotSame([], $times);
        $this->assertLessThanOrEqual(80, $times[0]);
        $gaps = array_map(fn (int $later, int $earlier) => $later - $earlier, array_slice($times, 1), array_slice($times, 0, -1));
        $this->assertLessThanOrEqual(80, max($gaps), json_encode($times));
        $this->assertGreaterThanOrEqual(25, min($gaps), 'nor two at once: ' . json_encode($times));
        $this->assertLessThanOrEqual(4, count($this->steps()), 'the steps do not multiply');
    }

    // --- the flag goes off and comes back ------------------------------------------------------------------------------

    public function test_an_order_that_still_waits_rings_again_when_the_flag_comes_back(): void
    {
        config(['partner.alerts.sms.store_daily_limit' => 2]);
        $this->manager->forceFill(['phone_verified_at' => now()])->save();
        $phone = $this->ready($this->manager);
        $muted = $this->ready($this->makeStaff(UserRole::MANAGER, $this->branch), 'muted');
        $order = $this->placed();
        $old = $this->alertOf($order);
        app(\App\Domain\Partner\Alerts\AlertPhones::class)->mute($old, $muted, $muted->user);
        $this->queue->run($this->at(185));
        $this->assertCount(1, $this->sms);
        $rows = OrderAlertDelivery::query()->count();

        $this->partnerApp(false);
        $this->artisan('alerts:sweep')->assertSuccessful();
        $this->queue->run($this->at(215));
        $this->assertSame(OrderAlertState::VOID, $this->alertOf($order)->state);
        $this->artisan('alerts:sweep')->assertSuccessful();
        $this->assertSame(OrderAlertState::VOID, $this->alertOf($order)->state, 'the flag is off');

        $this->partnerApp(true);
        $before = count($this->pushes('ring'));
        $this->queue->run($this->at(240));
        $this->artisan('alerts:sweep')->assertSuccessful();
        $alert = $this->alertOf($order);
        $this->assertSame([OrderAlertState::RINGING, null, $rows], [$alert->state, $alert->closed_at, OrderAlertDelivery::query()->where('alert_id', $alert->id)->count()]);
        // The phone was told to stop the old id and remembers it
        $this->assertGreaterThan($old->id, $alert->id);
        $this->assertSame([$old->started_at->toJSON(), $old->ring_until->toJSON()], [$alert->started_at->toJSON(), $alert->ring_until->toJSON()]);
        $this->queue->run($this->at(241));
        $ring = array_slice($this->pushes('ring'), $before);
        $this->assertSame([[$phone->push_token, (string) $alert->id]], array_map(fn (array $message) => [$message['token'], $message['data']['alert_id']], $ring), 'and not the muted one');
        $this->artisan('alerts:sweep')->assertSuccessful();
        $this->queue->run($this->at(700));
        $this->assertSame(OrderAlertState::EXPIRED, $alert->refresh()->state, 'to the end of its first ten minutes');
        $this->assertCount(1, $this->sms, 'nobody is written to twice');
        $this->assertSame([], $this->queue->failures);

        $this->artisan('alerts:sweep')->assertSuccessful();
        $this->assertSame(OrderAlertState::EXPIRED, $this->alertOf($order)->state);
    }

    public function test_only_an_order_that_waits_within_its_ten_minutes_comes_back(): void
    {
        $this->ready($this->manager);
        [$canceled, $late] = [$this->placed(), $this->placed()];
        $this->queue->run($this->at(1));
        $this->partnerApp(false);
        $this->queue->run($this->at(31));
        $this->partnerApp(true);
        $canceled->update(['status' => OrderStatus::CANCELED]);
        $this->queue->run($this->at(600));
        $this->artisan('alerts:sweep')->assertSuccessful();
        foreach ([$canceled, $late] as $order) {
            $this->assertSame(OrderAlertState::VOID, $this->alertOf($order)->state);
            $this->assertNull(app(OrderAlerts::class)->reopen($order));
        }
    }

    // --- the queue is gone ------------------------------------------------------------------------------------------

    public function test_with_the_queue_gone_an_order_asks_it_once_not_once_per_phone(): void
    {
        foreach (range(1, 6) as $i) {
            $this->ready($this->makeStaff(UserRole::MANAGER, $this->branch), "p{$i}");
        }
        $order = $this->placed();
        $this->queue->run($this->at(1));
        $this->assertCount(6, $this->pushes('ring'));

        $this->queue->down = true;
        $order->update(['status' => OrderStatus::ACCEPTED]);
        $this->queue->refused = 0;
        app(OrderAlerts::class)->orderMoved($order, OrderAlertAckVia::UNKNOWN);
        $this->assertSame(OrderAlertState::ACKED, $this->alertOf($order)->state);
        $this->assertSame(1, $this->queue->refused);

        $new = $this->makeOrder(OrderStatus::NEW);
        $this->queue->refused = 0;
        app(OrderAlerts::class)->orderCreated($new);
        $this->assertSame(OrderAlertState::RINGING, $this->alertOf($new)->state);
        $this->assertSame(1, $this->queue->refused);
    }

    /** A Redis that takes the connection and never says a word (a frozen server, a firewall): PHP would wait a minute. */
    public function test_a_redis_that_does_not_answer_holds_the_accepting_of_an_order_for_seconds_at_most(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($server);
        foreach (range(1, 4) as $i) {
            $this->ready($this->makeStaff(UserRole::MANAGER, $this->branch), "p{$i}");
        }
        $order = $this->placed();
        $this->queue->run($this->at(1));
        $this->assertCount(4, $this->pushes('ring'));

        $port = (int) substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1);
        config(['queue.default' => 'redis', 'database.redis.default.host' => '127.0.0.1', 'database.redis.default.port' => $port]);
        $order->update(['status' => OrderStatus::ACCEPTED]);
        $patience = ini_set('default_socket_timeout', '12'); // so that a missing limit shows, and not after a minute
        $began = microtime(true);
        try {
            app(OrderAlerts::class)->orderMoved($order, OrderAlertAckVia::UNKNOWN);
        } finally {
            ini_set('default_socket_timeout', (string) $patience);
            config(['queue.default' => 'sync']);
            fclose($server);
        }
        $this->assertLessThan(6, microtime(true) - $began);
        $this->assertSame(OrderAlertState::ACKED, $this->alertOf($order)->state);
    }

    // --- the push service and the gateway refuse ----------------------------------------------------------------------

    /**
     * @return array<string, array{\Closure}>
     */
    public static function failures(): array
    {
        return [
            '500' => [fn () => Http::response(['error' => ['code' => 500, 'status' => 'INTERNAL']], 500)],
            '503' => [fn () => Http::response(['error' => ['code' => 503, 'status' => 'UNAVAILABLE']], 503)],
            '429' => [fn () => Http::response(['error' => ['code' => 429, 'status' => 'QUOTA_EXCEEDED']], 429, ['Retry-After' => '60'])],
            'timeout' => [fn () => fn () => throw new ConnectionException('cURL error 28: Operation timed out')],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('failures')]
    public function test_a_push_that_failed_is_not_repeated_but_followed_by_the_next_ring(\Closure $answer): void
    {
        $phone = $this->ready($this->manager);
        $asked = 0;
        Http::swap(new Factory());
        $this->app->forgetInstance(\App\Services\Push\FcmClient::class);
        $this->fakeFirebase(function ($request) use (&$asked, $answer) {
            $asked++;
            $fail = $answer();

            return $asked > 1 ? Http::response(['name' => 'projects/rizqim-test/messages/1']) : ($fail instanceof \Closure ? $fail() : $fail);
        });
        $this->placed();
        $this->queue->run($this->at(29));
        $this->assertSame(1, $asked, 'one attempt a ring');
        $this->queue->run($this->at(30));
        $this->assertSame(2, $asked);
        $this->assertSame([[1, 'retry'], [2, 'sent']], OrderAlertDelivery::query()->rings()->orderBy('seq')->get()->map(fn (OrderAlertDelivery $row) => [$row->seq, $row->provider_status?->value])->all());
        $this->assertNotNull($phone->refresh()->push_token, 'the token is not to blame');
        $this->assertNotNull($phone->alert_ready_at);
    }

    /** Whether the gateway charges for one it refused is not known here: it counts to the caps. */
    public function test_an_sms_the_gateway_refused_counts_and_is_not_repeated(): void
    {
        config(['partner.alerts.sms.store_daily_limit' => 1]);
        $asked = 0;
        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function () use (&$asked) {
            $asked++;

            return false;
        });
        $this->manager->forceFill(['phone_verified_at' => now()])->save();
        $this->placed();
        $this->queue->run($this->at(200));
        $this->assertSame(1, $asked);
        $this->assertSame('failed', OrderAlertDelivery::query()->where('channel', 'sms')->sole()->provider_status?->value);

        $this->placed();
        $this->queue->run($this->at(400));
        $this->assertSame(1, $asked, "the store's day is used up");
        $this->assertSame(['failed', 'dropped'], OrderAlertDelivery::query()->where('channel', 'sms')->orderBy('id')->get()->map(fn (OrderAlertDelivery $row) => $row->provider_status?->value)->all());
    }
}
