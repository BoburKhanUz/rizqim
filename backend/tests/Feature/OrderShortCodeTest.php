<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Order short codes: 'A' + 6 uppercase hex digits, globally unique, 8 digits after 10 taken draws, a hard stop at 30.
 */
class OrderShortCodeTest extends TestCase
{
    use RefreshDatabase;
    use OrderLifecycleFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
    }

    protected function tearDown(): void
    {
        Order::useShortCodeEntropy(null);

        parent::tearDown();
    }

    public function test_a_new_order_gets_a_and_six_uppercase_hex_digits(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW, ['short_code' => null]);

        $this->assertMatchesRegularExpression('/^A[0-9A-F]{6}$/', $order->fresh()->short_code);
    }

    public function test_a_taken_code_is_skipped_and_an_old_five_character_code_stays_valid(): void
    {
        $old = $this->makeOrder(OrderStatus::NEW, ['short_code' => 'A1F3C']);
        $this->assertSame('A1F3C', $old->fresh()->short_code);

        $draws = ['1F3C00', '1F3C01'];
        Order::useShortCodeEntropy(function (int $bytes) use (&$draws): string {
            $this->assertSame(3, $bytes);

            return array_shift($draws);
        });
        $this->makeOrder(OrderStatus::NEW, ['short_code' => 'A1F3C00']);

        $order = $this->makeOrder(OrderStatus::NEW, ['short_code' => null]);

        $this->assertSame('A1F3C01', $order->fresh()->short_code);
    }

    public function test_it_falls_back_to_eight_digits_after_ten_taken_six_digit_draws(): void
    {
        $this->makeOrder(OrderStatus::NEW, ['short_code' => 'AABCDEF']);

        $calls = [];
        Order::useShortCodeEntropy(function (int $bytes) use (&$calls): string {
            $calls[] = $bytes;

            return $bytes === 3 ? 'ABCDEF' : '12345678';
        });

        $order = $this->makeOrder(OrderStatus::NEW, ['short_code' => null]);

        $this->assertSame('A12345678', $order->fresh()->short_code);
        $this->assertSame([...array_fill(0, 10, 3), 4], $calls);
    }

    public function test_it_throws_instead_of_looping_when_every_draw_is_taken(): void
    {
        $this->makeOrder(OrderStatus::NEW, ['short_code' => 'AABCDEF']);
        $this->makeOrder(OrderStatus::NEW, ['short_code' => 'A12345678']);

        $calls = 0;
        Order::useShortCodeEntropy(function (int $bytes) use (&$calls): string {
            $calls++;

            return $bytes === 3 ? 'ABCDEF' : '12345678';
        });

        try {
            $this->makeOrder(OrderStatus::NEW, ['short_code' => null]);
            $this->fail('Expected a RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('short_code', $e->getMessage());
        }

        $this->assertSame(30, $calls);
    }
}
