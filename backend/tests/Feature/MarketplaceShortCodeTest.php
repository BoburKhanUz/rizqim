<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Wave X (au1 F2): the marketplace checkout's order code (`ORD-` + 6 characters) is drawn again when another order
 * of any store holds it (the unique index spans every store); it never fails the checkout.
 */
class MarketplaceShortCodeTest extends TestCase
{
    use RefreshDatabase;
    use OrderLifecycleFixtures;
    use MenuFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
    }

    protected function tearDown(): void
    {
        Str::createRandomStringsNormally();

        parent::tearDown();
    }

    public function test_a_taken_code_is_drawn_again(): void
    {
        $items = [['variant_id' => $this->variant->uuid, 'quantity' => 1]];
        $first = $this->order($items)->assertCreated();
        $code = (string) Order::query()->latest('id')->value('short_code');
        $this->assertMatchesRegularExpression('/^ORD-[A-Z0-9]{6}$/', $code);

        Str::createRandomStringsUsing(fn (int $length) => $length === 6 ? substr($code, 4) : substr(bin2hex(random_bytes($length)), 0, $length));
        $this->order($items)->assertCreated();
        Str::createRandomStringsNormally();

        $this->assertSame(2, Order::count());
        $this->assertMatchesRegularExpression('/^ORD-[A-Z0-9]{8}$/', (string) Order::query()->latest('id')->value('short_code'));
    }
}
