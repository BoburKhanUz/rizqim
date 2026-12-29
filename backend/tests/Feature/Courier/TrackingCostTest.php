<?php

namespace Tests\Feature\Courier;

use App\Domain\Realtime\RevisionHooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use ReflectionProperty;
use Tests\TestCase;

/** Phase 7, K3-S5 (docs/PHASE7_PLAN.md 7.5): what tracking costs PostgreSQL on the requests everybody waits for: nothing. */
class TrackingCostTest extends TestCase
{
    use RefreshDatabase;
    use TrackingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        // What is remembered for so many seconds (permissions, `last_used_at`) does not run out on a slow machine
        $this->freezeTime();
        $this->setUpCourierApp();
    }

    /**
     * RevisionHooks remembers an order's row for two seconds of wall clock, which no test clock moves: on a slow machine it ran out
     * between two requests, and the read of the row by its key went from `sync` to `delivered`. In production every request is a process
     * that remembers nothing yet: so is every one that is counted here, and it does not run out within one.
     */
    private function asANewProcess(): void
    {
        $this->app->forgetInstance(RevisionHooks::class);
        (new ReflectionProperty(RevisionHooks::class, 'parentsAt'))->setValue($this->app->make(RevisionHooks::class), PHP_FLOAT_MAX);
    }

    public function test_tracking_adds_no_statement_to_the_hot_requests(): void
    {
        // The first day fills the caches
        $this->day();
        $off = $this->day();
        $this->assertSame(0, $this->geo->asked, 'switched off, redis-geo is not asked');
        $this->gps();
        $this->day();
        $on = $this->day();
        $this->assertGreaterThan(0, $this->geo->asked);
        // The store's flag, read once by the staff's two lists and twice when a shift starts; the courier's requests on the road cost what they did
        $this->assertSame(['shift/start' => 2, 'live' => 1, 'board' => 1], array_filter(array_combine(array_keys($on), array_map(fn (int $now, int $before) => $now - $before, $on, $off))));
    }

    /** The server's switch on, this store's off: a poll that hears "nothing changed" costs what it did before, and locks nothing. */
    public function test_a_store_that_is_not_tracked_pays_nothing(): void
    {
        $poll = function (): array {
            $phone = $this->phone($this->courier);
            $this->startShift($phone, ['takeover' => true])->assertOk();
            $etag = $this->api($phone, 'GET', 'me')->assertOk()->headers->get('ETag');
            $this->asANewProcess();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->api($phone, 'GET', 'me', [], ['If-None-Match' => $etag])->assertStatus(304);
            $log = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();

            return $log;
        };
        $this->gps(false, false);
        $poll();
        $off = $poll();
        $this->gps(true, false);
        $poll();
        $on = $poll();
        $this->assertSame([], array_filter($on, fn (string $query) => str_contains($query, 'for update')));
        $this->assertCount(count($off), $on);
    }

    /** @return array<string, int> request => statements */
    private function day(): array
    {
        $count = [];
        $ask = function (string $name, callable $request) use (&$count) {
            $this->asANewProcess();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $request()->assertOk();
            $count[$name] = count(DB::getQueryLog());
            DB::disableQueryLog();
        };
        $phone = $this->phone($this->courier);
        $staff = fn (string $path) => $this->staffGet($path);
        $ask('shift/start', fn () => $this->startShift($phone));
        $delivery = $this->assigned();
        $ask('me', fn () => $this->api($phone, 'GET', 'me'));
        $ask('deliveries', fn () => $this->api($phone, 'GET', 'deliveries'));
        $ask('accept', fn () => $this->api($phone, 'POST', "deliveries/{$delivery->uuid}/accept"));
        $ask('sync', fn () => $this->sync($phone, [$this->op('picked_up', $delivery)]));
        $ask('live', fn () => $staff('dispatch/couriers/live'));
        $ask('board', fn () => $staff('dispatch/deliveries'));
        $ask('orders', fn () => $this->customerGet('orders'));
        $ask('delivered', fn () => $this->sync($phone, [$this->op('delivered', $delivery)]));
        $ask('shift/end', fn () => $this->api($phone, 'POST', 'shift/end'));

        return $count;
    }

    private function staffGet(string $path): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->actingAs($this->owner, 'sanctum')->getJson("/api/v1/{$path}");
    }

    private function customerGet(string $path): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->actingAs($this->customer, 'sanctum')->getJson("/api/v1/{$path}");
    }
}
