<?php

namespace Tests\Feature;

use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Wave T1: a marketplace checkout line (CreateOrderAction) keeps its dish's MXIK, package code and VAT rate as sold,
 * without a query of its own, and no response shows them.
 */
class OrderItemFiscalSnapshotCheckoutTest extends TestCase
{
    use MenuFixtures;
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    public function test_a_checkout_line_keeps_the_dishs_fiscal_fields_as_sold(): void
    {
        $this->product->forceFill(['mxik_code' => '10202001001000000', 'package_code' => '1500123', 'vat_rate' => '12'])->save();
        $plain = $this->makeVariant($this->makeProduct('Non'), '4000', ['name' => 'Dona', 'stock' => 10]);

        $response = $this->order([
            ['variant_id' => $this->variant->uuid, 'quantity' => 1],
            ['variant_id' => $plain->uuid, 'quantity' => 1],
        ]);
        $response->assertSuccessful();
        $this->assertStringNotContainsString('mxik_code', (string) $response->getContent());

        $line = OrderItem::where('product_variant_id', $this->variant->id)->sole();
        $this->assertSame('10202001001000000', $line->mxik_code);
        $this->assertSame('1500123', $line->package_code);
        $this->assertSame('12.00', $line->vat_rate);

        // A dish without an MXIK code: '' (sold without a code), which is not the NULL of a line from before the snapshot
        $bare = OrderItem::where('product_variant_id', $plain->id)->sole();
        $this->assertSame(['', null, null], [$bare->mxik_code, $bare->package_code, $bare->vat_rate]);

        // Later menu edits never reach the line
        $this->product->forceFill(['mxik_code' => '10202001009000000'])->save();
        $this->assertSame('10202001001000000', $line->fresh()->mxik_code);
        $this->assertArrayNotHasKey('mxik_code', $line->fresh()->toArray());
    }

    public function test_the_snapshot_costs_the_checkout_no_query(): void
    {
        $items = [['variant_id' => $this->variant->uuid, 'quantity' => 1]];

        $count = function () use ($items): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->order($items)->assertSuccessful();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $count(); // the first checkout of a process warms caches: not part of the comparison
        $without = $count();
        $this->product->forceFill(['mxik_code' => '10202001001000000', 'package_code' => '1500123', 'vat_rate' => '12'])->save();
        $this->assertSame($without, $count());
    }
}
