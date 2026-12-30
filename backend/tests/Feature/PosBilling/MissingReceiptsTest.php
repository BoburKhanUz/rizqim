<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Fiscal\FiscalIssuer;
use App\Domain\Fiscal\FiscalLineBuilder;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Pos\Billing\MissingReceipts;
use App\Domain\Pos\Sync\UnallocatedPayments;
use App\Enums\OrderStatus;
use App\Models\AlertRule;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Services\Admin\Monitoring\AlertFinding;
use App\Services\Admin\Monitoring\Checks\FiscalFailuresCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * A covered bill or a refund that has no fiscal receipt at all, because our own check refused it before the provider was
 * asked (a dish without MXIK): nothing of the fiscal layer knows of it, so MissingReceipts asks again, and RIZQIM's
 * fiscal failures check names one that stays so for a day.
 */
class MissingReceiptsTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    private PosShift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        config(['fiscal.refused_ways_out' => true]);
        $this->setUpPosBilling();
        $this->shift = $this->openShift('0');
    }

    private function sweep(): int
    {
        return app(MissingReceipts::class)->sweep();
    }

    /** A bill paid in cash that our own check refused a receipt. */
    private function refusedByUs(string $total = '100000'): OrderBill
    {
        $order = $this->posOrder([['Osh', '1', $total]]);
        $this->fiscal->mode = 'throw';
        $uuid = $this->bill($order)->assertCreated()->json('data.bills.0.uuid');
        $this->pay($uuid, [['tender' => 'cash', 'amount' => $total]])->assertOk();
        $bill = OrderBill::where('uuid', $uuid)->firstOrFail();
        $this->assertSame(['failed', null], [$bill->getAttribute('fiscal_status'), $bill->getAttribute('fiscal_receipt_uuid')]);

        return $bill;
    }

    /** @phpstan-impure */
    private function finding(): ?AlertFinding
    {
        $rule = new AlertRule(['threshold' => 1, 'window_minutes' => 60]);

        return collect(app(FiscalFailuresCheck::class)->findings($rule))->first(fn (AlertFinding $finding) => $finding->subjectKey === 'never_asked');
    }

    public function test_a_dish_without_mxik_gets_its_receipt_once_the_code_is_there(): void
    {
        $this->app->forgetInstance(FiscalIssuer::class);
        $this->app->forgetInstance(FiscalLineBuilder::class);
        $this->store->forceFill(['tin' => '301234567', 'tax_regime' => 'vat', 'fiscal_settings' => ['enabled' => true, 'driver' => 'sandbox']])->save();
        $this->product->forceFill(['mxik_code' => null])->save();
        $order = $this->posOrder([]);
        OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Osh', 'quantity' => '1', 'unit' => 'piece', 'unit_price' => '100000', 'total_price' => '100000']);
        $order->forceFill(['subtotal' => '100000', 'total_price' => '100000'])->save();
        // Money of the offline queue put onto its bill by a manager: the one road that takes no look at the codes first
        $payment = Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'cash', 'amount' => '100000', 'status' => 'paid', 'paid_at' => now(),
            'shift_id' => $this->shift->id, 'device_id' => $this->till['device']->id, 'offline_paid_at' => now()]);
        $bill = app(UnallocatedPayments::class)->attach($this->manager, $payment, null, $this->till['device'])['bill'];
        $this->assertSame('failed', $bill->getAttribute('fiscal_status'));
        $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => [], 'accept_unreceipted' => true])->assertOk();
        $this->assertSame(0, FiscalReceipt::count());

        $this->travel(4)->hours();
        $this->assertSame(1, $this->sweep());
        $this->assertSame(0, FiscalReceipt::count(), 'still no code');

        $this->product->forceFill(['mxik_code' => '10202001001000001'])->save();
        $this->travel(4)->hours();
        $this->artisan('pos:ask-missing-receipts')->expectsOutputToContain('1 ')->assertSuccessful();

        $this->assertSame(FiscalReceiptStatus::ISSUED, FiscalReceipt::sole()->status);
        $this->assertSame([OrderStatus::DELIVERED, (int) $this->shift->id], [$order->refresh()->status, (int) $bill->refresh()->shift_id]);
        $this->travel(4)->hours();
        $this->assertSame(0, $this->sweep());
        $this->assertSame(1, FiscalReceipt::count());
    }

    public function test_each_is_asked_once_in_some_hours_and_not_beside_a_tills_own_retry(): void
    {
        $bills = [$this->refusedByUs(), $this->refusedByUs()];
        $this->assertSame(0, $this->sweep(), 'the till may be asking this very minute');
        $this->travel(MissingReceipts::LEAVE_MINUTES + 1)->minutes();
        // One a run: the second is not kept waiting by the first
        $this->assertSame([1, 1, 0], [app(MissingReceipts::class)->sweep(1), app(MissingReceipts::class)->sweep(1), app(MissingReceipts::class)->sweep(1)]);

        $this->travel(MissingReceipts::ASK_EVERY_HOURS)->hours();
        $this->travel(1)->minutes();
        $this->fiscal->mode = 'issued';
        $lock = Cache::lock(MissingReceipts::LOCK, 60);
        $this->assertTrue($lock->get());
        $this->assertSame(0, $this->sweep(), 'another sweep is at it');
        $lock->release();
        $this->assertSame(2, $this->sweep());
        $this->assertSame(['paid', 'paid'], array_map(fn (OrderBill $bill) => $bill->refresh()->status->value, $bills));
        $this->assertCount(2, $this->fiscal->uuids);
    }

    public function test_what_has_a_receipt_or_is_not_all_paid_is_not_asked_for(): void
    {
        $this->fiscal->mode = 'failed';
        $known = $this->posOrder([['Osh', '1', '100000']]);
        $this->pay($this->bill($known)->json('data.bills.0.uuid'), [['tender' => 'cash', 'amount' => '100000']])->assertOk();
        $part = $this->posOrder([['Osh', '1', '100000']]);
        $this->pay($this->bill($part)->json('data.bills.0.uuid'), [['tender' => 'cash', 'amount' => '40000']])->assertOk();
        $asked = count($this->fiscal->uuids);
        $this->fiscal->mode = 'issued';

        $this->travel(4)->days();
        $this->assertSame(0, $this->sweep());
        $this->assertCount($asked, $this->fiscal->uuids);
        $this->assertNull($this->finding());
    }

    public function test_a_refund_without_a_receipt_is_asked_for_too(): void
    {
        $order = $this->posOrder([['Osh', '1', '100000']]);
        $this->pay($this->bill($order)->json('data.bills.0.uuid'), [['tender' => 'cash', 'amount' => '100000']])->assertOk();
        $this->fiscal->mode = 'throw';
        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => Payment::where('order_id', $order->id)->value('uuid'), 'amount' => '30000', 'reason' => 'Shikoyat', 'shift_uuid' => $this->shift->uuid])->assertCreated();
        $refund = PosRefund::firstOrFail();
        $this->assertSame(['failed', null], [$refund->fiscal_status, $refund->fiscal_receipt_uuid]);

        $this->travel(25)->hours();
        $finding = $this->finding();
        $this->assertNotNull($finding);
        $this->assertSame([0, 1], [$finding->details['bills'], $finding->details['refunds']]);
        $this->fiscal->mode = 'issued';
        $this->assertSame(1, $this->sweep());
        $this->assertSame('issued', $refund->refresh()->fiscal_status);
        $this->assertNull($this->finding());
    }

    public function test_rizqim_is_told_of_one_that_stays_so_for_a_day(): void
    {
        $this->refusedByUs();
        $this->travel(20)->hours();
        $this->sweep();
        $this->assertNull($this->finding());

        $this->travel(5)->hours();
        $this->sweep();
        $finding = $this->finding();
        $this->assertNotNull($finding);
        $this->assertSame([1, 0, [['store_id' => (int) $this->store->id, 'name' => $this->store->name, 'count' => 1]]], [$finding->details['bills'], $finding->details['refunds'], $finding->details['stores']]);

        config(['fiscal.refused_ways_out' => false]);
        $this->assertNull($this->finding());
        $this->travel(4)->hours();
        $this->assertSame(0, $this->sweep());
    }
}
