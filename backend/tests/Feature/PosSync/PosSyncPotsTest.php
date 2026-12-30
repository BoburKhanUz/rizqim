<?php

namespace Tests\Feature\PosSync;

use App\Models\MenuBatch;
use App\Models\Order;
use App\Services\Catalog\BatchService;
use App\Support\Quantity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A till's offline sales of a dish with several pots, and after its pot was ended: never refused, never below zero, what
 * was missing is recorded (docs/MENU.md §4).
 */
class PosSyncPotsTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
    }

    private int $sales = 0;

    /** @return array{0: Order, 1: TestResponse} */
    private function sale(string ...$quantities): array
    {
        $uuid = (string) Str::uuid();
        $response = $this->sync([$this->op('order.open', [
            'order' => $uuid, 'local_number' => 'K1-00' . ++$this->sales, 'channel' => 'pos_takeaway',
            'items' => array_map(fn (string $quantity) => $this->line($this->plov, $quantity), $quantities),
        ])])->assertOk();

        return [Order::where('external_id', $uuid)->firstOrFail(), $response];
    }

    private function second(string $quantity): MenuBatch
    {
        return app(BatchService::class)->open($this->branch, $this->plov->product, null, Quantity::of($quantity), null, $this->owner);
    }

    public function test_an_offline_sale_takes_each_line_from_the_oldest_pot_that_holds_it(): void
    {
        $this->kazan->forceFill(['quantity_left' => '2'])->save();
        $second = $this->second('6');

        [$order, $response] = $this->sale('3', '1.5', '1');
        $response->assertJsonPath('data.results.0.status', 'applied');
        $this->assertSame([$second->id, $this->kazan->id, $second->id], $order->items()->orderBy('id')->pluck('batch_id')->all());
        $this->assertSame(['0.500', '2.000'], [(string) $this->kazan->fresh()->quantity_left, (string) $second->fresh()->quantity_left]);
    }

    public function test_an_offline_line_no_pot_holds_is_sold_from_the_newest_pot_past_its_count(): void
    {
        $this->kazan->forceFill(['quantity_left' => '4'])->save();
        $second = $this->second('1');

        // As the till online: no conflict, the count stops at 0 and the line knows what it took
        [$order, $response] = $this->sale('5');
        $response->assertJsonPath('data.results.0.status', 'applied');
        $line = $order->items()->firstOrFail();
        $this->assertSame([$second->id, '5.000', '1.000'], [$line->batch_id, (string) $line->batch_quantity, (string) $line->batch_taken]);
        $this->assertSame(['4.000', '0.000', '0.000'], [(string) $this->kazan->fresh()->quantity_left, (string) $second->fresh()->quantity_left, (string) $second->fresh()->oversold_quantity]);
    }

    public function test_a_sale_that_arrives_after_tugadi_is_kept_and_recorded_on_the_closed_pot(): void
    {
        app(BatchService::class)->close($this->kazan, $this->owner, true);

        [$order, $response] = $this->sale('2');
        $response->assertJsonPath('data.results.0.status', 'conflict')->assertJsonPath('data.results.0.reason', 'oversold');
        $this->assertNull($order->items()->value('batch_id'));
        $kazan = $this->kazan->fresh();
        $this->assertSame(['0.000', '2.000'], [(string) $kazan->quantity_left, (string) $kazan->oversold_quantity]);
        $this->assertNotNull($kazan->closed_at);
    }
}
