<?php

namespace Tests\Feature\PosSync;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Wave T1: a line sold offline (PosSyncApplier -> PosLineBuilder::addOffline) keeps its dish's MXIK, package code and
 * VAT rate as they are when the sale reaches the server (the device does not send them).
 */
class PosSyncFiscalSnapshotTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
    }

    public function test_an_offline_line_keeps_the_dishs_fiscal_fields(): void
    {
        $this->shashlik->product->forceFill(['package_code' => '1500123', 'vat_rate' => '12'])->save();
        $sale = $this->walkInSale();

        $this->sync($sale['ops'])->assertOk()->assertJsonPath('data.results.0.status', 'applied');

        $order = Order::where('external_id', $sale['order'])->firstOrFail();
        $lines = OrderItem::where('order_id', $order->id)->orderBy('id')->get();
        $this->assertSame(['10202001007000001', '1500123', '12.00'], [$lines[0]->mxik_code, $lines[0]->package_code, $lines[0]->vat_rate]);
        $this->assertSame(['10202001005000001', null, null], [$lines[1]->mxik_code, $lines[1]->package_code, $lines[1]->vat_rate]);
    }
}
