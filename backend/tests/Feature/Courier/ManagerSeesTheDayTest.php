<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Enums\StoreStatus;
use App\Models\User;
use App\Services\Admin\Customers\UserBlocking;
use App\Services\Admin\Stores\StoreActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\AdminSystem\AdminSystemFixtures;
use Tests\Feature\Courier\Cash\CashFixtures;
use Tests\TestCase;

/**
 * A courier's day as the manager's pages tell it (/dispatch/*): three orders at once paid for before they leave, one
 * delivered, one brought back, one lost; the courier app switched off in the middle of the day; the store suspended or a
 * person blocked with orders open. Nothing may stand still, and nobody's money may go missing from the page.
 */
class ManagerSeesTheDayTest extends TestCase
{
    use AdminSystemFixtures;
    use CashFixtures;
    use RefreshDatabase;

    private const PAY = ['pay_mode' => 'per_delivery', 'pay_amount' => '7000'];

    /** @return array{list: array<string, string>, held: list<string>, balance: string|null, held_sum: string|null, payout: string|null, busy: int} order => state */
    private function page(?User $courier = null): array
    {
        $courier ??= $this->courier;
        $rows = fn (string $query) => collect($this->dispatch($this->manager, 'GET', "deliveries{$query}")->assertOk()->json('data.deliveries'));
        $of = fn (string $path) => collect($this->dispatch($this->manager, 'GET', $path)->assertOk()->json('data'))->firstWhere('courier.id', $courier->id);
        [$cash, $live] = [$of('cash'), $of('couriers/live')];

        return [
            'list' => $rows('')->mapWithKeys(fn (array $row) => [$row['uuid'] => $row['state']])->all(),
            'held' => $rows('?held=1')->pluck('uuid')->sort()->values()->all(),
            'balance' => $cash['balance'] ?? null, 'held_sum' => $cash['held'] ?? null, 'payout' => $cash['max_payout'] ?? null, 'busy' => $live['active_deliveries'] ?? 0,
        ];
    }

    private function member(): User
    {
        return $this->makeMember(PlatformRole::SUPERADMIN);
    }

    private function switchApp(bool $on): void
    {
        $this->app['auth']->forgetGuards();
        $this->adminJson('PUT', "/system/feature-flags/courier_app/stores/{$this->store->id}", $this->superToken(), ['active' => $on, 'reason' => 'Sinov tugadi'])->assertOk();
    }

