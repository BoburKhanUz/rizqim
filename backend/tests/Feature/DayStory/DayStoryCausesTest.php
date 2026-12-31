<?php

namespace Tests\Feature\DayStory;

use App\Domain\Pos\Shifts\ShiftStatus;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\PosShift;
use App\Models\ProductVariant;
use App\Models\StopListPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * "Kechagi kun" never names a false cause: a reason is told only for the money it really explains, and the rest goes to
 * another true reason or to the other ones. A burger brings 33 000 so'm (50 000 less what it costs).
 */
class DayStoryCausesTest extends TestCase
{
    use RefreshDatabase;
    use DayStoryFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStory();
    }

    /** Another dish with a recipe: 30 000 so'm, 10 000 of them its cost */
    private function soup(string $name = 'Mastava', bool $recipe = true): ProductVariant
    {
        $soup = $this->makeVariant($this->makeProduct($name), '30000');
        if ($recipe) {
            $this->at('2026-12-12 07:00:00');
            $this->recipe(RecipeTarget::VARIANT, $soup->id, [[$this->meat, 100, 'g']]);
            $this->at('2026-12-31 07:00:00');
        }

        return $soup;
    }

    /** Both days of [burgers, soups], the soup's recipe written between them. @return array<string, mixed> */
    private function recipeBetween(array $base, array $day): array
    {
        $soup = $this->soup('Mastava', false);
        foreach ([self::BASE => $base, self::DAY => $day] as $date => [$burgers, $soups]) {
            $this->bill($this->shiftOn($date), [
                ['Cheeseburger', (string) $burgers, (string) ($burgers * 50000), $this->variant->id],
                ['Mastava', (string) $soups, (string) ($soups * 30000), $soup->id],
            ], $this->utc($date, '12:00'));
            $this->at($date === self::BASE ? '2026-12-24 07:00:00' : '2026-12-31 07:00:00');
            $this->sweep();
            $this->recipe(RecipeTarget::VARIANT, $soup->id, [[$this->meat, 100, 'g']]);
        }

        return $this->story();
    }

    public function test_a_recipe_written_between_the_days_makes_no_day_better(): void
    {
        // The same sales on both days; the profit report knows 400 000 more now, only because the soup got its recipe
        $story = $this->recipeBetween([20, 20], [20, 20]);

        $this->assertSame(['profit', '1060000.00', '660000.00', '660000.00'], [$story['mode'], $story['value'], $story['compared_value'], $story['base_value']]);
        $this->assertSame(['same', '0.00', [], '0.00'], [$story['direction'], $story['difference'], $story['reasons'], $story['other']]);
        $this->assertExact($story);
    }

    public function test_the_dishes_known_on_both_days_are_compared_and_nothing_else(): void
    {
        $story = $this->recipeBetween([20, 20], [15, 20]);

        $this->assertSame(['495000.00', '660000.00', '-165000.00'], [$story['compared_value'], $story['base_value'], $story['difference']]);
        $this->assertSame([['dish_quantity', 'Cheeseburger', '-165000.00']], $this->told($story));
        $this->assertSame('0.00', $story['other']);
        $this->assertExact($story);
    }

    public function test_when_the_dishes_known_on_both_days_are_too_few_the_takings_are_compared(): void
    {
        // Both days cover enough of their own sales (53 % and 100 %), but only 36 % of the day is known on both
        $story = $this->recipeBetween([20, 29], [10, 30]);

        $this->assertSame(['revenue', '1400000.00', null, '1870000.00', null], [$story['mode'], $story['value'], $story['compared_value'], $story['base_value'], $story['coverage_percent']]);
        $this->assertExact($story);
    }

    public function test_a_dish_that_ran_out_explains_what_was_sold_after_that_hour_a_week_before(): void
    {
        $this->burgers(self::BASE, ['12:00' => 10, '18:00' => 4]);
        $this->burgers(self::DAY, ['12:00' => 5]);
        $this->tea(self::DAY, '21:00');
        $this->offSale('product', $this->product->id, '14:10');
        $this->sweepBoth();

        $story = $this->story();
        $this->assertSame([['dish_quantity', 'Cheeseburger', '-165000.00'], ['sold_out', 'Cheeseburger', '-132000.00']], $this->told($story));
        $this->assertSame(['14:10', '4'], [$story['reasons'][1]['at'], $story['reasons'][1]['base_quantity']]);
        $this->assertExact($story);
    }

    public function test_a_stop_shortly_before_the_last_sale_is_no_early_end(): void
    {
        $this->burgers(self::BASE, ['12:00' => 10, '20:45' => 5]);
        $this->burgers(self::DAY, ['12:00' => 8]);
        $this->tea(self::DAY, '21:00');
        $this->offSale('product', $this->product->id, '20:15');
        $this->sweepBoth();

        $this->assertSame([['dish_quantity', 'Cheeseburger', '-231000.00']], $this->told($this->story()));
    }

    public function test_a_dish_stopped_for_another_reason_did_not_run_out(): void
    {
        $this->burgers(self::BASE, ['12:00' => 10, '18:00' => 10]);
        $this->burgers(self::DAY, ['12:00' => 10]);
        $this->tea(self::DAY, '21:00');
        $this->offSale('product', $this->product->id, '14:10');
        StopListPeriod::query()->update(['ran_out' => false]);
        $this->sweepBoth();

        $this->assertSame([['taken_off', 'Cheeseburger', '-330000.00']], $this->told($this->story()));
    }

    public function test_dear_additions_never_make_the_dish_dearer(): void
    {
        $burgers = ['Cheeseburger', '20', '1000000', $this->variant->id];
        $this->bill($this->shiftOn(self::BASE), [$burgers], $this->utc(self::BASE, '12:00'));
        // 10 000 of cheese on every burger, and 6 000 of it is what the cheese costs
        $cheese = $this->bill($this->shiftOn(self::DAY), [['Cheeseburger', '20', '1200000', $this->variant->id, ['modifiers_total' => '10000']]], $this->utc(self::DAY, '12:00'));
        $this->sweepBoth();
        DB::table('order_item_costs')->whereIn('order_item_id', $cheese->items()->pluck('order_item_id'))->update(['modifiers_cost' => 120000, 'cost_total' => DB::raw('cost_total + 120000')]);

        $story = $this->story();
        $this->assertSame([['additions', null, '80000.00']], $this->told($story));
        $this->assertSame(['80000.00', '0.00'], [$story['reasons'][0]['price'], $story['reasons'][0]['base_price']]);
        $this->assertSame('0.00', $story['other']);
        $this->assertExact($story);

        $takings = $this->story('', $this->makeStaff(UserRole::MANAGER, null));
        $this->assertSame([['additions', null, '200000.00']], $this->told($takings));
    }

    public function test_a_price_raised_in_the_middle_of_the_day_counts_from_then_on(): void
    {
        $this->burgers(self::BASE, ['12:00' => 10]);
        $shift = $this->shiftOn(self::DAY);
        $this->bill($shift, [['Cheeseburger', '4', '200000', $this->variant->id]], $this->utc(self::DAY, '12:00'));
        // 6 at the new price, and 3 000 of additions on each
        $this->bill($shift, [['Cheeseburger', '6', '378000', $this->variant->id, ['modifiers_total' => '3000']]], $this->utc(self::DAY, '16:00'));
        foreach (['50000' => '2026-12-20 07:00:00', '60000' => $this->utc(self::DAY, '15:00')] as $price => $from) {
            DB::table('menu_price_history')->insert(['store_id' => $this->store->id, 'product_variant_id' => $this->variant->id, 'channel' => 'pos_hall', 'price' => $price, 'effective_from' => $from]);
        }
        $this->sweepBoth();

        $story = $this->story();
        $this->assertSame([['menu_price', 'Cheeseburger', '60000.00'], ['additions', null, '18000.00']], $this->told($story));
        $this->assertSame('6', $story['reasons'][0]['quantity']);
        $this->assertExact($story);
    }

    public function test_more_orders_bring_an_average_bill_each_and_a_bigger_bill_is_a_reason_of_its_own(): void
    {
        $dishes = array_map(fn (int $i) => $this->soup("Taom {$i}"), range(1, 5));
        $order = fn (string $date, string $time, int $each) => $this->bill(
            PosShift::where('business_date', $date)->first() ?? $this->shiftOn($date),
            array_map(fn (ProductVariant $dish, int $i) => ["Taom {$i}", (string) $each, (string) ($each * 30000), $dish->id], $dishes, range(1, 5)),
            $this->utc($date, $time),
        );
        // 4 orders of 150 000 (100 000 of profit); then 5 of 300 000
        foreach (['10:00', '11:00', '12:00', '13:00'] as $time) {
            $order(self::BASE, $time, 1);
        }
        foreach (['10:00', '11:00', '12:00', '13:00', '14:00'] as $time) {
            $order(self::DAY, $time, 2);
        }
        $this->sweepBoth();

        $story = $this->story();
        $this->assertSame([['average_bill', null, '500000.00'], ['channel_orders', null, '100000.00']], $this->told($story));
        [$bill, $orders] = $story['reasons'];
        $this->assertSame(['hall', '300000.00', '150000.00'], [$bill['channel'], $bill['price'], $bill['base_price']]);
        $this->assertSame(['hall', 5, 4], [$orders['channel'], $orders['count'], $orders['base_count']]);
        $this->assertExact($story);
    }

    public function test_a_branch_that_sold_on_one_of_the_days_only_is_the_first_reason_with_all_its_money(): void
    {
        Branch::whereKey($this->otherBranch->id)->update(['name' => 'Chilonzor']);
        $this->burgers(self::BASE, ['12:00' => 20]);
        $this->burgers(self::DAY, ['12:00' => 9]);
        $this->burgers(self::BASE, ['12:00' => 10], $this->otherBranch->id);
        $this->sweepBoth();

        $story = $this->story();
        $this->assertSame([['branch_closed', 'Chilonzor', '-330000.00'], ['dish_quantity', 'Cheeseburger', '-363000.00']], $this->told($story));
        $this->assertSame(['9', '20'], [$story['reasons'][1]['quantity'], $story['reasons'][1]['base_quantity']], 'the dish in the branch that sold on both days');
        $this->assertExact($story);
    }

    public function test_a_branch_that_opened_since_is_said(): void
    {
        Branch::whereKey($this->otherBranch->id)->update(['name' => 'Chilonzor']);
        $this->burgers(self::BASE, ['12:00' => 10]);
        $this->burgers(self::DAY, ['12:00' => 10]);
        $this->burgers(self::DAY, ['12:00' => 5], $this->otherBranch->id);
        $this->sweepBoth();

        $this->assertSame([['branch_opened', 'Chilonzor', '165000.00']], $this->told($this->story()));
    }

    public function test_a_holiday_is_no_day_to_compare_with_and_is_said_when_it_was_yesterday(): void
    {
        $this->burgers('2026-12-16', ['12:00' => 10]);
        $this->burgers(self::BASE, ['12:00' => 20]);
        $this->burgers(self::DAY, ['12:00' => 10]);
        $this->sweepBoth();
        $this->assertSame([self::BASE, false], [$this->story()['base_date'], $this->story()['holiday']]);

        $this->holiday(self::BASE);
        $this->assertSame(['2026-12-16', false], [$this->story()['base_date'], $this->story()['holiday']]);
        $this->holiday(self::DAY);
        $this->assertSame([self::BASE, true], [$this->story()['base_date'], $this->story()['holiday']]);
    }

    private function holiday(string $date): void
    {
        $this->branch->refresh()->forceFill(['pos_settings' => ['holidays' => [$date]] + (array) $this->branch->getAttribute('pos_settings')])->save();
    }

    public function test_a_day_that_sold_next_to_nothing_is_not_compared_with(): void
    {
        foreach (['2026-12-02' => 20, '2026-12-09' => 20, '2026-12-16' => 20, self::BASE => 5, self::DAY => 20] as $date => $count) {
            $this->burgers($date, ['12:00' => $count]);
        }
        $this->sweepBoth();
        $this->assertSame('2026-12-16', $this->story()['base_date']);

        $this->burgersMore(self::BASE, 1);
        $this->assertSame(self::BASE, $this->story()['base_date'], '30 % of the usual day is a day');
    }

    private function burgersMore(string $date, int $count): void
    {
        $this->bill(PosShift::where('business_date', $date)->firstOrFail(), [['Cheeseburger', (string) $count, (string) ($count * 50000), $this->variant->id]], $this->utc($date, '13:00'));
    }

    public function test_why_nothing_is_compared_is_said_as_it_is(): void
    {
        $this->assertSame(['no_sales', 'future', 'open'], [$this->story()['state'], $this->story('?date=2027-01-01')['state'], $this->story('?date=2026-12-31')['state']]);

        $this->burgers(self::DAY, ['12:00' => 10]);
        $this->assertSame(['no_base', null], [$this->story()['state'], $this->story()['base_date']]);

        $this->burgers(self::BASE, ['12:00' => 10]);
        PosShift::where('business_date', self::BASE)->update(['status' => ShiftStatus::OPEN->value, 'closed_at' => null]);
        $story = $this->story();
        $this->assertSame(['base_open', self::BASE, null, 'none'], [$story['state'], $story['base_date'], $story['base_value'], $story['direction']]);
    }

    public function test_how_much_of_the_sales_the_profit_is_of(): void
    {
        foreach ([self::BASE, self::DAY] as $date) {
            $this->burgers($date, ['12:00' => 18]);
            $this->tea($date, '13:00', 70);
        }
        $this->sweepBoth();
        $this->assertSame(['profit', '72.0', null], [$this->story()['mode'], $this->story()['coverage_percent'], $this->story()['compared_value']]);

        $this->assertNull($this->story('', $this->makeStaff(UserRole::MANAGER, null))['coverage_percent'], 'no trace of costs for who may not see them');
    }

    private function tea(string $date, string $time, int $quantity = 1): void
    {
        $shift = PosShift::where('business_date', $date)->where('branch_id', $this->branch->id)->first() ?? $this->shiftOn($date);
        $this->bill($shift, [['Choy', (string) $quantity, (string) ($quantity * 5000)]], $this->utc($date, $time));
    }

    /** @return list<array{0: string, 1: string|null, 2: string}> */
    private function told(array $story): array
    {
        return array_map(fn (array $reason) => [$reason['kind'], $reason['name'], $reason['amount']], $story['reasons']);
    }
}
