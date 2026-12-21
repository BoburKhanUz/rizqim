<?php

namespace Tests\Feature;

use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Wave T1: a POS line added online (PosLineBuilder::add: the waiter's phone and the till, the first round and later
 * ones) keeps its dish's MXIK, package code and VAT rate as sold; the order payload does not show them.
 */
class OrderItemFiscalSnapshotPosTest extends TestCase
{
    use PosHallFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosHall();
    }

    public function test_a_pos_line_keeps_the_dishs_fiscal_fields_as_sold(): void
    {
        $this->shashlik->product->forceFill(['mxik_code' => '10202001007000001', 'package_code' => '1500123', 'vat_rate' => '12'])->save();

        $response = $this->openPos($this->waiter, $this->room, 2, ['items' => [$this->line($this->shashlik, 2)]]);
        $order = $this->openedOrder($response);
        $this->assertStringNotContainsString('mxik_code', (string) $response->getContent());

        $line = OrderItem::where('order_id', $order->id)->where('product_variant_id', $this->shashlik->id)->sole();
        $this->assertSame(['10202001007000001', '1500123', '12.00'], [$line->mxik_code, $line->package_code, $line->vat_rate]);

        // The owner changes the code; the line sold before keeps its own
        $this->shashlik->product->forceFill(['mxik_code' => '10202001009000001', 'package_code' => null, 'vat_rate' => null])->save();
        $this->assertSame('10202001007000001', $line->fresh()->mxik_code);
    }
}
