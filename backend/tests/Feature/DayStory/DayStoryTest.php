<?php

namespace Tests\Feature\DayStory;

use App\Domain\Pos\Shifts\ShiftStatus;
use App\Enums\Permission;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\PosShift;
use App\Models\Product;
use App\Models\StopListPeriod;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * "Kechagi kun": GET /owner/reports/day-story. The sum itself is DifferenceTest (unit); here: the sales it is given are the
 * profit report's, what proves a reason, which day is compared, and who sees which figure.
 */
class DayStoryTest extends TestCase
{
    use RefreshDatabase;
    use DayStoryFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStory();
    }

    public function test_yesterday_is_explained_against_the_same_weekday_a_week_before(): void
    {
        $this->burgers(self::BASE, ['12:00' => 10, '18:00' => 10]);
        $this->burgers(self::DAY, ['12:00' => 10]);
        $this->sweepBoth();

        $story = $this->story();

        $this->assertSame([
            'date' => self::DAY, 'finished' => true, 'has_sales' => true, 'mode' => 'profit', 'value' => '330000.00',
            'base_date' => self::BASE, 'base_value' => '660000.00', 'difference' => '-330000.00', 'direction' => 'down',
            'reasons' => [[
                'kind' => 'dish_quantity', 'amount' => '-330000.00', 'name' => 'Cheeseburger', 'channel' => null, 'at' => null, 'quantity' => '10', 'base_quantity' => '20',
                'unit' => 'piece', 'count' => null, 'base_count' => null, 'price' => null, 'base_price' => null,
            ]],
            'other' => '0.00',
        ], $story);
        $this->assertExact($story);
    }

    /** @return array<string, array{0: int}> */
    public static function seeds(): array
    {
        return array_combine(array_map(fn (int $seed) => "seed {$seed}", range(1, 6)), array_map(fn (int $seed) => [$seed], range(1, 6)));
    }

    /** Two branches, the till and online, weights, discounts, dishes with and without a recipe, a price that changed. */
    #[DataProvider('seeds')]
    public function test_whatever_was_sold_the_reasons_add_up_to_the_profit_reports_own_difference(int $seed): void
    {
        mt_srand($seed);
        $soup = $this->makeVariant($this->makeProduct('Mastava'), '30000', ['name' => 'Katta']);
        $this->at('2026-12-12 07:00:00');
        $this->recipe(RecipeTarget::VARIANT, $soup->id, [[$this->meat, 77, 'g']]);
        foreach ([self::BASE, self::DAY] as $date) {
            foreach ([$this->branch->id, $this->otherBranch->id] as $branchId) {
                $shift = $this->shiftOn($date, $branchId);
                for ($i = mt_rand(3, 7); $i > 0; $i--) {
                    $at = $this->utc($date, sprintf('%02d:%02d', mt_rand(9, 22), mt_rand(0, 59)));
                    $quantity = mt_rand(1, 9);
                    $weight = mt_rand(100, 2999);
                    $bill = $this->bill($shift, [
                        ['Cheeseburger', (string) $quantity, (string) ($quantity * mt_rand(48000, 52000)), $this->variant->id],
                        ['Mastava', bcdiv((string) $weight, '1000', 3), (string) ($weight * 30), $soup->id, ['variant_name' => 'Katta', 'unit' => 'kg']],
                        ['Choy', '1', (string) mt_rand(1000, 9000)],
                    ], $at);
                    if (mt_rand(0, 2) === 0) {
                        $this->discount($bill, mt_rand(1, 9999) . '.' . mt_rand(10, 99));
                    }
                }
            }
            for ($i = mt_rand(0, 5); $i > 0; $i--) {
                $this->onlineOrder($date, '13:00', 'Cheeseburger', mt_rand(1, 6), '51000', $this->variant->id, mt_rand(0, 1) ? (string) mt_rand(100, 7000) : '0');
            }
            // Costs what it costs on that day; the second day's meat is dearer
            $this->at($date === self::BASE ? '2026-12-24 07:00:00' : '2026-12-31 07:00:00');
            $this->sweep();
            $this->at('2026-12-28 07:00:00');
            $this->price($this->meat, '131234.57');
        }
        $this->at('2026-12-31 07:00:00');

        $this->assertExact($profit = $this->story());
        $this->assertSame('profit', $profit['mode']);
        $this->assertSame($profit, $this->story(), 'the same figures, the same answer');
        $this->assertExact($revenue = $this->story('', $this->withoutCosts()));
        $this->assertSame('revenue', $revenue['mode']);
        $this->assertNotContains(true, array_map(fn (array $reason) => in_array($reason['kind'], ['ingredient_price', 'dish_cost'], true), $revenue['reasons']));
    }

    private function withoutCosts(): User
    {
        return $this->makeStaff(UserRole::MANAGER, null);
    }

    public function test_a_dish_stopped_for_the_rest_of_the_day_is_named_with_its_time(): void
    {
        $this->burgers(self::BASE, ['12:00' => 10, '18:00' => 10]);
        $this->burgers(self::DAY, ['12:00' => 8]);
        $this->tea(self::DAY, '21:00');
        $this->offSale('product', $this->product->id, '14:10', '23:59');
        $this->sweepBoth();

        $story = $this->story();

        $this->assertSame(['kind' => 'sold_out', 'amount' => '-396000.00', 'name' => 'Cheeseburger', 'at' => '14:10', 'quantity' => '8', 'base_quantity' => '20', 'unit' => 'piece'], $this->facts($story['reasons'][0]));
        $this->assertExact($story);
    }

    /** @return array<string, array{0: \Closure(self): void}> */
    public static function stops(): array
    {
        return [
            'its variant' => [fn (self $test) => $test->offSale('variant', $test->variant->id, '14:10')],
            'an ingredient that closes it' => [fn (self $test) => $test->offSale('ingredient', $test->meat->id, '14:10', null, [$test->product->id])],
            'stopped again before the first stop ended' => [function (self $test) {
                $test->offSale('product', $test->product->id, '14:10', '19:00');
                $test->offSale('variant', $test->variant->id, '18:00');
            }],
            'its last pot ended' => [function (self $test) {
                Product::whereKey($test->product->id)->update(['batch_tracked' => true]);
                $test->qozon($test->product, null, '5', $test->utc(self::DAY, '09:00'), ['quantity_left' => 0, 'closed_at' => $test->utc(self::DAY, '13:00')]);
                $test->qozon($test->product, $test->variant, '3', $test->utc(self::DAY, '13:00'), ['quantity_left' => 0, 'sold_out_at' => $test->utc(self::DAY, '14:10'), 'closed_at' => $test->utc(self::DAY, '23:00')]);
            }],
        ];
    }

    #[DataProvider('stops')]
    public function test_every_way_a_dish_goes_off_sale_counts(\Closure $stop): void
    {
        $this->burgers(self::BASE, ['12:00' => 10, '18:00' => 10]);
        $this->burgers(self::DAY, ['12:00' => 8]);
        $this->tea(self::DAY, '21:00');
        $stop($this);
        $this->sweepBoth();

        $this->assertSame([['sold_out', '14:10']], $this->kinds());
    }

    /** @return array<string, array{0: \Closure(self): void}> */
    public static function noStops(): array
    {
        return [
            'no stop' => [fn (self $test) => null],
            'back on sale before the last sale' => [fn (self $test) => $test->offSale('product', $test->product->id, '14:10', '19:00')],
            'sold after it' => [fn (self $test) => $test->offSale('product', $test->product->id, '11:00')],
            'after the last sale of the branch' => [fn (self $test) => $test->offSale('product', $test->product->id, '21:30')],
            'later than any was sold on the other day' => [fn (self $test) => $test->offSale('product', $test->product->id, '20:00')],
            'another branch' => [fn (self $test) => $test->offSale('product', $test->product->id, '14:10', null, null, $test->otherBranch->id)],
            'an ingredient that did not close it' => [fn (self $test) => $test->offSale('ingredient', $test->meat->id, '14:10', null, [])],
            'a pot is still open' => [function (self $test) {
                Product::whereKey($test->product->id)->update(['batch_tracked' => true]);
                $test->qozon($test->product, null, '5', $test->utc(self::DAY, '09:00'), ['quantity_left' => 0, 'sold_out_at' => $test->utc(self::DAY, '14:10'), 'closed_at' => $test->utc(self::DAY, '14:10')]);
                $test->qozon($test->product, null, '5', $test->utc(self::DAY, '14:30'));
            }],
        ];
    }

    #[DataProvider('noStops')]
    public function test_a_stop_that_the_sales_do_not_confirm_is_not_told(\Closure $stop): void
    {
        $this->burgers(self::BASE, ['12:00' => 10, '18:00' => 10]);
        $this->burgers(self::DAY, ['12:00' => 8]);
        $this->tea(self::DAY, '21:00');
        $stop($this);
        $this->sweepBoth();

        $this->assertSame([['dish_quantity', null]], $this->kinds());
    }

    public function test_a_dish_off_sale_the_whole_day(): void
    {
        $this->burgers(self::BASE, ['12:00' => 10]);
        $this->tea(self::BASE, '21:00', 100);
        $this->tea(self::DAY, '11:00', 100);
        $this->tea(self::DAY, '21:00');
        $this->offSale('product', $this->product->id, '07:00');
        $this->sweepBoth();

        // Too few of the day's sales have a cost: takings
        $story = $this->story();
        $this->assertSame('revenue', $story['mode']);
        $this->assertSame(['kind' => 'not_on_sale', 'amount' => '-500000.00', 'name' => 'Cheeseburger', 'quantity' => '0', 'base_quantity' => '10', 'unit' => 'piece'], $this->facts($story['reasons'][0]));
        $this->assertExact($story);
    }

    public function test_of_two_branches_a_dish_ran_out_only_when_it_did_in_both(): void
    {
        foreach ([$this->branch->id, $this->otherBranch->id] as $branchId) {
            $this->burgers(self::BASE, ['12:00' => 10, '18:00' => 10], $branchId);
            $this->burgers(self::DAY, ['12:00' => 8], $branchId);
            $this->tea(self::DAY, '21:00', 1, $branchId);
        }
        $this->offSale('product', $this->product->id, '14:10');
        $this->sweepBoth();

        $this->assertSame([['dish_quantity', null]], $this->kinds());
        $this->assertSame([['sold_out', '14:10']], $this->kinds('?branch_id=' . $this->branch->id));
        $this->assertSame([['dish_quantity', null]], $this->kinds('?branch_id=' . $this->otherBranch->id));

        $this->offSale('product', $this->product->id, '15:20', null, null, $this->otherBranch->id);
        $this->assertSame([['sold_out', '15:20']], $this->kinds());
    }

    public function test_discounts_and_online_orders_are_counted(): void
    {
        $shift = $this->shiftOn(self::BASE);
        $this->discount($this->bill($shift, [['Cheeseburger', '10', '500000', $this->variant->id]], $this->utc(self::BASE, '12:00')), '20000');
        $shift = $this->shiftOn(self::DAY);
        foreach (['12:00', '13:00'] as $time) {
            $this->discount($this->bill($shift, [['Cheeseburger', '5', '250000', $this->variant->id]], $this->utc(self::DAY, $time)), '40000');
        }
        $this->onlineOrder(self::DAY, '14:00', 'Cheeseburger', 2, '50000', $this->variant->id);
        $this->onlineOrder(self::DAY, '15:00', 'Cheeseburger', 2, '50000', $this->variant->id, '10000');
        $this->sweepBoth();

        $story = $this->story();
        $this->assertExact($story);
        // 4 burgers more in one dish or one channel: the same money, so the dish's
        $this->assertSame([
            ['kind' => 'dish_quantity', 'amount' => '132000.00', 'name' => 'Cheeseburger', 'quantity' => '4', 'base_quantity' => '0', 'unit' => 'piece'],
            ['kind' => 'discount', 'amount' => '-70000.00', 'count' => 3, 'base_count' => 1],
        ], array_map($this->facts(...), $story['reasons']));
    }

    public function test_more_orders_through_one_channel_over_several_dishes(): void
    {
        $soup = $this->makeVariant($this->makeProduct('Mastava'), '30000');
        $this->at('2026-12-12 07:00:00');
        $this->recipe(RecipeTarget::VARIANT, $soup->id, [[$this->meat, 100, 'g']]);
        $this->at('2026-12-31 07:00:00');
        $this->burgers(self::BASE, ['12:00' => 10]);
        $this->burgers(self::DAY, ['12:00' => 10]);
        $this->onlineOrder(self::BASE, '14:00', 'Cheeseburger', 1, '50000', $this->variant->id);
        foreach (['14:00', '15:00', '16:00'] as $time) {
            $this->onlineOrder(self::DAY, $time, 'Cheeseburger', 1, '50000', $this->variant->id);
            $this->onlineOrder(self::DAY, $time, 'Mastava', 1, '30000', $soup->id);
        }
        $this->sweepBoth();

        $story = $this->story();
        $this->assertExact($story);
        $this->assertSame([['kind' => 'channel_orders', 'amount' => '126000.00', 'channel' => 'online', 'count' => 6, 'base_count' => 1]], array_map($this->facts(...), $story['reasons']));
    }

    public function test_a_raised_menu_price_is_a_reason_and_an_unproven_one_is_not(): void
    {
        $sell = function (string $date, int $price) {
            $this->bill($this->shiftOn($date), [['Cheeseburger', '10', (string) (10 * $price), $this->variant->id]], $this->utc($date, '12:00'));
        };
        $sell(self::BASE, 50000);
        $sell(self::DAY, 56000);
        $this->sweepBoth();

        $story = $this->story();
        $this->assertSame([[], '60000.00'], [$story['reasons'], $story['other']], 'the lines were dearer, the menu says nothing of it');

        foreach (['50000' => '2026-12-20 07:00:00', '56000' => '2026-12-26 07:00:00', '70000' => '2026-12-31 05:00:00'] as $price => $from) {
            DB::table('menu_price_history')->insert(['store_id' => $this->store->id, 'product_variant_id' => $this->variant->id, 'channel' => 'pos_hall', 'price' => $price, 'effective_from' => $from]);
        }
        $story = $this->story();
        $this->assertSame(['kind' => 'menu_price', 'amount' => '60000.00', 'name' => 'Cheeseburger', 'quantity' => '10', 'base_quantity' => '10', 'unit' => 'piece', 'price' => '56000.00', 'base_price' => '50000.00'], $this->facts($story['reasons'][0]));
        $this->assertExact($story);
    }

    public function test_a_dearer_ingredient_is_named_when_the_stock_ledger_proves_it(): void
    {
        $this->at('2026-12-22 07:00:00');
        $this->stockIn($this->meat, '15', '1500000');
        $this->stockIn($this->bun, '1000', '2000000');
        $this->burgers(self::BASE, ['12:00' => 100]);
        $this->at('2026-12-24 07:00:00');
        $this->sweep();
        // The old meat is used up: the next costs 120 000 a kilo
        $this->at('2026-12-28 07:00:00');
        $this->stockIn($this->meat, '100', '12000000');
        $this->burgers(self::DAY, ['12:00' => 100]);
        $this->at('2026-12-31 07:00:00');
        $this->sweep();

        $story = $this->story();
        $this->assertSame([['kind' => 'ingredient_price', 'amount' => '-300000.00', 'name' => "Go'sht", 'quantity' => '15', 'unit' => 'kg', 'price' => '120000.00', 'base_price' => '100000.00']], array_map($this->facts(...), $story['reasons']));
        $this->assertSame('0.00', $story['other']);
        $this->assertExact($story);
    }

    public function test_a_dish_that_costs_more_by_its_recipe_names_no_ingredient(): void
    {
        $this->burgers(self::BASE, ['12:00' => 100]);
        $this->at('2026-12-24 07:00:00');
        $this->sweep();
        // 180 g of meat instead of 150, at the same price
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 180, 'g'], [$this->bun, 1, 'piece']]);
        $this->burgers(self::DAY, ['12:00' => 100]);
        $this->at('2026-12-31 07:00:00');
        $this->sweep();

        $story = $this->story();
        $this->assertSame([['kind' => 'dish_cost', 'amount' => '-300000.00']], array_map($this->facts(...), $story['reasons']));
        $this->assertExact($story);
    }

    public function test_a_dish_that_got_its_recipe_between_the_days_is_never_a_reason(): void
    {
        $soup = $this->makeVariant($this->makeProduct('Mastava'), '30000');
        foreach ([self::BASE, self::DAY] as $date) {
            $this->bill($this->shiftOn($date), [['Cheeseburger', '20', '1000000', $this->variant->id], ['Mastava', '10', '300000', $soup->id]], $this->utc($date, '12:00'));
            $this->at($date === self::BASE ? '2026-12-24 07:00:00' : '2026-12-31 07:00:00');
            $this->sweep();
            $this->recipe(RecipeTarget::VARIANT, $soup->id, [[$this->meat, 100, 'g']]);
        }

        // Another day of the same sales: 200 000 of the profit is only known now
        $story = $this->story();
        $this->assertSame(['profit', '200000.00', [], '200000.00'], [$story['mode'], $story['difference'], $story['reasons'], $story['other']]);
        $this->assertExact($story);
    }

    public function test_nothing_tells_of_costs_to_who_may_not_see_them(): void
    {
        $this->burgers(self::BASE, ['12:00' => 20]);
        $this->burgers(self::DAY, ['12:00' => 10]);
        $this->sweepBoth();
        $manager = $this->withoutCosts();

        $story = $this->story('', $manager);
        $this->assertSame(['revenue', '500000.00', '1000000.00', '-500000.00'], [$story['mode'], $story['value'], $story['base_value'], $story['difference']]);
        $this->assertSame([['dish_quantity', '-500000.00']], array_map(fn (array $reason) => [$reason['kind'], $reason['amount']], $story['reasons']));
        $this->assertStringNotContainsString('330000', (string) json_encode($story));

        // The owner's answer kept a minute is not the manager's
        Cache::flush();
        $this->assertSame('profit', $this->ask($this->owner, '/owner/reports/day-story')->json('data.mode'));
        $this->assertSame('revenue', $this->ask($manager, '/owner/reports/day-story')->json('data.mode'));

        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::COSTS_VIEW, true, $this->owner);
        $this->assertSame('profit', $this->story('', $manager->fresh())['mode']);
    }

    public function test_the_day_compared_with_is_the_nearest_same_weekday_that_sold_something(): void
    {
        $this->burgers(self::DAY, ['12:00' => 10]);
        $this->sweepBoth();
        $this->assertSame([true, 'none', null, null, [], null], $this->comparison());

        foreach (['2026-11-25' => null, '2026-12-02' => '2026-12-02', '2026-12-09' => '2026-12-09', '2026-12-16' => '2026-12-16', self::BASE => self::BASE] as $date => $base) {
            $this->burgers($date, ['12:00' => 20]);
            $this->assertSame($base, $this->story()['base_date'], (string) $date);
        }
        // Not a day whose shift was never closed
        PosShift::where('business_date', self::BASE)->update(['status' => ShiftStatus::OPEN->value, 'closed_at' => null]);
        $this->assertSame('2026-12-16', $this->story()['base_date']);
    }

    /** @return list<mixed> */
    private function comparison(string $query = ''): array
    {
        $story = $this->story($query);

        return [$story['has_sales'], $story['direction'], $story['base_date'], $story['difference'], $story['reasons'], $story['other']];
    }

    public function test_a_day_that_is_not_over_has_no_figures(): void
    {
        $this->burgers(self::BASE, ['12:00' => 20]);
        $this->burgers(self::DAY, ['12:00' => 10]);
        $shift = PosShift::where('business_date', self::DAY)->firstOrFail();
        $shift->update(['status' => ShiftStatus::OPEN->value, 'closed_at' => null]);

        $story = $this->story();
        $this->assertSame([false, null, 'none', null], [$story['finished'], $story['value'], $story['direction'], $story['base_date']]);

        // Closed a moment later: not the kept answer of before
        $shift->update(['status' => ShiftStatus::CLOSED->value, 'closed_at' => now()]);
        $this->assertTrue($this->ask($this->owner, '/owner/reports/day-story')->json('data.finished'));

        // Today: over once its shifts were closed, never before the first one
        $this->assertFalse($this->story('?date=2026-12-31')['finished']);
        $this->burgers('2026-12-31', ['11:00' => 1]);
        $this->assertTrue($this->story('?date=2026-12-31')['finished']);
        $this->assertFalse($this->story('?date=2027-01-01')['finished']);
    }

    public function test_a_day_without_sales_and_a_day_almost_the_same(): void
    {
        $this->burgers(self::BASE, ['12:00' => 100]);
        $this->assertSame([false, 'none', null, null, [], null], $this->comparison());

        $this->burgers(self::DAY, ['12:00' => 101]);
        $this->sweepBoth();
        $this->assertSame([true, 'same', self::BASE, '33000.00', [], '33000.00'], $this->comparison());
    }

    public function test_who_may_read_it(): void
    {
        foreach ([$this->branch->id => 10, $this->otherBranch->id => 5] as $branchId => $count) {
            $this->burgers(self::BASE, ['12:00' => $count * 2], $branchId);
            $this->burgers(self::DAY, ['12:00' => $count], $branchId);
        }
        $this->assertSame('750000.00', $this->story('', $this->withoutCosts())['value']);
        // A branch-bound manager: their branch, whatever they ask for
        $this->assertSame('500000.00', $this->story('', $this->manager)['value']);
        $path = '/owner/reports/day-story';
        $this->ask($this->manager, "{$path}?branch_id={$this->otherBranch->id}")->assertForbidden();
        $this->ask($this->cashier, $path)->assertForbidden();
        $foreign = $this->makeStaff(UserRole::OWNER, null, $this->makeStore('Boshqa'));
        $this->assertFalse($this->story('?date=' . self::DAY, $foreign)['has_sales']);
        $this->ask($foreign, "{$path}?branch_id={$this->branch->id}")->assertNotFound();
        $this->ask($this->owner, "{$path}?date=30.12.2026")->assertStatus(422);

        $this->givePin($this->manager, '5926');
        $pin = $this->pinSession($this->till, $this->manager, '5926');
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->withBearer($pin)->getJson('/api/v1' . $path)->assertForbidden();
    }

    public function test_it_reads_the_same_number_of_times_however_much_was_sold(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->story();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->burgers(self::BASE, ['12:00' => 20]);
        $this->burgers(self::DAY, ['12:00' => 10]);
        $this->sweepBoth();
        $few = $count();
        for ($i = 0; $i < 5; $i++) {
            $dish = $this->makeVariant($this->makeProduct("Taom {$i}"), '30000');
            $this->bill(PosShift::where('business_date', self::DAY)->firstOrFail(), [["Taom {$i}", '3', '90000', $dish->id]], $this->utc(self::DAY, '15:00'));
        }
        $this->assertSame($few, $count());
        $this->assertSame(0, StopListPeriod::query()->count());
    }

    private function tea(string $date, string $time, int $quantity = 1, ?int $branchId = null): void
    {
        $shift = PosShift::where('business_date', $date)->where('branch_id', $branchId ?? $this->branch->id)->first() ?? $this->shiftOn($date, $branchId);
        $this->bill($shift, [['Choy', (string) $quantity, (string) ($quantity * 5000)]], $this->utc($date, $time));
    }

    /** @return list<array{0: string, 1: string|null}> */
    private function kinds(string $query = ''): array
    {
        return array_map(fn (array $reason) => [$reason['kind'], $reason['at']], $this->story($query)['reasons']);
    }
}
