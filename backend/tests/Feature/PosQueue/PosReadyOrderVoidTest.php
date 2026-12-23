<?php

namespace Tests\Feature\PosQueue;

use App\Enums\KitchenItemStatus;
use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Wave R (pilot e2e finding): a counter order whose number is already "Tayyor" (`ready`) but that is not paid yet is
 * neither closed nor cancelled. A line of it is voided like any other sent line: reason, and orders.void_item or a
 * manager's approval. It was refused with 422 `order_closed`. Bills, payments and the close of such an order are as
 * they were; a paid (closed) order still takes no void.
 */
class PosReadyOrderVoidTest extends TestCase
{
    use PosQueueFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosQueue();
        $this->bootstrapQueue();
    }

    private function approvalToken(string $permission): string
    {
        return (string) $this->tillAs('POST', '/pos/approvals', ['permission' => $permission, 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN])
            ->assertCreated()->json('data.token');
    }

    /**
     * A takeaway of 2 x Shashlik and a tea, sent, every line bumped ready: the order is `ready` and unpaid.
     *
     * @return array{0: Order, 1: int, 2: int} the order, the shashlik line's id, the tea line's id
     */
    private function readyUnpaid(): array
    {
        $uuid = (string) $this->tillAs('POST', '/pos/orders', [
            'channel' => 'pos_takeaway',
            'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => 2], ['variant_id' => $this->tea->uuid, 'quantity' => 1]],
            'send' => true,
        ])->assertCreated()->json('data.uuid');
        $this->bumpAll($uuid);
        $order = Order::where('uuid', $uuid)->firstOrFail();
        $this->assertSame(OrderStatus::READY, $order->status);
        $this->assertNull($order->closed_at);
        $items = $order->items()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return [$order, $items[0], $items[1]];
    }

    public function test_a_line_of_a_ready_unpaid_counter_order_is_voided_with_a_managers_approval_and_the_rest_is_paid(): void
    {
        [$order, $shashlik, $tea] = $this->readyUnpaid();
        $uri = "/pos/orders/{$order->uuid}/items/{$tea}/void";
        $version = (int) $order->version;

        // The rules of any sent line: a reason, and the cashier needs a manager
        $this->tillAs('POST', $uri, ['version' => $version])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->tillAs('POST', $uri, ['version' => $version, 'reason' => 'Mehmon voz kechdi'])->assertStatus(403);
        $this->assertFalse($order->items()->findOrFail($tea)->isVoid());

        $this->tillAs('POST', $uri, ['version' => $version, 'reason' => 'Mehmon voz kechdi', 'approval_token' => $this->approvalToken('orders.void_item')])
            ->assertOk()->assertJsonPath('data.version', $version + 1);

        $order->refresh();
        $line = $order->items()->findOrFail($tea);
        $this->assertSame(KitchenItemStatus::VOID, $line->kitchen_status);
        $this->assertFalse($line->void_restock);
        // The number stays ready: the lines left are all cooked
        $this->assertSame(OrderStatus::READY, $order->status);
        $this->assertSame('ready', $order->pickup_status);
        $this->assertSame(KitchenItemStatus::READY, $order->items()->findOrFail($shashlik)->kitchen_status);
        $audit = AuditLog::where('action', 'pos.item_voided')->where('model_id', $order->id)->firstOrFail();
        $this->assertSame($this->manager->id, $audit->payload_json['approved_by']);
        $this->assertTrue($audit->payload_json['sent']);

        // The bill carries what is left, and the order is paid and closed as ever
        $total = (string) $order->total_price;
        $bill = $this->tillAs('POST', "/pos/orders/{$order->uuid}/bills", ['version' => (int) $order->version, 'mode' => 'single'])->assertSuccessful();
        $this->assertEqualsWithDelta((float) $total, (float) $bill->json('data.bills.0.total'), 0.001);
        $this->tillAs('POST', '/pos/bills/' . $bill->json('data.bills.0.uuid') . '/payments', ['shift_uuid' => $this->shift->uuid, 'tenders' => [['tender' => 'cash', 'amount' => $total]]])->assertSuccessful();
        $order->refresh();
        $this->assertSame(OrderStatus::DELIVERED, $order->status);
        $this->assertNotNull($order->closed_at);

        // Paid and closed: no void any more
        $this->tillAs('POST', "/pos/orders/{$order->uuid}/items/{$shashlik}/void", ['version' => (int) $order->version, 'reason' => 'Xato', 'approval_token' => $this->approvalToken('orders.void_item')])
            ->assertStatus(422)->assertJsonPath('data.reason', 'order_closed');
    }

    /**
     * Wave S (review R NIT b): a line the kitchen already cooked (`ready` or `served`) cannot be "given back" — the
     * food was made. A `restock: true` sent with its void is ignored: the void goes through, the line is kept as not
     * returned (void_restock false) and the stock sweep posts it as cooked-void waste (docs/STOCK.md 11).
     */
    public function test_a_cooked_line_is_voided_as_not_returned_even_when_restock_is_asked_and_the_version_is_still_checked(): void
    {
        [$order, , $tea] = $this->readyUnpaid();
        $uri = "/pos/orders/{$order->uuid}/items/{$tea}/void";
        $token = $this->pinSession($this->till, $this->manager, self::MANAGER_PIN);
        $this->assertSame(KitchenItemStatus::READY, $order->items()->findOrFail($tea)->kitchen_status);

        $this->tillAs('POST', $uri, ['version' => (int) $order->version + 5, 'reason' => 'Xato kiritildi'], $token)->assertStatus(409)->assertJsonPath('data.reason', 'version_conflict');
        // Not refused: the void itself is taken, only the "not cooked" mark is not
        $this->tillAs('POST', $uri, ['version' => (int) $order->version, 'reason' => 'Xato kiritildi', 'restock' => true], $token)->assertOk();
        $line = $order->items()->findOrFail($tea);
        $this->assertTrue($line->isVoid());
        $this->assertFalse($line->void_restock);
        $audit = AuditLog::where('action', 'pos.item_voided')->where('model_id', $order->id)->firstOrFail();
        $this->assertFalse($audit->payload_json['restocked']);
        $this->assertTrue($audit->payload_json['restock_ignored']);
        $this->tillAs('POST', $uri, ['version' => (int) $order->version + 1, 'reason' => 'Xato kiritildi'], $token)->assertStatus(422)->assertJsonPath('data.reason', 'already_void');
    }

    public function test_a_sent_line_still_cooking_is_given_back_when_restock_is_asked(): void
    {
        $uuid = (string) $this->tillAs('POST', '/pos/orders', [
            'channel' => 'pos_takeaway',
            'items' => [['variant_id' => $this->tea->uuid, 'quantity' => 1]],
            'send' => true,
        ])->assertCreated()->json('data.uuid');
        $order = Order::where('uuid', $uuid)->firstOrFail();
        $tea = (int) $order->items()->value('id');
        $token = $this->pinSession($this->till, $this->manager, self::MANAGER_PIN);
        $this->assertSame(KitchenItemStatus::SENT, $order->items()->findOrFail($tea)->kitchen_status);

        $this->tillAs('POST', "/pos/orders/{$uuid}/items/{$tea}/void", ['version' => (int) $order->version, 'reason' => 'Xato kiritildi', 'restock' => true], $token)->assertOk();
        $this->assertTrue($order->items()->findOrFail($tea)->void_restock);
        $audit = AuditLog::where('action', 'pos.item_voided')->where('model_id', $order->id)->firstOrFail();
        $this->assertTrue($audit->payload_json['restocked']);
        $this->assertArrayNotHasKey('restock_ignored', $audit->payload_json);
    }

    public function test_a_ready_order_still_takes_no_other_change_and_a_cancelled_one_no_void(): void
    {
        [$order, , $tea] = $this->readyUnpaid();
        $token = $this->pinSession($this->till, $this->manager, self::MANAGER_PIN);

        // Only the void is opened up: a new round is refused as before
        $this->tillAs('POST', "/pos/orders/{$order->uuid}/rounds", ['version' => (int) $order->version, 'items' => [['variant_id' => $this->tea->uuid, 'quantity' => 1]]], $token)
            ->assertStatus(422)->assertJsonPath('data.reason', 'order_closed');

        $this->tillAs('POST', "/pos/orders/{$order->uuid}/cancel", ['version' => (int) $order->version, 'reason' => 'Xato ochildi'], $token)->assertOk();
        $order->refresh();
        $this->tillAs('POST', "/pos/orders/{$order->uuid}/items/{$tea}/void", ['version' => (int) $order->version, 'reason' => 'Xato'], $token)
            ->assertStatus(422)->assertJsonPath('data.reason', 'order_closed');
    }
}
