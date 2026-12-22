<?php

namespace Tests\Feature\Costing\Domain;

use App\Domain\Pos\Costing\CostingRevision;
use App\Domain\Pos\Costing\IngredientPrices;
use App\Models\AuditLog;
use App\Models\IngredientPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * A1: the ingredient price journal (IngredientPrices): append-only history, the price at an instant, no row and no
 * audit line for an unchanged price, what cannot be priced, the bulk save.
 */
class IngredientPricesTest extends TestCase
{
    use RefreshDatabase;
    use CostingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    public function test_a_price_is_appended_and_the_price_at_an_instant_is_the_one_in_force_then(): void
    {
        $meat = $this->ingredient("Go'sht");
        $this->assertNull($this->prices()->current($meat));

        $this->travelTo(Carbon::parse('2026-12-01 09:00:00'));
        $first = $this->prices()->set($meat, '95000', 'Chorsu', $this->owner);
        $this->travelTo(Carbon::parse('2026-12-10 09:00:00'));
        $second = $this->prices()->set($meat, '110000.5', null, $this->owner);
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));

        $this->assertSame('95000.0000', $first->price);
        $this->assertSame(['manual', 'Chorsu', $this->owner->id], [$first->source, $first->note, $first->created_by]);
        $this->assertSame('110000.5000', $this->prices()->current($meat)->price);
        $this->assertTrue($second->is($this->prices()->current($meat)));

        $this->assertNull($this->prices()->at($meat, Carbon::parse('2026-12-01 08:59:59')));
        $this->assertSame('95000.0000', $this->prices()->at($meat, Carbon::parse('2026-12-01 09:00:00'))->price);
        $this->assertSame('95000.0000', $this->prices()->at($meat, Carbon::parse('2026-12-10 08:59:59'))->price);
        $this->assertSame('110000.5000', $this->prices()->at($meat, Carbon::parse('2026-12-10 09:00:00'))->price);

        // The old row is untouched: history is never rewritten
        $this->assertSame('95000.0000', $first->fresh()->price);
        $history = $this->prices()->history($meat);
        $this->assertSame(['110000.5000', '95000.0000'], $history->pluck('price')->all());
        $this->assertSame($this->owner->name, $history->first()->author->name);
        $this->assertCount(1, $this->prices()->history($meat, 1));

        // Two prices in the same second: the later save wins
        $this->prices()->set($meat, '111000');
        $this->prices()->set($meat, '112000');
        $this->assertSame('112000.0000', $this->prices()->current($meat)->price);
        $this->assertSame('112000.0000', $this->prices()->at($meat, now())->price);
    }

    public function test_an_unchanged_price_writes_nothing_and_a_change_is_audited(): void
    {
        $oil = $this->ingredient("Yog'", 'l');
        $revision = CostingRevision::of($this->store->id);

        $this->assertNotNull($this->prices()->set($oil, '21000', null, $this->owner));
        $this->assertGreaterThan($revision, $revision = CostingRevision::of($this->store->id));
        $this->assertNull($this->prices()->set($oil, '21000.0000', null, $this->owner));
        $this->assertNull($this->prices()->set($oil, 21000, null, $this->owner));
        $this->assertSame($revision, CostingRevision::of($this->store->id), 'nothing changed, no cached figure is dropped');
        $this->assertNotNull($this->prices()->set($oil, '0', null, $this->owner), 'a free ingredient is a price too');

        $this->assertSame(2, IngredientPrice::where('ingredient_id', $oil->id)->count());
        $logs = AuditLog::where('action', 'ingredient.price_changed')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame(['price' => '21000.0000'], $logs[0]->after);
        $this->assertSame(['price' => '21000.0000'], $logs[1]->before);
        $this->assertSame(['price' => '0.0000'], $logs[1]->after);
        $this->assertSame(["Yog'", 'l'], [$logs[0]->payload_json['ingredient'], $logs[0]->payload_json['unit']]);
        $this->assertSame([$this->store->id, $this->owner->id], [$logs[0]->store_id, $logs[0]->user_id]);
    }

    public function test_what_cannot_be_priced(): void
    {
        $meat = $this->ingredient("Go'sht");
        foreach (['-1', '1.23456', 'abc', '', '1e3', '12345678901', '1,5', ' '] as $bad) {
            $this->assertInvalid('price', fn () => $this->prices()->set($meat, $bad));
        }
        $this->assertSame('9999999999.9999', $this->prices()->set($meat, IngredientPrices::MAX)->price);

        $this->assertInvalid('price', fn () => $this->prices()->set($this->ingredient('Sous', 'l', null, 'prepared'), '100'), 'retseptidan');
        $this->assertInvalid('price', fn () => $this->prices()->set($this->ingredient('Eski', null), '100'), "o'lchov birligini");
        $archived = $this->ingredient('Arxiv');
        $archived->forceFill(['archived_at' => now()])->save();
        $this->assertInvalid('price', fn () => $this->prices()->set($archived, '100'), 'arxiv');

        $this->assertSame(1, IngredientPrice::count());
    }

    public function test_the_bulk_save_is_all_or_nothing_and_skips_unchanged_prices(): void
    {
        $meat = $this->ingredient("Go'sht", 'kg', '95000');
        $rice = $this->ingredient('Guruch', 'kg', '18000');
        $egg = $this->ingredient('Tuxum', 'piece');
        $foreign = $this->ingredient('Begona', 'kg', null, 'raw', $this->makeStore('Other'));

        $result = $this->prices()->setMany($this->store->id, [
            ['ingredient_id' => $meat->id, 'price' => '110000'],
            ['ingredient_id' => $rice->id, 'price' => '18000'],
            ['ingredient_id' => $egg->id, 'price' => '1500', 'note' => 'bozor'],
        ], $this->owner);
        $this->assertSame(['changed' => [$meat->id, $egg->id], 'unchanged' => [$rice->id]], $result);
        $this->assertSame('bozor', $this->prices()->current($egg)->note);
        $this->assertSame(4, IngredientPrice::count());

        // One bad row: nothing of the batch is saved
        $this->assertInvalid('prices.1.price', fn () => $this->prices()->setMany($this->store->id, [
            ['ingredient_id' => $meat->id, 'price' => '120000'],
            ['ingredient_id' => $rice->id, 'price' => '-5'],
        ]));
        $this->assertInvalid('prices.1.ingredient_id', fn () => $this->prices()->setMany($this->store->id, [
            ['ingredient_id' => $meat->id, 'price' => '120000'],
            ['ingredient_id' => $foreign->id, 'price' => '5'],
        ]));
        $this->assertInvalid('prices', fn () => $this->prices()->setMany($this->store->id, [
            ['ingredient_id' => $meat->id, 'price' => '120000'],
            ['ingredient_id' => $meat->id, 'price' => '130000'],
        ]));
        $this->assertInvalid('prices', fn () => $this->prices()->setMany($this->store->id, array_fill(0, IngredientPrices::MAX_BULK + 1, ['ingredient_id' => $meat->id, 'price' => '1'])));
        $this->assertSame('110000.0000', $this->prices()->current($meat)->price);
        $this->assertSame(4, IngredientPrice::count());
        $this->assertNull($this->prices()->current($foreign));
    }

    public function test_the_journal_refuses_a_negative_price_and_losing_its_ingredient(): void
    {
        $meat = $this->ingredient("Go'sht", 'kg', '95000');

        $refused = function (callable $write): string {
            try {
                \Illuminate\Support\Facades\DB::transaction($write);
            } catch (\Illuminate\Database\QueryException $e) {
                return (string) $e->getCode();
            }

            return 'accepted';
        };
        // CHECK price >= 0
        $this->assertSame('23514', $refused(fn () => IngredientPrice::create(['store_id' => $this->store->id, 'ingredient_id' => $meat->id, 'price' => '-1', 'effective_from' => now()])));
        // The foreign key: a priced ingredient cannot be deleted from under its history
        $this->assertContains($refused(fn () => $meat->delete()), ['23503']);
        $this->assertTrue($meat->fresh()->exists);
    }
}
