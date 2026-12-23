<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Enums\StockMovementKind;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A3 (supervisor's decision after F2): the cooked-void pass never reaches back before A3 went live for the store.
 * Go-live is the moment of the store's first walk: it makes the store's stock_sweep_cursors row, whose created_at is
 * the floor of every later walk and of the nightly repair. A store whose ledger has been live for weeks gets none of
 * its old cooked voids written off on the first night.
 */
class CookedVoidGoLiveTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        // Go'sht 100 000 so'm/kg; a Cheeseburger takes 150 g + 1 bun. The ledger went live on the 11th (an opening
        // balance). The clock: the 14th, 12:00 UTC
        $this->setUpCostedMenu();
        $this->at('2026-12-11 06:00:00');
        $this->stockIn($this->meat, '10', '900000');
        $this->at('2026-12-14 12:00:00');
    }

    private function voided(string $sentAt, string $voidedAt): OrderItem
    {
        $line = OrderItem::create(['order_id' => $this->posOrder([])->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 2, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '100000']);
        $line->forceFill([
            'fire_mode' => 'now', 'created_at' => Carbon::parse($sentAt, 'UTC'), 'sent_at' => Carbon::parse($sentAt, 'UTC'),
            'voided_at' => Carbon::parse($voidedAt, 'UTC'), 'kitchen_status' => 'void', 'void_reason' => 'mijoz ketdi', 'void_restock' => false,
        ])->saveQuietly();

        return $line->refresh();
    }

    private function wasteRows(): int
    {
        return DB::table('stock_movements')->where('kind', StockMovementKind::WASTE->value)->count();
    }

    private function nightly(): void
    {
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
    }

    private function cursorRow(): ?object
    {
        return DB::table('stock_sweep_cursors')->where('store_id', $this->store->id)->first();
    }

    public function test_the_first_night_and_the_first_walk_post_none_of_the_old_cooked_voids(): void
    {
        // Cooked voids of the last days, all after the ledger went live, the last one an hour ago
        $old = [
            $this->voided('2026-12-12 08:00:00', '2026-12-12 09:00:00'),
            $this->voided('2026-12-13 20:00:00', '2026-12-13 21:00:00'),
            $this->voided('2026-12-14 10:30:00', '2026-12-14 11:00:00'),
        ];

        // The nightly run comes first: no cursor row, nothing to repair, and it makes no row
        $this->nightly();
        $this->assertSame(0, $this->wasteRows());
        $this->assertNull($this->cursorRow());

        // The first five-minute walk: A3 goes live for the store now. The row is made; nothing old is posted
        $this->sweep();
        $this->assertSame(0, $this->wasteRows());
        $this->assertSame('2026-12-14 12:00:00', (string) $this->cursorRow()->created_at);

        // Not by the walks that follow, and not by the night after
        $this->at('2026-12-14 12:05:00');
        $this->sweep();
        $this->at('2026-12-14 20:00:00');
        $this->nightly();
        $this->at('2026-12-15 20:00:00');
        $this->sweep();
        $this->nightly();
        $this->assertSame(0, $this->wasteRows());
        foreach ($old as $line) {
            $this->assertSame([], $this->moves($line, StockMovementKind::WASTE));
        }
        $this->assertSame('10.000000', $this->onHand($this->meat));
        // The row keeps the moment of the first walk
        $this->assertSame('2026-12-14 12:00:00', (string) $this->cursorRow()->created_at);
    }

    public function test_from_go_live_on_the_walk_posts_and_the_night_repairs_but_never_before_it(): void
    {
        $before = $this->voided('2026-12-14 11:00:00', '2026-12-14 11:59:00');
        $this->sweep();

        // Voided a minute after go-live: the next walk takes it
        $after = $this->voided('2026-12-14 11:30:00', '2026-12-14 12:01:00');
        $this->at('2026-12-14 12:05:00');
        $this->sweep();
        $this->assertCount(2, $this->moves($after, StockMovementKind::WASTE));

        // A void the cursor walked past (its transaction committed late), after go-live: the night takes it
        $late = $this->voided('2026-12-14 11:30:00', '2026-12-14 12:02:00');
        $this->at('2026-12-14 12:10:00');
        $this->sweep();
        $this->assertSame([], $this->moves($late, StockMovementKind::WASTE));
        $this->nightly();
        $this->assertCount(2, $this->moves($late, StockMovementKind::WASTE));

        $this->assertSame([], $this->moves($before, StockMovementKind::WASTE));
        $this->assertSame(4, $this->wasteRows());
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();
    }

    public function test_a_cursor_row_without_its_creation_moment_is_floored_by_its_last_write(): void
    {
        // A row made before the column existed: created_at is null, it was last written on the 14th at 10:00
        DB::table('stock_sweep_cursors')->insert(['store_id' => $this->store->id, 'void_cursor_at' => '2026-12-14 09:58:00', 'void_cursor_id' => PHP_INT_MAX, 'updated_at' => '2026-12-14 10:00:00']);
        $old = $this->voided('2026-12-13 20:00:00', '2026-12-13 21:00:00');
        $missed = $this->voided('2026-12-14 09:30:00', '2026-12-14 10:30:00');
        DB::table('stock_sweep_cursors')->where('store_id', $this->store->id)->update(['void_cursor_at' => '2026-12-14 11:58:00']);

        $this->nightly();

        $this->assertSame([], $this->moves($old, StockMovementKind::WASTE));
        $this->assertCount(2, $this->moves($missed, StockMovementKind::WASTE));
    }
}
