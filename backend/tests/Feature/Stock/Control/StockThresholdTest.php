<?php

namespace Tests\Feature\Stock\Control;

use App\Domain\Pos\Stock\Control\LowStock;
use App\Domain\Pos\Stock\Control\StockThresholds;
use App\Domain\Pos\Stock\StockPosting;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\StockThreshold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * A3 (design 3.6, owner decision 2): "kam qoldi" is a fixed quantity per branch and ingredient. An ingredient is low
 * when a threshold exists and the branch holds that much or less; "days left" is a hint from the last week's use.
 * Read when asked: nothing is stored about being low.
 */
class StockThresholdTest extends TestCase
{
    use RefreshDatabase;
    use StockControlFixtures;

    private Ingredient $meat;

    private Ingredient $rice;

    private Ingredient $oil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg', '95000');
        $this->rice = $this->ingredient('Guruch', 'kg', '18000');
        $this->oil = $this->ingredient("Paxta yog'i", 'l');
        $this->travelTo(Carbon::parse('2026-12-20 08:00:00'));
    }

    /**
     * @return array{ingredient_id: int, min_quantity: string|null, unit: string}
     */
    private function item(Ingredient $ingredient, ?string $quantity, string $unit = 'kg'): array
    {
        return ['ingredient_id' => $ingredient->id, 'min_quantity' => $quantity, 'unit' => $unit];
    }

    public function test_thresholds_are_set_changed_and_cleared_per_branch_and_every_change_is_audited(): void
    {
        $changed = $this->thresholds()->set($this->branch, [$this->item($this->meat, '5'), $this->item($this->rice, '2500', 'g'), $this->item($this->oil, null, 'l')], $this->manager);
        $this->assertSame([
            ['ingredient_id' => $this->meat->id, 'min_quantity' => '5.000000', 'previous' => null],
            ['ingredient_id' => $this->rice->id, 'min_quantity' => '2.500000', 'previous' => null],
        ], $changed);
        $this->assertSame([$this->meat->id => '5.000000', $this->rice->id => '2.500000'], $this->thresholds()->of($this->store->id, $this->branch->id));
        $row = StockThreshold::where('branch_id', $this->branch->id)->where('ingredient_id', $this->meat->id)->sole();
        $this->assertSame([$this->store->id, $this->manager->id], [$row->store_id, $row->updated_by]);
        // Another branch has its own lines
        $this->assertSame([], $this->thresholds()->of($this->store->id, $this->otherBranch->id));

        // Changed, left as it is, cleared: only what changed is answered and written down
        $changed = $this->thresholds()->set($this->branch, [$this->item($this->meat, '5.000'), $this->item($this->rice, '3'), $this->item($this->oil, '1', 'l')], $this->owner);
        $this->assertSame([[$this->rice->id, '3.000000', '2.500000'], [$this->oil->id, '1.000000', null]], array_map('array_values', $changed));
        $this->assertSame($this->manager->id, StockThreshold::where('ingredient_id', $this->meat->id)->value('updated_by'));
        $changed = $this->thresholds()->set($this->branch, [$this->item($this->rice, null)], $this->owner);
        $this->assertSame([['ingredient_id' => $this->rice->id, 'min_quantity' => null, 'previous' => '3.000000']], $changed);
        $this->assertSame([$this->meat->id => '5.000000', $this->oil->id => '1.000000'], $this->thresholds()->of($this->store->id, $this->branch->id));
        // Nothing to change: no audit line
        $this->assertSame([], $this->thresholds()->set($this->branch, [$this->item($this->meat, '5'), $this->item($this->rice, null)], $this->owner));

        $lines = AuditLog::where('action', 'stock.threshold_changed')->orderBy('id')->get();
        $this->assertCount(3, $lines);
        $this->assertSame([$this->owner->id, $this->store->id, $this->branch->id], [$lines[1]->user_id, $lines[1]->store_id, $lines[1]->branch_id]);
        $this->assertSame([
            ['ingredient' => 'Guruch', 'unit' => 'kg', 'from' => '2.500000', 'to' => '3.000000'],
            ['ingredient' => "Paxta yog'i", 'unit' => 'l', 'from' => null, 'to' => '1.000000'],
        ], $lines[1]->payload_json['changes']);
        $this->assertSame([['ingredient' => 'Guruch', 'unit' => 'kg', 'from' => '3.000000', 'to' => null]], $lines[2]->payload_json['changes']);
    }

    public function test_a_threshold_is_a_quantity_above_zero_of_a_stockable_ingredient_of_the_store(): void
    {
        $set = fn (array $items) => fn () => $this->thresholds()->set($this->branch, $items, $this->manager);
        $theirs = $this->ingredient('Begona', 'kg', null, 'raw', $this->makeStore('Other Store'));
        $prepared = $this->ingredient('Zirvak', 'kg', null, 'prepared');

        // 0 is not a threshold: clearing is an empty field
        $this->assertInvalid('items.0.min_quantity', $set([$this->item($this->meat, '0')]));
        $this->assertInvalid('items.0.min_quantity', $set([$this->item($this->meat, '-1')]));
        $this->assertInvalid('items.0.min_quantity', $set([$this->item($this->meat, '100000.1')]));
        $this->assertInvalid('items.1.unit', $set([$this->item($this->meat, '1'), $this->item($this->oil, '1', 'kg')]));
        $this->assertInvalid('items.0.ingredient_id', $set([$this->item($theirs, '1')]));
        $this->assertInvalid('items.0.ingredient_id', $set([$this->item($theirs, null)]));
        $this->assertInvalid('items.0.ingredient_id', $set([$this->item($prepared, '1')]));
        $this->assertInvalid('items.1.ingredient_id', $set([$this->item($this->meat, '1'), $this->item($this->meat, '2')]));
        $this->assertInvalid('items', $set(array_fill(0, StockThresholds::MAX_ITEMS + 1, $this->item($this->meat, '1'))));
        // A refused request wrote nothing, also not the valid item before the bad one
        $this->assertSame([0, 0], [StockThreshold::count(), AuditLog::where('action', 'stock.threshold_changed')->count()]);

        // An archived ingredient takes no new threshold, but the one it has can be cleared
        $this->thresholds()->set($this->branch, [$this->item($this->rice, '3')], $this->manager);
        $this->rice->forceFill(['archived_at' => now()])->save();
        $this->assertInvalid('items.0.ingredient_id', $set([$this->item($this->rice, '4')]));
        $this->assertSame([['ingredient_id' => $this->rice->id, 'min_quantity' => null, 'previous' => '3.000000']], $this->thresholds()->set($this->branch, [$this->item($this->rice, null)], $this->manager));
    }

    public function test_low_is_at_or_below_the_threshold_and_only_where_one_is_set(): void
    {
        $at = $this->ingredient('Chegarada', 'kg');
        $above = $this->ingredient('Yetarli', 'kg');
        $below = $this->ingredient('Kam', 'kg');
        $none = $this->ingredient('Kirim qilinmagan', 'kg');
        $minus = $this->ingredient('Minusda', 'kg');
        $free = $this->ingredient('Chegarasiz minus', 'kg');
        $plain = $this->ingredient('Chegarasiz', 'kg');
        foreach ([[$at, '5'], [$above, '5.000001'], [$below, '4.999999'], [$plain, '0.5']] as [$ingredient, $quantity]) {
            $this->stockIn($ingredient, $quantity);
        }
        $this->sell($minus, '1.2');
        $this->sell($free, '3');
        $this->thresholds()->set($this->branch, array_map(fn (Ingredient $ingredient) => $this->item($ingredient, '5'), [$at, $above, $below, $none, $minus]), $this->manager);

        $low = $this->lowStock()->of($this->store->id, $this->branch->id);
        $this->assertSame([
            'Chegarada' => ['5.000000', '5.000000', true],
            'Yetarli' => ['5.000001', '5.000000', false],
            'Kam' => ['4.999999', '5.000000', true],
            // No balance row counts as nothing held
            'Kirim qilinmagan' => ['0.000000', '5.000000', true],
            'Minusda' => ['-1.200000', '5.000000', true],
            // Without a threshold nothing is low, whatever the balance: below zero is only the "minusda" mark
            'Chegarasiz minus' => ['-3.000000', null, false],
            'Chegarasiz' => ['0.500000', null, false],
        ], collect([$at, $above, $below, $none, $minus, $free, $plain])->mapWithKeys(fn (Ingredient $ingredient) => [
            $ingredient->name => [$low[$ingredient->id]['quantity'], $low[$ingredient->id]['min_quantity'], $low[$ingredient->id]['low']],
        ])->all());
        // An ingredient with neither a balance nor a threshold is not in the answer; asked for by id, only those
        $this->assertArrayNotHasKey($this->meat->id, $low);
        $this->assertSame([$at->id, $plain->id], array_keys($this->lowStock()->of($this->store->id, $this->branch->id, [$at->id, $plain->id, $this->meat->id])));
        // Another branch holds nothing and has no thresholds
        $this->assertSame([], $this->lowStock()->of($this->store->id, $this->otherBranch->id));

        $this->assertTrue(LowStock::isLow('5.000000', '5'));
        $this->assertTrue(LowStock::isLow('-1', '0.000001'));
        $this->assertFalse(LowStock::isLow('5.000001', '5'));
        $this->assertFalse(LowStock::isLow('-100', null));

        // The list of the nightly message: the low ones only, the most urgent first, quantities and nothing else
        $list = $this->lowStock()->low($this->store->id, $this->branch->id);
        $this->assertSame(['Minusda', 'Kirim qilinmagan', 'Kam', 'Chegarada'], array_column($list, 'name'));
        $this->assertSame(
            ['ingredient_id' => $minus->id, 'name' => 'Minusda', 'unit' => 'kg', 'quantity' => '-1.200000', 'min_quantity' => '5.000000', 'negative' => true, 'days_left' => null],
            $list[0],
        );
        $this->assertSame([false, false, false], array_column(array_slice($list, 1), 'negative'));
        // An archived ingredient is nobody's to buy any more
        $below->forceFill(['archived_at' => now()])->save();
        $this->assertSame(['Minusda', 'Kirim qilinmagan', 'Chegarada'], array_column($this->lowStock()->low($this->store->id, $this->branch->id), 'name'));
        $this->assertSame([], $this->lowStock()->low($this->store->id, $this->otherBranch->id));
    }

    public function test_days_left_is_a_hint_from_what_sales_and_qozons_took_in_the_last_seven_days(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->stockIn($this->meat, '100', '9500000');
        $this->stockIn($this->rice, '40');
        $this->stockIn($this->oil, '10');
        // Older than a week: not counted
        $this->sell($this->meat, '50');

        $this->travelTo(Carbon::parse('2026-12-18 12:00:00'));
        $this->sell($this->meat, '10');
        $this->ledgerPost([StockPosting::batchOpen($this->branch->id, $this->meat->id, '4', 7001, now(), 0, '10')]);
        // A write-off and a count are not use: they say nothing about tomorrow's sales
        $this->writeoffs()->create($this->branch, ['reason' => 'spoiled', 'lines' => [['ingredient_id' => $this->meat->id, 'quantity' => '6', 'unit' => 'kg']]], (string) \Illuminate\Support\Str::uuid(), $this->manager);
        $this->sell($this->rice, '40');
        $this->travelTo(Carbon::parse('2026-12-20 08:00:00'));

        $hint = $this->lowStock()->of($this->store->id, $this->branch->id);
        // Meat: 30 kg left, 14 kg used in the week (2 kg a day): 15 days
        $this->assertSame(['30.000000', '15.0'], [$hint[$this->meat->id]['quantity'], $hint[$this->meat->id]['days_left']]);
        // Rice: nothing left: no hint
        $this->assertSame(['0.000000', null], [$hint[$this->rice->id]['quantity'], $hint[$this->rice->id]['days_left']]);
        // Oil: nothing was used: no hint
        $this->assertSame(['10.000000', null], [$hint[$this->oil->id]['quantity'], $hint[$this->oil->id]['days_left']]);

        // Rounded down to one decimal: never more days than there are
        $this->assertSame('3.2', LowStock::daysLeft('1', '2.15'));
        $this->assertSame('0.0', LowStock::daysLeft('0.01', '70'));
        $this->assertNull(LowStock::daysLeft('0', '5'));
        $this->assertNull(LowStock::daysLeft('-2', '5'));
        $this->assertNull(LowStock::daysLeft('5', '0'));
        $this->assertNull(LowStock::daysLeft('5', '-1'));
    }
}
