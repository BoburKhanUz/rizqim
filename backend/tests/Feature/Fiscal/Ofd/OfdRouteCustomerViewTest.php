<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Integrations\FiscalizedBy;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Wave F step C1: what the customer sees of a receipt RIZQIM issued itself. In production the order's history (GET
 * /orders) lists it with provider `rizqim` and the tax committee's link, and the order records who receipted it
 * (orders.fiscalized_by = rizqim_marketplace). A receipt of the emulator or the OFD's test server has no legal force:
 * the customer is shown nothing of it, in any state.
 */
class OfdRouteCustomerViewTest extends TestCase
{
    use OfdFlowFixtures;
    use RefreshDatabase;

    private const LINK = 'https://ofd.soliq.uz/epi?t=EZ000000000030&r=1&c=20261222120000&s=854971301623';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdFlow();
    }

    private function production(): void
    {
        // The production VFM: a certificate of the stand-in authority (install() refuses the emulator's own for
        // production), and the emulator's receipt links counted as the tax service's
        config(['fiscal.ofd_marketplace.environment' => 'production']);
        config(['fiscal.ofd_marketplace.qr_https_hosts' => ['ofd.soliq.uz', 'fiscal-sandbox.invalid']]);
        $this->pki = \Tests\Support\OfdTestPki::standIn();
        $this->terminal = $this->installTerminal('production');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function receiptsShown(Order $order): array
    {
        $orders = $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders')->assertOk()->json('data');

        return collect($orders)->firstWhere('uuid', $order->uuid)['receipts'];
    }

    public function test_in_production_the_customer_sees_rizqims_receipt_and_the_order_records_who_issued_it(): void
    {
        $this->production();
        $order = $this->ofdOrder('click');

        $this->completeClick($order)->assertJsonPath('error', 0);

        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame([FiscalReceiptStatus::ISSUED, false], [$receipt->status, $receipt->non_fiscal]);
        $this->assertSame(FiscalizedBy::RIZQIM_MARKETPLACE->value, $order->fresh()->fiscalized_by);

        // The emulator's link is not on the tax committee's host: never handed to a customer
        $shown = $this->receiptsShown($order);
        $this->assertSame([$receipt->uuid, 'sale', 'unavailable', 'rizqim', null], [$shown[0]['uuid'], $shown[0]['type'], $shown[0]['status'], $shown[0]['provider'], $shown[0]['url']]);

        // With the real OFD's link (https on ofd.soliq.uz) the receipt is ready
        FiscalReceipt::whereKey($receipt->id)->update(['qr_url' => self::LINK]);
        $shown = $this->receiptsShown($order);
        $this->assertSame([$receipt->uuid, 'sale', 'ready', 'rizqim', self::LINK], [$shown[0]['uuid'], $shown[0]['type'], $shown[0]['status'], $shown[0]['provider'], $shown[0]['url']]);
        $this->assertCount(1, $shown);
    }

    public function test_in_production_a_receipt_still_on_its_way_or_blocked_is_shown_as_rizqims_without_details(): void
    {
        $this->production();
        $waiting = $this->ofdOrder('click');
        $this->emulator->fail(11);
        $this->completeClick($waiting, '1946296773')->assertJsonPath('error', 0);

        $blocked = $this->ofdOrder('click');
        $this->product->forceFill(['mxik_code' => null])->save();
        $this->completeClick($blocked, '1946296774')->assertJsonPath('error', 0);

        $pending = $this->receiptsOf($waiting)->sole();
        $this->assertSame([['uuid' => $pending->uuid, 'type' => 'sale', 'status' => 'pending', 'provider' => 'rizqim', 'url' => null, 'issued_at' => null]], $this->receiptsShown($waiting));
        $this->assertSame([['uuid' => null, 'type' => 'sale', 'status' => 'unavailable', 'provider' => 'rizqim', 'url' => null, 'issued_at' => null]], $this->receiptsShown($blocked));
        $this->assertStringNotContainsString('mxik_missing', $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders')->getContent());
    }

    public function test_a_receipt_of_the_emulator_is_never_shown_to_the_customer_in_any_state(): void
    {
        $issued = $this->ofdOrder('click');
        $this->completeClick($issued, '1946296773')->assertJsonPath('error', 0);
        $this->assertTrue($this->receiptsOf($issued)->sole()->non_fiscal);
        // Even with a link that looks real
        DB::table('fiscal_receipts')->where('subject_id', $issued->id)->update(['qr_url' => self::LINK]);

        $waiting = $this->ofdOrder('click');
        $this->emulator->fail(11);
        $this->completeClick($waiting, '1946296774')->assertJsonPath('error', 0);
        $this->assertSame(FiscalReceiptStatus::PENDING, $this->receiptsOf($waiting)->sole()->status);

        $refused = $this->ofdOrder('click');
        $this->emulator->fail(10);
        $this->completeClick($refused, '1946296775')->assertJsonPath('error', 0);
        $this->assertSame(FiscalReceiptStatus::FAILED, $this->receiptsOf($refused)->sole()->status);

        $blocked = $this->ofdOrder('click');
        $this->product->forceFill(['mxik_code' => null])->save();
        $this->completeClick($blocked, '1946296776')->assertJsonPath('error', 0);

        foreach ([$issued, $waiting, $refused, $blocked] as $order) {
            $this->assertSame([], $this->receiptsShown($order));
            $this->assertNull($order->fresh()->fiscalized_by);
        }

        // Review: every one of them says "no fiscal receipt" from the moment it was written, so the day the
        // environment becomes production (the pilot's go-live) none of the rehearsal's rows or states is shown
        $this->assertSame([true, true, true], [$this->receiptsOf($issued)->sole()->non_fiscal, $this->receiptsOf($waiting)->sole()->non_fiscal, $this->receiptsOf($refused)->sole()->non_fiscal]);
        $this->assertTrue(Payment::where('order_id', $blocked->id)->where('status', 'paid')->sole()->payload['fiscal']['non_fiscal']);
        $this->production();
        foreach ([$issued, $waiting, $refused, $blocked] as $order) {
            $this->assertSame([], $this->receiptsShown($order));
        }
        // While a production order's own state is shown as before
        $this->product->forceFill(['mxik_code' => null])->save();
        $real = $this->ofdOrder('click');
        $this->completeClick($real, '1946296777')->assertJsonPath('error', 0);
        $this->assertFalse(Payment::where('order_id', $real->id)->where('status', 'paid')->sole()->payload['fiscal']['non_fiscal']);
        $this->assertSame(['sale', 'unavailable', 'rizqim'], array_values(array_intersect_key($this->receiptsShown($real)[0], ['type' => 1, 'status' => 1, 'provider' => 1])));
    }
}
