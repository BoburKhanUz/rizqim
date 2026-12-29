<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Realtime\RevisionHooks;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ReflectionProperty;
use Tests\Concerns\AsSchemaOwner;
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

    /**
     * The customer's page asks every 15 seconds: whatever the store and the courier have behind them, it reads the orders of today. As the
     * owner of the tables: nobody else can ANALYZE them.
     */
    #[AsSchemaOwner]
    public function test_a_poll_does_not_read_the_history(): void
    {
        $this->gps();
        $phone = $this->onShift();
        $given = $this->bring($phone, $this->assigned(), 'accepted');
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        $second = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->travel(5)->seconds();
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/dispatch/deliveries/{$given->uuid}/reassign", ['courier_id' => $second->id], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->history($delivery, 1500);
        $asked = [];
        DB::listen(function ($query) use (&$asked) {
            if (preg_match('/from "(deliveries|delivery_events)"/', $query->sql) === 1 && !str_starts_with($query->sql, 'EXPLAIN')) {
                $asked[] = [$query->sql, $query->bindings];
            }
        });
        $this->customerGet("orders/{$delivery->order->uuid}/tracking")->assertOk()->assertJsonPath('data.state', 'no_signal');
        $this->assertCount(3, $asked, 'the delivery, what went to somebody else, and the rest of the way');
        $read = 0;
        $walk = function (array $node) use (&$walk, &$read): void {
            if (isset($node['Relation Name'])) {
                $read += ($node['Actual Rows'] + ($node['Rows Removed by Filter'] ?? 0) + ($node['Rows Removed by Index Recheck'] ?? 0)) * $node['Actual Loops'];
            }
            array_map($walk, $node['Plans'] ?? []);
        };
        foreach ($asked as [$sql, $bindings]) {
            $walk(json_decode(DB::selectOne("EXPLAIN (ANALYZE, FORMAT JSON) {$sql}", $bindings)->{'QUERY PLAN'}, true)[0]['Plan']);
        }
        $this->assertLessThan(10, $read, json_encode($asked));
    }

    /** $count orders of the courier and of the store, delivered long ago; every tenth had gone from the courier to somebody else. */
    private function history(Delivery $like, int $count): void
    {
        $order = (array) DB::table('orders')->find($like->order_id);
        $row = (array) DB::table('deliveries')->find($like->id);
        $event = (array) DB::table('delivery_events')->where('type', 'reassigned')->first();
        unset($order['id'], $row['id'], $event['id']);
        $at = fn (int $i) => now()->subDays(60)->addMinutes($i);
        foreach (array_chunk(range(1, $count), 300) as $some) {
            DB::table('orders')->insert(array_map(fn (int $i) => ['uuid' => (string) Str::uuid(), 'notes' => 'old', 'short_code' => null, 'local_number' => null, 'queue_number' => null, 'external_id' => null, 'status' => 'delivered', 'created_at' => $at($i)] + $order, $some));
        }
        $orders = DB::table('orders')->where('notes', 'old')->orderBy('id')->pluck('id')->all();
        $others = User::factory()->count(5)->create(['role' => UserRole::COURIER, 'store_id' => $this->store->id])->modelKeys();
        foreach (array_chunk($orders, 300, true) as $some) {
            DB::table('deliveries')->insert(array_map(fn (int $i, int $id) => ['uuid' => (string) Str::uuid(), 'order_id' => $id, 'courier_id' => [$this->courier->id, ...$others][$i % 6], 'state' => 'delivered', 'cash_held_by' => null,
                'cash_held_amount' => null, 'assigned_at' => $at($i), 'accepted_at' => $at($i), 'picked_up_at' => $at($i), 'ended_at' => $at($i), 'completed_at' => $at($i), 'created_at' => $at($i)] + $row, array_keys($some), $some));
        }
        $old = DB::table('deliveries')->whereIn('order_id', $orders)->pluck('id')->all();
        foreach (array_chunk($old, 500, true) as $some) {
            DB::table('delivery_events')->insert(array_map(fn (int $i, int $id) => ['delivery_id' => $id, 'courier_id' => $this->courier->id, 'type' => $i % 10 === 0 ? 'reassigned' : 'picked_up', 'occurred_at' => $at($i)] + $event, array_keys($some), $some));
        }
        DB::unprepared('ANALYZE orders; ANALYZE deliveries; ANALYZE delivery_events');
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
