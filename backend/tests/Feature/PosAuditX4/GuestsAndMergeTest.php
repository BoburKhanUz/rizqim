<?php

namespace Tests\Feature\PosAuditX4;

use App\Domain\Pos\Billing\BillStatus;
use App\Models\OrderBill;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\PosHallFixtures;
use Tests\TestCase;

/**
 * Audit au3 LOWs: (b) the guests' choy-non follows what the order already got, not the last change of the count:
 * 4 → 2 → 4 guests adds nothing the second time; (c) merging an order away voids its open bills.
 */
class GuestsAndMergeTest extends TestCase
{
    use PosHallFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosHall();
    }

    /**
     * @return array{tea: int|float, bread: int|float}  the choy-non on the order (voided lines too)
     */
    private function choyNon(int $orderId): array
    {
        $sum = fn (int $variantId) => OrderItem::where('order_id', $orderId)->where('product_variant_id', $variantId)->get()->sum(fn (OrderItem $item) => (float) $item->getRawOriginal('quantity'));

        return ['tea' => $sum((int) $this->tea->id), 'bread' => $sum((int) $this->bread->id)];
    }

    public function test_guests_leaving_and_coming_back_get_no_second_choy_non(): void
    {
        $this->choyNonRule();
        $order = $this->openedOrder($this->openPos($this->waiter, $this->room, 4));
        $this->assertSame(['tea' => 2.0, 'bread' => 4.0], $this->choyNon($order->id));

        $guests = function (int $count) use ($order) {
            return $this->pos($this->waiter, 'POST', "/pos/orders/{$order->uuid}/guests", ['version' => $order->refresh()->version, 'guests_count' => $count])->assertOk();
        };

        // 4 → 2: nothing is taken off; 2 → 4: the four already have theirs
        $guests(2);
        $guests(4);
        $this->assertSame(['tea' => 2.0, 'bread' => 4.0], $this->choyNon($order->id));

        // 4 → 6: only the two who joined
        $guests(6);
        $this->assertSame(['tea' => 3.0, 'bread' => 6.0], $this->choyNon($order->id));

        // 6 → 3 → 7: one more than the six ever served
        $guests(3);
        $guests(7);
        $this->assertSame(['tea' => 4.0, 'bread' => 7.0], $this->choyNon($order->id));

        // A bread the waiter added by hand is not the guests' choy-non: the next guest still gets theirs
        $this->pos($this->waiter, 'POST', "/pos/orders/{$order->uuid}/rounds", ['version' => $order->refresh()->version, 'items' => [$this->line($this->bread, 2)]])->assertOk();
        $guests(8);
        $this->assertSame(['tea' => 4.0, 'bread' => 10.0], $this->choyNon($order->id));
    }

    public function test_merging_an_order_away_voids_its_open_bills(): void
    {
        $target = $this->openedOrder($this->openPos($this->cashier, $this->room, 4, ['items' => [$this->line($this->tea, 2)]]));
        $source = $this->openedOrder($this->openPos($this->cashier, $this->table, 3, ['items' => [$this->line($this->shashlik, 5)]]));
        // A bill made on the till (not printed: a printed one locks the order against a merge)
        $this->pos($this->cashier, 'POST', "/pos/orders/{$source->uuid}/bills", ['version' => $source->version, 'mode' => 'single'])->assertCreated();
        $bill = OrderBill::where('order_id', $source->id)->sole();
        $this->assertSame(BillStatus::OPEN, $bill->status);

        $this->pos($this->cashier, 'POST', "/pos/orders/{$target->uuid}/merge", ['version' => $target->refresh()->version, 'source_uuid' => $source->uuid, 'source_version' => $source->refresh()->version])->assertOk();

        $bill->refresh();
        $this->assertSame(BillStatus::VOID, $bill->status);
        $this->assertNotNull($bill->voided_at);
        // The merged order bills everything on one bill
        $this->pos($this->cashier, 'POST', "/pos/orders/{$target->uuid}/bills", ['version' => $target->refresh()->version, 'mode' => 'single'])
            ->assertCreated()->assertJsonPath('data.bills.0.subtotal', '100000.00');
    }
}
