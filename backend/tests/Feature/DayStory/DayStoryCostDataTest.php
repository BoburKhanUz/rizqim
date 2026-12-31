<?php

namespace Tests\Feature\DayStory;

use App\Domain\Pos\Costing\Recipes;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * "Kechagi kun" explains what was sold, for how much and at what purchase prices: never what somebody typed into the cards.
 * With the same sales, prices, discounts and purchase prices on both days, any change of recipes, cards, holidays or settings
 * gives no reason and a difference of nothing.
 */
class DayStoryCostDataTest extends TestCase
{
    use RefreshDatabase;
    use DayStoryFixtures;

    private ProductVariant $osh;

    private ProductVariant $tea;

    private Ingredient $sauce;

    private Modifier $cheese;

    private Modifier $salad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStory();
        $this->at('2026-12-12 07:00:00');
        $this->osh = $this->makeVariant($this->makeProduct('Osh'), '30000');
        $this->tea = $this->makeVariant($this->makeProduct('Choy'), '5000');
        $this->sauce = $this->ingredient('Qayla', 'kg', null, 'prepared');
        $group = ModifierGroup::create(['store_id' => $this->store->id, 'name' => "Qo'shimcha"]);
        [$this->cheese, $this->salad] = array_map(fn (string $name) => Modifier::create(['modifier_group_id' => $group->id, 'name' => $name, 'price_delta' => '2000']), ['Pishloq', 'Salat']);
        $this->recipe(RecipeTarget::INGREDIENT, $this->sauce->id, [[$this->meat, 200, 'g']]);
        // 100 g of meat and 50 g of a sauce that is a fifth meat: 11 000 so'm
        $this->recipe(RecipeTarget::PRODUCT, $this->osh->product_id, [[$this->meat, 100, 'g'], [$this->sauce, 50, 'g']]);
        $this->recipe(RecipeTarget::MODIFIER, $this->cheese->id, [[$this->meat, 10, 'g']]);
    }

    /** The very same day twice, and $change between them. */
    private function twice(\Closure $change, int $osh = 5, ?int $oshNow = null): array
    {
        foreach ([self::BASE => $osh, self::DAY => $oshNow ?? $osh] as $date => $count) {
            $this->at($this->utc($date, '09:00'));
            $extra = ['modifiers' => [['id' => $this->cheese->id, 'quantity' => 1], ['id' => $this->salad->id, 'quantity' => 1]], 'modifiers_total' => '4000'];
            $bill = $this->bill($this->shiftOn($date), [
                ['Cheeseburger', '40', '2000000', $this->variant->id],
                ['Osh', (string) $count, (string) ($count * 34000), $this->osh->id, $extra],
                ['Choy', '4', '20000', $this->tea->id],
                ['Tushlik', '2', '64000', null, ['set_parts' => [['variant_id' => $this->osh->id, 'quantity' => 1]]]],
                ['Kombo', '1', '60000', null],
            ], $this->utc($date, '12:00'));
            $combo = OrderItem::where('order_id', $bill->order_id)->where('product_name', 'Kombo')->firstOrFail();
            foreach ([[$this->variant->id, 'Cheeseburger'], [$this->osh->id, 'Osh']] as [$variantId, $name]) {
                $part = OrderItem::create(['order_id' => $bill->order_id, 'product_variant_id' => $variantId, 'product_name' => $name, 'quantity' => 1, 'unit' => 'piece', 'unit_price' => '0', 'total_price' => '0']);
                $part->forceFill(['combo_parent_id' => $combo->id, 'created_at' => $this->utc($date, '12:00')])->saveQuietly();
            }
            $this->at($date === self::BASE ? '2026-12-24 07:00:00' : '2026-12-31 07:00:00');
            $this->sweep();
            if ($date === self::BASE) {
                $change->call($this);
            }
        }

        return $this->story();
    }

    /** @return iterable<string, array{0: \Closure}> */
    public static function cards(): iterable
    {
        yield 'nothing' => [function () {}];
        yield 'more meat in the recipe' => [fn () => $this->recipe(RecipeTarget::PRODUCT, $this->osh->product_id, [[$this->meat, 200, 'g'], [$this->sauce, 50, 'g']])];
        yield 'another yield' => [fn () => $this->recipe(RecipeTarget::PRODUCT, $this->osh->product_id, [[$this->meat, 100, 'g'], [$this->sauce, 50, 'g']], 2)];
        yield 'a loss when it is cleaned' => [fn () => $this->recipe(RecipeTarget::PRODUCT, $this->osh->product_id, [[$this->meat, 100, 'g', 30], [$this->sauce, 50, 'g']])];
        yield 'another ingredient' => [fn () => $this->recipe(RecipeTarget::PRODUCT, $this->osh->product_id, [[$this->bun, 3, 'piece']])];
        yield 'a recipe of its own for the variant' => [fn () => $this->recipe(RecipeTarget::VARIANT, $this->osh->id, [[$this->meat, 170, 'g']])];
        yield 'the recipe of the sauce' => [fn () => $this->recipe(RecipeTarget::INGREDIENT, $this->sauce->id, [[$this->meat, 900, 'g']])];
        yield 'the recipe of an addition' => [fn () => $this->recipe(RecipeTarget::MODIFIER, $this->cheese->id, [[$this->meat, 90, 'g']])];
        yield 'the first recipe of an addition' => [fn () => $this->recipe(RecipeTarget::MODIFIER, $this->salad->id, [[$this->meat, 80, 'g']])];
        yield 'an addition that takes something away' => [fn () => $this->recipe(RecipeTarget::MODIFIER, $this->salad->id, [[$this->meat, -500, 'g']])];
        yield 'the first recipe of a dish' => [fn () => $this->recipe(RecipeTarget::VARIANT, $this->tea->id, [[$this->meat, 20, 'g']])];
        yield 'how much of the qozon a portion is' => [fn () => $this->osh->update(['batch_consumption' => '1.500'])];
        yield 'a holiday in the other branch' => [fn () => $this->holidays($this->otherBranch, [self::BASE, self::DAY])];
        yield 'a holiday here' => [fn () => $this->holidays($this->branch, [self::DAY])];
        yield 'how much has to be known' => [fn () => config(['reports.daily.profit_min_coverage_percent' => 90])];
        yield 'no recipe any more' => [function () {
            foreach ([[RecipeTarget::PRODUCT, $this->osh->product_id], [RecipeTarget::MODIFIER, $this->cheese->id]] as [$target, $id]) {
                app(Recipes::class)->remove((int) $this->store->id, $target, $id, app(Recipes::class)->current((int) $this->store->id, $target, $id)->version_no, $this->owner);
            }
        }];
        yield 'all of it' => [function () {
            foreach (self::cards() as $name => [$change]) {
                if ($name !== 'all of it') {
                    $change->call($this);
                }
            }
        }];
    }

    #[DataProvider('cards')]
    public function test_the_same_sales_at_the_same_purchase_prices_are_the_same_day_whatever_the_cards_say(\Closure $change): void
    {
        $story = $this->twice($change);

        $this->assertSame(['compared', self::BASE, 'same', '0.00', [], '0.00'], [$story['state'], $story['base_date'], $story['direction'], $story['difference'], $story['reasons'], $story['other']]);
        $this->assertExact($story);
    }

    public function test_only_the_dish_whose_card_was_changed_is_left_out(): void
    {
        $story = $this->twice(function () {
            $this->recipe(RecipeTarget::PRODUCT, $this->osh->product_id, [[$this->meat, 200, 'g'], [$this->sauce, 50, 'g']]);
            // 1 000 so'm more on the bun of 40 burgers
            $this->price($this->bun, '3000');
        });

        $this->assertSame([['ingredient_price', 'Bulochka', '-40000.00']], $this->told($story));
        $this->assertSame(['profit', '1320000.00', '1280000.00', '0.00'], [$story['mode'], $story['base_value'], $story['compared_value'], $story['other']]);
    }

    public function test_an_addition_with_a_new_recipe_leaves_its_dish_in(): void
    {
        $this->at('2026-12-13 07:00:00');
        $this->recipe(RecipeTarget::PRODUCT, $this->osh->product_id, [[$this->meat, 100, 'g']]);
        $story = $this->twice(fn () => $this->recipe(RecipeTarget::MODIFIER, $this->salad->id, [[$this->meat, 80, 'g']]), 30, 25);

        // 5 portions fewer at 20 000 each; what the additions brought (also 5 x 4 000 less) is not compared
        $this->assertSame([['dish_quantity', 'Osh', '-100000.00']], $this->told($story));
        $this->assertSame('0.00', $story['other']);
        $this->assertExact($story);
    }

    public function test_when_the_dishes_left_out_moved_the_day_its_takings_are_compared(): void
    {
        // A third fewer portions of a dish whose card was changed: 340 000 so'm of takings no profit would tell of
        $change = fn () => $this->recipe(RecipeTarget::PRODUCT, $this->osh->product_id, [[$this->meat, 200, 'g']]);
        $story = $this->twice($change, 30, 20);

        $this->assertSame(['revenue', '-340000.00', null, null], [$story['mode'], $story['difference'], $story['compared_value'], $story['coverage_percent']]);
        $this->assertSame([['dish_quantity', 'Osh', '-300000.00'], ['additions', null, '-40000.00']], $this->told($story));
        $this->assertExact($story);
    }

    public function test_the_dishes_left_out_may_move_by_a_twentieth_of_the_takings(): void
    {
        // The teas have no recipe: 1 000 000 of 2 000 000 so'm, then 60 000 or 140 000 less
        foreach ([[self::BASE, 200], ['2026-12-29', 188], [self::DAY, 172], ['2026-12-22', 200]] as [$date, $teas]) {
            $this->bill($this->shiftOn($date), [['Cheeseburger', '20', '1000000', $this->variant->id], ['Choy', (string) $teas, (string) ($teas * 5000), $this->tea->id]], $this->utc($date, '12:00'));
        }
        $this->sweepBoth();

        $of = fn (string $date) => array_intersect_key($this->story("?date={$date}"), ['mode' => 1, 'difference' => 1]);
        $this->assertSame(['mode' => 'profit', 'difference' => '0.00'], $of('2026-12-29'), '3 %');
        $this->assertSame(['mode' => 'revenue', 'difference' => '-140000.00'], $of(self::DAY), '7 %');
    }

    public function test_a_dish_sold_below_its_cost_says_so_before_anything_else(): void
    {
        $this->at('2026-12-13 07:00:00');
        $this->recipe(RecipeTarget::PRODUCT, $this->osh->product_id, [[$this->meat, 400, 'g']]);

        $story = $this->twice(function () {}, 20, 5);
        // 30 000 so'm each for what costs 40 000: 15 fewer are 150 000 better
        $this->assertSame([['sold_at_loss', 'Osh', '150000.00']], array_slice($this->told($story), 0, 1));
        $this->assertSame(['5', '20', 'piece', '10000.00'], [$story['reasons'][0]['quantity'], $story['reasons'][0]['base_quantity'], $story['reasons'][0]['unit'], $story['reasons'][0]['price']]);
        $this->assertNotContains('channel_orders', array_column($story['reasons'], 'kind'));
        $this->assertExact($story);

        $takings = $this->story('', $this->makeStaff(UserRole::MANAGER, null));
        $this->assertNotContains('sold_at_loss', array_column($takings['reasons'], 'kind'), 'no trace of costs for who may not see them');
    }

    public function test_the_money_given_back_is_said_and_not_taken_off(): void
    {
        $before = $this->twice(function () {});
        $this->assertNull($before['refunded']);
        $this->refund(self::BASE, '70000');
        $this->assertNull($this->story()['refunded'], 'the other day\'s are not this day\'s');
        $this->refund(self::DAY, '2000000');
        $this->refund(self::DAY, '500000');

        $this->assertSame(['refunded' => '2500000.00'] + $before, ['refunded' => $this->story()['refunded']] + $this->story());
        $this->assertSame('2500000.00', $this->story('', $this->makeStaff(UserRole::MANAGER, null))['refunded']);
    }

    public function test_a_holiday_of_one_branch_is_no_holiday_of_the_others(): void
    {
        foreach (['2026-12-16', self::BASE, self::DAY] as $date) {
            $this->burgers($date, ['12:00' => 20]);
            $this->burgers($date, ['12:00' => 20], $this->otherBranch->id);
        }
        $this->sweepBoth();
        $of = fn (Branch $branch) => $this->story('?branch_id=' . $branch->id);

        $this->holidays($this->otherBranch, [self::BASE]);
        $this->assertSame([self::BASE, self::BASE, '2026-12-16'], [$this->story()['base_date'], $of($this->branch)['base_date'], $of($this->otherBranch)['base_date']]);
        $this->holidays($this->branch, [self::BASE]);
        $this->assertSame('2026-12-16', $this->story()['base_date'], 'a holiday of all that sold');

        $this->holidays($this->otherBranch, [self::DAY]);
        $this->assertSame([false, false, true], [$this->story()['holiday'], $of($this->branch)['holiday'], $of($this->otherBranch)['holiday']]);
        $this->holidays($this->branch, [self::DAY]);
        $this->assertTrue($this->story()['holiday']);
    }

    /** @param  list<string>  $dates */
    private function holidays(Branch $branch, array $dates): void
    {
        $branch->refresh()->forceFill(['pos_settings' => ['holidays' => $dates] + (array) $branch->getAttribute('pos_settings')])->save();
    }

    /** @return list<array{0: string, 1: string|null, 2: string}> */
    private function told(array $story): array
    {
        return array_map(fn (array $reason) => [$reason['kind'], $reason['name'], $reason['amount']], $story['reasons']);
    }
}
