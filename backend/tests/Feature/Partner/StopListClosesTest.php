<?php

namespace Tests\Feature\Partner;

use App\Domain\Pos\Menu\StopCloses;
use App\Domain\Pos\Setup\FormatProfile;
use App\Domain\Pos\Setup\PosModule;
use App\Domain\Pos\Setup\PosSettings;
use App\Features\Features;
use App\Models\Branch;
use App\Models\DailySet;
use App\Models\Ingredient;
use App\Models\MenuBatch;
use App\Models\Modifier;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StopListEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Feature\PosFastFood\ComboFixtures;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H2-F (docs/PHASE8_PLAN.md 6.8, "Stop-list"): each entry of a branch's stop-list says which dishes cannot be
 * sold because of it (`closes`): those the till shows as stopped and checkout refuses, no others; only in a store with
 * the partner app.
 */
class StopListClosesTest extends TestCase
{
    use ComboFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCombo();
        $this->branch->forceFill(['pos_settings' => PosSettings::withFormat($this->branch->pos_settings, FormatProfile::FAST_FOOD, [PosModule::INGREDIENT_STOPLIST->value => true])])->save();
        Feature::for($this->store)->activate(Features::PARTNER_APP);
    }

    public function test_an_ingredient_closes_the_dishes_that_cannot_do_without_it(): void
    {
        $chicken = $this->ingredient('Tovuq', [$this->chickenLavash], optional: [$this->lavash]);
        $this->assertSame([$this->chickenLavash->product_id], $this->stop('ingredient', $chicken->id)['closes']['products']);
        $this->assertClosedAsTheTillSays();
    }

    public function test_it_closes_the_kompleks_and_the_kombo_that_are_made_of_those_dishes_too(): void
    {
        $this->makeCombo();
        $set = $this->kompleks([$this->chickenLavash, $this->pepsi]);
        $flour = $this->ingredient('Un', [$this->chickenLavash]);
        $this->assertSame([$this->chickenLavash->product_id, $set->id], $this->stop('ingredient', $flour->id)['closes']['products'], 'the kombo still has another lavash');
        $this->assertClosedAsTheTillSays();

        // Now the kombo has none left: each of the two has its share in it
        $meat = $this->ingredient("Go'sht", [$this->lavash]);
        $this->assertSame($this->sorted([$this->lavash->product_id, $this->comboProduct->id]), $this->sorted($this->stop('ingredient', $meat->id)['closes']['products']));
        $this->assertSame($this->sorted([$this->chickenLavash->product_id, $set->id, $this->comboProduct->id]), $this->closes('ingredient', $flour->id));
        $this->assertClosedAsTheTillSays();
    }

    public function test_an_extra_closes_the_dish_that_cannot_be_ordered_without_a_choice_that_is_left(): void
    {
        $bread = $this->makeGroup('Non', ['Oq' => '0', 'Qora' => '0'], ['is_required' => true, 'min_select' => 1, 'max_select' => 1], [], $this->pepsi->product);
        $white = $this->modifier($bread, 'Oq');
        $black = $this->modifier($bread, 'Qora');
        $this->assertSame([], $this->stop('modifier', $white->id)['closes']['products'], 'the other one is left');
        $this->line($this->pepsi, $black)->assertCreated();

        $this->assertSame([$this->pepsi->product_id], $this->stop('modifier', $black->id)['closes']['products']);
        $this->assertSame([$this->pepsi->product_id], $this->closes('modifier', $white->id), 'and because of the first one as well');
        $this->line($this->pepsi, $black)->assertStatus(422);
        $this->line($this->pepsi)->assertStatus(422);

        // A choice that need not be made closes nothing
        $this->assertSame([], $this->stop('modifier', $this->modifier($this->meat, 'Pishloq')->id)['closes']['products']);
        // Two are asked for: one that may be taken twice is enough, one that may not is not
        $sauce = $this->makeGroup('Sous', ['Ketchup' => '0', 'Mayonez' => '0'], ['min_select' => 2, 'max_select' => 2], [], $this->fanta->product);
        $mayo = $this->modifier($sauce, 'Mayonez');
        $this->assertSame([$this->fanta->product_id], $this->stop('modifier', $mayo->id)['closes']['products']);
        $this->modifier($sauce, 'Ketchup')->update(['max_quantity' => 2]);
        $this->assertSame([], $this->closes('modifier', $mayo->id));
    }

    public function test_the_rule_of_the_dish_itself_counts_and_a_group_that_was_never_enough_is_nobodys_doing(): void
    {
        // Required by this dish only (the pivot), not by the group
        $bread = $this->makeGroup('Non', ['Oq' => '0'], [], ['is_required' => true], $this->pepsi->product);
        $this->fanta->product->modifierGroups()->attach($bread->id);
        $this->assertSame([$this->pepsi->product_id], $this->stop('modifier', $this->modifier($bread, 'Oq')->id)['closes']['products']);

        $three = $this->makeGroup('Uchta', ['Bir' => '0', 'Ikki' => '0'], ['min_select' => 3], [], $this->ayran->product);
        $this->assertSame([], $this->stop('modifier', $this->modifier($three, 'Bir')->id)['closes']['products']);
        // A group or an extra switched off in the menu asks for nothing and helps nobody
        $bread->update(['is_active' => false]);
        $this->assertSame([], $this->closes('modifier', $this->modifier($bread, 'Oq')->id));
    }

    public function test_an_extra_that_comes_with_the_last_choice_of_a_kombo_closes_it(): void
    {
        $this->makeCombo();
        $beef = $this->modifier($this->meat, "Mol go'shtli");
        $this->assertSame([], $this->stop('modifier', $beef->id)['closes']['products']);
        $this->assertSame([$this->comboProduct->id], $this->stop('product', $this->chickenLavash->product_id)['closes']['products']);
        $this->assertSame([$this->comboProduct->id], $this->closes('modifier', $beef->id));
        $this->assertClosedAsTheTillSays();
    }

    public function test_a_dish_and_a_size_close_what_is_made_of_them_and_do_not_name_themselves(): void
    {
        $set = $this->kompleks([$this->lavash, $this->pepsi]);
        $this->assertSame([$set->id], $this->stop('product', $this->lavash->product_id)['closes']['products']);
        $this->assertSame([$set->id], $this->stop('variant', $this->pepsi->id)['closes']['products']);
        $this->assertSame([], $this->stop('variant', $this->fanta->id)['closes']['products']);
        $this->assertClosedAsTheTillSays();
        DailySet::query()->update(['is_active' => false]);
        $this->assertSame([], $this->closes('variant', $this->pepsi->id));
    }

    public function test_a_kombo_whose_other_choices_are_sold_out_or_hidden_is_closed_by_the_last_stop(): void
    {
        $this->makeCombo();
        $this->chickenLavash->product->update(['batch_tracked' => true]); // no batch is open: sold out
        $this->assertSame([$this->comboProduct->id], $this->stop('product', $this->lavash->product_id)['closes']['products']);
        $this->assertClosedAsTheTillSays();
        MenuBatch::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_id' => $this->chickenLavash->product_id, 'quantity_produced' => 5, 'quantity_left' => 5, 'started_at' => now()]);
        $this->assertSame([], $this->closes('product', $this->lavash->product_id));
    }

    public function test_another_branch_and_an_entry_that_is_over_close_nothing(): void
    {
        $chicken = $this->ingredient('Tovuq', [$this->chickenLavash]);
        $this->stop('ingredient', $chicken->id, ['until' => now()->addHour()->toIso8601String()]);
        $this->assertSame([], $this->entries($this->otherBranch));
        $this->travel(61)->minutes();
        $this->assertSame([], $this->entries());
    }

    public function test_without_the_partner_app_the_answers_are_as_they_were(): void
    {
        $chicken = $this->ingredient('Tovuq', [$this->chickenLavash]);
        $this->stop('ingredient', $chicken->id);
        $with = $this->entries();
        Feature::for($this->store)->deactivate(Features::PARTNER_APP);
        $without = $this->entries();
        $this->assertSame(['id', 'branch_id', 'type', 'subject_id', 'subject_uuid', 'name', 'reason', 'until', 'created_by', 'created_by_name', 'created_at'], array_keys($without[0]));
        $this->assertSame($without, array_map(fn (array $entry) => array_diff_key($entry, ['closes' => 1]), $with));
        $this->assertArrayNotHasKey('closes', $this->asStaff()->postJson('/api/v1/owner/stop-list', ['branch_id' => $this->branch->id, 'type' => 'product', 'id' => $this->pepsi->product_id])->assertCreated()->json('data'));
    }

    public function test_the_answer_has_the_shape_of_the_contract(): void
    {
        $this->stop('ingredient', $this->ingredient('Tovuq', [$this->chickenLavash])->id);
        $this->stop('modifier', $this->modifier($this->meat, 'Pishloq')->id, ['reason' => 'Tugadi', 'until' => now()->addHour()->toIso8601String()]);
        PartnerContract::assertMatches('stop_list.list', $this->asStaff()->getJson("/api/v1/owner/stop-list?branch_id={$this->branch->id}")->assertOk()->json());
    }

    public function test_a_long_list_costs_no_more_questions_than_a_short_one(): void
    {
        $this->makeCombo();
        $this->kompleks([$this->lavash, $this->pepsi]);
        $count = function () {
            $entries = StopListEntry::query()->where('branch_id', $this->branch->id)->active()->get();
            DB::flushQueryLog();
            DB::enableQueryLog();
            StopCloses::of(Branch::query()->findOrFail($this->branch->id), $entries);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->stop('ingredient', $this->ingredient('Tovuq', [$this->chickenLavash])->id);
        $bread = $this->makeGroup('Non', ['Oq' => '0', 'Qora' => '0'], ['is_required' => true], [], $this->ayran->product);
        $this->stop('modifier', $this->modifier($bread, 'Oq')->id);
        $short = $count();
        $this->stop('ingredient', $this->ingredient('Un', [$this->lavash, $this->fanta])->id);
        $this->stop('modifier', $this->modifier($bread, 'Qora')->id);
        $this->stop('product', $this->pepsi->product_id);
        $this->stop('variant', $this->hotSauce->id);
        $this->assertSame($short, $count());
    }

    /** What the entries say they close, and what the till shows as stopped besides the entries' own dishes: the same. */
    private function assertClosedAsTheTillSays(): void
    {
        $entries = $this->entries();
        $said = array_merge(...array_map(fn (array $entry) => $entry['closes']['products'], $entries));
        $own = array_column(array_filter($entries, fn (array $entry) => $entry['type'] === 'product'), 'subject_id');
        $till = $this->getJson("/api/v1/catalog/availability?store_id={$this->store->id}&branch_id={$this->branch->id}")->assertOk()->json('data.branches.0.stopped.products');
        $this->assertSame($this->sorted(array_diff($till, $own)), $this->sorted(array_diff($said, $own)));
        foreach ($entries as $entry) {
            $this->assertSame([], $entry['closes']['variants'], 'a dish named here is closed in every size');
        }
    }

    /** @return array<string, mixed> the answer's entry */
    private function stop(string $type, int $id, array $over = []): array
    {
        return $this->asStaff()->postJson('/api/v1/owner/stop-list', $over + ['branch_id' => $this->branch->id, 'type' => $type, 'id' => $id])->assertCreated()->json('data');
    }

    /** @return list<int> */
    private function closes(string $type, int $id): array
    {
        $entry = collect($this->entries())->first(fn (array $entry) => $entry['type'] === $type && $entry['subject_id'] === $id);

        return $this->sorted($entry['closes']['products']);
    }

    /** @return list<array<string, mixed>> */
    private function entries(?Branch $branch = null): array
    {
        return $this->asStaff()->getJson('/api/v1/owner/stop-list?branch_id=' . ($branch ?? $this->branch)->id)->assertOk()->json('data.entries');
    }

    private function asStaff(): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($this->owner, 'sanctum');
    }

    private function line(ProductVariant $variant, ?Modifier $modifier = null): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->order([['variant_id' => $variant->uuid, 'quantity' => 1, 'modifiers' => $modifier !== null ? [$modifier->uuid] : []]], [], $this->makeCustomer());
    }

    /**
     * @param  list<ProductVariant>  $dishes
     * @param  list<ProductVariant>  $optional
     */
    private function ingredient(string $name, array $dishes, array $optional = []): Ingredient
    {
        $ingredient = Ingredient::create(['store_id' => $this->store->id, 'name' => $name]);
        foreach ([[$dishes, true], [$optional, false]] as [$list, $critical]) {
            foreach ($list as $variant) {
                $ingredient->products()->attach($variant->product_id, ['is_critical' => $critical]);
            }
        }

        return $ingredient;
    }

    /** @param  list<ProductVariant>  $parts */
    private function kompleks(array $parts): Product
    {
        $product = $this->makeProduct('Kompleks');
        $this->makeVariant($product, '40000');
        $set = DailySet::create(['store_id' => $this->store->id, 'product_id' => $product->id, 'is_active' => true]);
        foreach ($parts as $i => $variant) {
            $set->items()->create(['product_variant_id' => $variant->id, 'quantity' => 1, 'sort_order' => $i]);
        }

        return $product;
    }

    /**
     * @param  array<int>  $ids
     * @return list<int>
     */
    private function sorted(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }
}
