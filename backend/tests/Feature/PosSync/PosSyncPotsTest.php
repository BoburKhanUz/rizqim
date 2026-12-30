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
        // The line is that pot's, and took nothing from its count
        $line = $order->items()->firstOrFail();
        $this->assertSame([$this->kazan->id, '2.000', '0.000'], [$line->batch_id, (string) $line->batch_quantity, (string) $line->batch_taken]);
        $kazan = $this->kazan->fresh();
        $this->assertSame(['0.000', '2.000'], [(string) $kazan->quantity_left, (string) $kazan->oversold_quantity]);
        $this->assertNotNull($kazan->closed_at);
    }

    public function test_a_sale_that_arrives_after_tugadi_counts_in_what_the_pot_gave(): void
    {
        $this->sale('5');
        app(BatchService::class)->close($this->kazan, $this->owner, true);
        // Another variant's pot, closed later: not where this portion came from
        $other = $this->makeVariant($this->plov->product, '20000', ['name' => 'Bolalar', 'stock' => null]);
        $service = app(BatchService::class);
        $service->close($service->open($this->branch, $this->plov->product, $other, Quantity::of(3), null, $this->owner), $this->owner, true);

        [$order] = $this->sale('4');
        $yields = array_column(app(\App\Domain\Pos\Menu\LastYields::class)->ofBranch($this->branch->id), 'actual', 'quantity_produced');
        $this->assertSame([10 => 9], $yields);
        $today = now()->format('Y-m-d');
        $report = collect(app(\App\Domain\Pos\Menu\BatchYieldReport::class)->build($this->branch, $today, $today)['batches'])->firstWhere('id', $this->kazan->id);
        $this->assertSame([9, 0, 1, 4], [$report['sold'], $report['left'], $report['variance'], $report['oversold']]);

        // Ended by mistake: what was sold meanwhile is not on sale again
        $this->assertSame('1.000', (string) $service->reopen($this->kazan, $this->owner)->quantity_left);
        app(\App\Services\Catalog\BatchService::class)->restore([$this->kazan->id => $order->items()->firstOrFail()->takenFromBatch()]);
        $this->assertSame('1.000', (string) $this->kazan->fresh()->quantity_left);
    }
}
