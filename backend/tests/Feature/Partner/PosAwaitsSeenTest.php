<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Alerts\OrderAlerts;
use App\Domain\Partner\Enums\OrderAlertAckVia;
use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8): `awaits_seen` of GET /pos/orders?scope=open: a paid online order accepted
 * itself, its alarm rings the phones, and the till shows "Ko'rdim" until somebody has seen it. No key at any other time.
 */
class PosAwaitsSeenTest extends TestCase
{
    use AlertEngineFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAlarm();
    }

    public function test_a_row_asks_to_be_seen_while_nobody_has_seen_it_and_has_no_such_key_otherwise(): void
    {
        $rings = $this->paid();
        $missed = $this->paid();
        $seen = $this->paid();
        $late = $this->paid();
        $gone = $this->paid();
        $this->alertOf($missed)->update(['state' => OrderAlertState::EXPIRED, 'closed_at' => now(), 'next_ring_at' => null]);
        $this->see($seen);
        $this->alertOf($late)->update(['state' => OrderAlertState::EXPIRED, 'closed_at' => now(), 'next_ring_at' => null]);
        $this->see($late);
        $this->alertOf($gone)->update(['state' => OrderAlertState::VOID, 'closed_at' => now(), 'next_ring_at' => null]);
        // A cash order somebody accepted: its alarm asked for a decision. And one whose decision is somehow still open
        $cash = $this->placed();
        $this->setStatus($cash, $this->manager, 'accepted')->assertOk();
        $undecided = $this->makeOrder(OrderStatus::ACCEPTED);
        $this->alert([], $undecided);
        $quiet = $this->makeOrder(OrderStatus::ACCEPTED);

        $rows = collect($this->open($this->manager)->assertOk()->json('data'))->keyBy('uuid');
        $this->assertCount(8, $rows);
        foreach ([[$rings, true], [$missed, true], [$seen, false], [$late, false], [$gone, false], [$cash, false], [$undecided, false], [$quiet, false]] as $i => [$order, $awaits]) {
            $row = $rows[$order->uuid];
            $this->assertSame($awaits, array_key_exists('awaits_seen', $row), "order {$i}");
            $this->assertSame($awaits ? true : null, $row['awaits_seen'] ?? null, "order {$i}");
        }

        // The other lists do not have it
        $this->placed();
        $this->assertArrayNotHasKey('awaits_seen', $this->open($this->manager, null, 'incoming')->assertOk()->json('data.0'));
    }

    public function test_another_store_and_another_branch_are_not_there(): void
    {
        $other = $this->makeStore('Other Burger');
        $this->partnerApp(true, $other);
        $branch = $this->makeBranch($other, 'Theirs');
        $stranger = $this->makeStaff(UserRole::MANAGER, $branch, $other);
        $theirs = $this->paid(['store_id' => $other->id, 'branch_id' => $branch->id]);
        $second = $this->paid(['branch_id' => $this->otherBranch->id]);
        $mine = $this->makeOrder(OrderStatus::ACCEPTED);

        $this->assertSame([[$mine->uuid, null]], $this->marks($this->manager));
        $this->assertSame([[$theirs->uuid, true]], $this->marks($stranger));
        $this->assertSame([[$second->uuid, true]], $this->marks($this->owner, "&branch_id={$this->otherBranch->id}"));
    }

    public function test_it_costs_no_query_and_does_not_look_at_the_flag(): void
    {
        $order = $this->makeOrder(OrderStatus::ACCEPTED, ['payment_method' => 'click', 'payment_status' => 'paid']);
        $this->open($this->manager);
        $asked = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->open($this->manager)->assertOk();
            DB::disableQueryLog();

            return array_column(DB::getQueryLog(), 'query');
        };
        $without = $asked();
        $this->alert(['kind' => OrderAlertKind::SEEN], $order);
        $with = $asked();
        $this->assertSame([[$order->uuid, true]], $this->marks($this->manager));
        $this->assertSame(count($without), count($with));
        $this->assertCount(1, preg_grep('/order_alerts/', $with), 'inside the list\'s own query');
        $this->assertSame([], preg_grep('/"features"/', $with));
        // The key stays as long as the alarm waits, whatever became of the flag
        $this->partnerApp(false);
        $this->assertSame([[$order->uuid, true]], $this->marks($this->manager));
    }

    /** The list answers 304 by the branch's revision: an alarm that opens, ends or is seen elsewhere has to move it. */
    public function test_a_till_that_holds_the_list_is_told_when_somebody_else_saw_the_order(): void
    {
        $order = $this->makeOrder(OrderStatus::ACCEPTED, ['payment_method' => 'click', 'payment_status' => 'paid']);
        $etag = $this->fresh(null, $order, false);

        $alert = $this->alert(['kind' => OrderAlertKind::SEEN], $order);
        $etag = $this->fresh($etag, $order, true);
        // A ring is nothing the till shows
        $alert->update(['rings_sent' => 1, 'next_ring_at' => now()->addSeconds(30)]);
        $this->open($this->manager, $etag)->assertStatus(304);

        // On a phone
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/staff/alerts/{$alert->id}/ack")->assertOk();
        $etag = $this->fresh($etag, $order, false);

        // In the panel and by the Telegram button, both by OrderAlerts; an expired alarm too
        foreach ([OrderAlertAckVia::WEB, OrderAlertAckVia::TELEGRAM] as $via) {
            $next = $this->paid();
            $etag = $this->fresh($etag, $next, true);
            $this->alertOf($next)->update(['state' => OrderAlertState::EXPIRED, 'closed_at' => now(), 'next_ring_at' => null]);
            $etag = $this->fresh($etag, $next, true);
            app(OrderAlerts::class)->see($this->alertOf($next)->id, $this->owner, $via);
            $etag = $this->fresh($etag, $next, false);
        }
    }

    /** A 200 for who holds $etag, with or without the mark on $order; then a 304 for who holds the new one. */
    private function fresh(?string $etag, Order $order, bool $awaits): string
    {
        $answer = $this->open($this->manager, $etag)->assertOk();
        $row = collect($answer->json('data'))->firstWhere('uuid', $order->uuid);
        $this->assertNotNull($row);
        $this->assertSame($awaits, array_key_exists('awaits_seen', $row));
        $new = (string) $answer->headers->get('ETag');
        $this->assertNotSame('', $new);
        $this->open($this->manager, $new)->assertStatus(304);

        return $new;
    }

    /** An order paid online that accepted itself, its alarm ringing. */
    private function paid(array $over = []): Order
    {
        $order = $this->makeOrder(OrderStatus::ACCEPTED, $over + ['payment_method' => 'click', 'payment_status' => 'paid']);
        $this->alert(['kind' => OrderAlertKind::SEEN], $order);

        return $order;
    }

    private function see(Order $order): void
    {
        app(OrderAlerts::class)->see($this->alertOf($order)->id, $this->owner, OrderAlertAckVia::PARTNER_APP);
    }

    /** @return list<array{string, bool|null}> */
    private function marks(User $who, string $query = ''): array
    {
        return array_map(fn (array $row) => [$row['uuid'], $row['awaits_seen'] ?? null], $this->open($who, null, 'open' . $query)->assertOk()->json('data'));
    }

    private function open(User $who, ?string $etag = null, string $scope = 'open'): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($who, 'sanctum')->withHeaders($etag !== null ? ['If-None-Match' => $etag] : [])->getJson("/api/v1/pos/orders?scope={$scope}");
    }
}