    private function orderStatus(Delivery $delivery, string $status): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->actingAs($this->manager->refresh(), 'sanctum')->postJson("/api/v1/orders/{$delivery->order->uuid}/status", ['status' => $status])->assertOk();
    }

    public function test_three_orders_paid_before_they_leave_one_delivered_one_back_one_lost(): void
    {
        $this->setUpCash('0', self::PAY);
        [$a, $b, $c] = array_map(fn (int $sum) => $this->accepted(null, ['total_price' => $sum]), [50000, 30000, 20000]);

        // Nothing leaves unpaid, and the page says what to ask for all three at once
        $refused = $this->act($this->phone, 'picked_up', $a);
        $this->assertSame(['rejected', 'cash_limit'], [$refused['status'], $refused['reason']]);
        $this->receive($this->courier, '100000')->assertOk();
        foreach ([$a, $b, $c] as $delivery) {
            $this->applied($this->phone, 'picked_up', $delivery);
        }
        $page = $this->page();
        $this->assertSame([3, '-100000.00', '100000.00', '0.00'], [$page['busy'], $page['balance'], $page['held_sum'], $page['payout']], 'their money covers the food: nothing to give back yet');

        $this->applied($this->phone, 'delivered', $a);
        $this->applied($this->phone, 'arrived', $b);
        $this->travel(601)->seconds();
        $this->applied($this->phone, 'failed', $b, ['reason' => 'absent']);
        $this->assertEquals([$b->uuid => 'failed', $c->uuid => 'picked_up'], $this->page()['list'], 'the delivered one is off the list');

        // Cancelled, and the food is still out: gone from the list of what is going on, but under "held" until it is back
        $this->dispatch($this->manager, 'POST', "deliveries/{$b->uuid}/resolve-failure", ['decision' => 'cancel'])->assertOk();
        $page = $this->page();
        $this->assertSame([[$c->uuid => 'picked_up'], collect([$b->uuid, $c->uuid])->sort()->values()->all(), 2], [$page['list'], $page['held'], $page['busy']]);
        $this->dispatch($this->manager, 'POST', "deliveries/{$b->uuid}/returned", ['result' => 'received'])->assertOk();
        $this->assertSame(['-50000.00', '20000.00', '30000.00'], [$this->page()['balance'], $this->page()['held_sum'], $this->page()['payout']], 'what they paid for the returned food is theirs again');

        $this->applied($this->phone, 'arrived', $c);
        $this->travel(601)->seconds();
        $this->applied($this->phone, 'failed', $c, ['reason' => 'refused']);
        $this->dispatch($this->manager, 'POST', "deliveries/{$c->uuid}/resolve-failure", ['decision' => 'cancel'])->assertOk();
        // Lost is said with a word about it
        $this->dispatch($this->manager, 'POST', "deliveries/{$c->uuid}/returned", ['result' => 'lost'])->assertStatus(422);
        $this->dispatch($this->manager, 'POST', "deliveries/{$c->uuid}/returned", ['result' => 'lost', 'note' => "To'kilib ketdi"])->assertOk();
        $page = $this->page();
        $this->assertSame([[], [], 0, '-30000.00', '0.00'], [$page['list'], $page['held'], $page['busy'], $page['balance'], $page['held_sum']]);

        $this->payout($this->courier, '30000')->assertOk();
        $this->assertSame(['handover:-100000.00', 'collected:50000.00', 'goods_lost:20000.00', 'payout:30000.00'], $this->lines());
        $this->proven();
        // Paid for the one that reached the customer
        // From an hour ago: the ten minutes waited above may have passed midnight
        [$from, $day] = [now('Asia/Tashkent')->subHour()->toDateString(), now('Asia/Tashkent')->toDateString()];
        $couriers = collect($this->dispatch($this->manager, 'GET', "earnings?from={$from}&to={$day}")->assertOk()->json('data.couriers'));
        // Every courier of the store is listed: only one of them delivered
        $earned = $couriers->sole(fn (array $row) => $row['deliveries'] > 0);
        $this->assertSame([$this->courier->id, '0.00'], [$earned['courier']['id'], (string) $couriers->reject(fn (array $row) => $row['deliveries'] > 0)->sole()['total']]);
        $this->assertSame([1, '7000.00', '7000.00'], [$earned['deliveries'], $earned['total'], $earned['unpaid']]);
    }

    public function test_the_app_goes_off_in_the_middle_of_the_day_and_comes_back(): void
    {
        $this->setUpCash('1000000', self::PAY);
        $unseen = $this->away();
        $waiting = $this->accepted();
        $under = $this->away();

        $this->switchApp(false);
        $this->sync($this->phone, [$this->op('delivered', $unseen)])->assertStatus(403)->assertJsonPath('data.reason', 'courier_app_off');
        // The orders go on in the old way
        $this->orderStatus($unseen, 'delivered');
        $this->orderStatus($waiting, 'on_the_way');
        $this->orderStatus($waiting, 'delivered');

        $this->switchApp(true);
        $page = $this->page();
        $this->assertSame([[$under->uuid => 'picked_up'], [$under->uuid], '0.00'], [$page['list'], $page['held'], $page['balance']]);
        // The cash of the food that left with the app on waits for a word of the manager
        $this->assertSame(['cash_unsettled:delivered'], $this->issues($unseen));
        $this->assertSame([], $this->issues($waiting->refresh()));
        $this->applied($this->phone, 'delivered', $under);
        $this->assertSame('50000.00', $this->page()['balance']);
        // Known: what was delivered while the app was off counts as a delivery and brings no pay
        $day = now('Asia/Tashkent')->toDateString();
        $couriers = collect($this->dispatch($this->manager, 'GET', "earnings?from={$day}&to={$day}")->assertOk()->json('data.couriers'));
        // Every courier of the store is listed: only one of them delivered
        $earned = $couriers->sole(fn (array $row) => $row['deliveries'] > 0);
        $this->assertSame([$this->courier->id, '0.00'], [$earned['courier']['id'], (string) $couriers->reject(fn (array $row) => $row['deliveries'] > 0)->sole()['total']]);
        $this->assertSame([3, '7000.00'], [$earned['deliveries'], $earned['total']]);
    }

    public function test_a_suspended_store_finishes_its_open_orders(): void
    {
        $this->setUpCash('1000000');
        $away = $this->away();
        $waiting = $this->accepted();
        $new = $this->deliveryOrder(OrderStatus::NEW);
        app(StoreActions::class)->suspend($this->store->refresh(), $this->member(), 'Tekshiruv');
        $this->assertSame(StoreStatus::SUSPENDED, $this->store->refresh()->status);

        $this->applied($this->phone, 'delivered', $away);
        $this->applied($this->phone, 'picked_up', $waiting);
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->actingAs($this->manager->refresh(), 'sanctum')->postJson("/api/v1/orders/{$new->uuid}/status", ['status' => 'accepted'])->assertOk();
        $this->receive($this->courier, '50000')->assertOk();
        $this->assertSame([[$waiting->uuid => 'picked_up'], '0.00'], [$this->page()['list'], $this->page()['balance']]);
    }

    public function test_a_blocked_couriers_orders_go_to_another_and_their_money_stays_on_the_page(): void
    {
        $this->setUpCash('1000000');
        $away = $this->away();
        $waiting = $this->accepted();
        app(UserBlocking::class)->block($this->courier->refresh(), $this->member(), 'Shikoyat');

        // Not picked up: free again. On the way: waits for the manager, marked
        $this->assertSame(['released', null], [$waiting->refresh()->state->value, $waiting->courier_id]);
        $this->assertTrue($this->shiftOf($this->courier)->needs_reassign);
        $this->assertSame('picked_up', $this->page()['list'][$away->uuid]);

        $this->dispatch($this->manager, 'POST', "deliveries/{$away->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
        $this->applied($this->theirs, 'picked_up', $away);
        $this->applied($this->theirs, 'delivered', $away);
        $this->assertSame(['0.00', '0.00'], [$this->balance(), $this->held()]);
        $this->assertNull($this->page()['balance'], 'nothing between them and the store: off the page');
        $this->assertSame('50000.00', $this->page($this->second)['balance']);
    }

    public function test_the_order_of_a_blocked_customer_is_still_delivered(): void
    {
        $this->setUpCash('1000000');
        $away = $this->away();
        app(UserBlocking::class)->block($this->customer->refresh(), $this->member(), 'Shikoyat');
        $this->assertSame([$away->uuid => 'picked_up'], $this->page()['list']);
        $this->applied($this->phone, 'delivered', $away);
        $this->assertSame('50000.00', $this->page()['balance']);
    }
}
