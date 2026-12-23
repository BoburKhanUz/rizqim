<?php

namespace Tests\Feature\Stock\Api;

use App\Domain\Pos\Stock\StockPosting;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\StockCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * A3 (design 3.2): the variance report of a posted count, on a fixture with hand-computed numbers: receipts (one of
 * them voided), sales, a qozon, a return, a write-off (and a voided one), a sale that arrives after the approval,
 * a first count, a ledger below zero and a surplus without receipts.
 *
 * Rice (kg), between count 1 (48 counted) and count 2 (47 counted):
 *   receipts 20 (+5 received and voided: nets out)          R = 20
 *   sales 6 + 0.5, the 0.5 returned; a qozon took 10        T = 6 + 0.5 - 0.5 + 10 = 16
 *   written off 1.5 (+2 written off and voided: nets out)   W = 1.5
 *   books at count 2: 48 + 20 - 16 - 1.5 = 50.5; counted 47: difference -3.5
 *   actual usage = 48 + 20 - 47 = 21; variance = 21 - 16 - 1.5 = 3.5 (= -difference); 3.5 / 16 = 21.9 %
 *   average: (48 x 10 000 + 240 000) / 68 = 10 588.2353; 3.5 x 10 588.2353 = 37 058.82
 * A sale of 1 kg from before count 2 that is posted after the approval: T = 17, variance 2.5 (14.7 %), 26 470.59.
 */
class StockVarianceApiTest extends TestCase
{
    use RefreshDatabase;
    use StockControlApiFixtures;

    private Ingredient $rice;

    private Ingredient $meat;

    private Ingredient $oil;

    private Ingredient $onion;

    private string $day1;

    private string $day2;

    private string $day3;

    private StockCount $first;

    private StockCount $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->rice = $this->ingredient('Guruch', 'kg', '9000');
        $this->meat = $this->ingredient("Go'sht", 'kg', '80000');
        $this->oil = $this->ingredient("Yog'", 'l');
        $this->onion = $this->ingredient('Piyoz', 'kg');
        [$this->day1, $this->day2, $this->day3] = [now()->addDays(2)->toDateString(), now()->addDays(3)->toDateString(), now()->addDays(4)->toDateString()];
        $branch = $this->branch->id;

        $this->at($this->day1, '10:00');
        $this->received($this->receive([[$this->rice, '50', 'kg', '500000']]));
        $this->at($this->day1, '12:00');
        $this->first = $this->submittedCount([[$this->rice, '48', 'kg'], [$this->meat, '10', 'kg']], $this->manager);
        $this->at($this->day1, '12:05');
        $this->stock('POST', "/counts/{$this->first->uuid}/post")->assertOk();

        $this->at($this->day2, '09:00');
        $this->received($this->receive([[$this->rice, '20', 'kg', '240000']]));
        $this->at($this->day2, '10:00');
        $gift = $this->received($this->receive([[$this->rice, '5', 'kg']]));
        $this->at($this->day2, '10:30');
        $this->stock('POST', "/receipts/{$gift->uuid}/void", ['reason' => 'Adashib kiritilgan'])->assertOk();
        $this->at($this->day2, '11:00');
        $this->sell($this->rice, '6');
        $returned = $this->sell($this->rice, '0.5');
        $this->sell($this->onion, '2');
        $this->at($this->day2, '12:00');
        $this->ledgerPost([StockPosting::batchOpen($branch, $this->rice->id, '10', 7001, now(), 0, '40')]);
        $this->at($this->day2, '13:00');
        $this->ledgerPost([StockPosting::returned($returned)]);
        $this->at($this->day2, '14:00');
        $this->writtenOff($this->writeOff([[$this->rice, '1.5', 'kg']]));
        $wrong = $this->writtenOff($this->writeOff([[$this->rice, '2', 'kg']], 'dropped'));
        $this->stock('POST', "/writeoffs/{$wrong->uuid}/void", ['reason' => 'Xato'])->assertOk();
        $this->at($this->day2, '15:00');
        $this->sell($this->meat, '4');

        $this->at($this->day3, '12:00');
        $this->second = $this->submittedCount([[$this->rice, '47', 'kg'], [$this->meat, '7', 'kg'], [$this->oil, '3', 'l'], [$this->onion, '5', 'kg']], $this->manager);
        $this->at($this->day3, '12:10');
        $this->stock('POST', "/counts/{$this->second->uuid}/post")->assertOk();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $day, string $time): void
    {
        Carbon::setTestNow("{$day} {$time}:00");
    }

    /**
     * @return array<string, array<string, mixed>> the rows by name
     */
    private function rows(string $uuid, mixed $as = null): array
    {
        return collect($this->stock('GET', "/counts/{$uuid}/variance", [], $as)->assertOk()->json('data.rows'))->keyBy('name')->all();
    }

    public function test_the_variance_between_two_counts_is_what_the_hand_computed(): void
    {
        $report = $this->stock('GET', "/counts/{$this->second->uuid}/variance")->assertOk();
        $report->assertJsonPath('data.count.uuid', (string) $this->second->uuid)->assertJsonPath('data.count.status', 'posted')
            ->assertJsonPath('data.count.differing_lines', 4)->assertJsonPath('data.sees_money', true);
        $this->assertSame(["Go'sht", 'Guruch', 'Piyoz', "Yog'"], array_column($report->json('data.rows'), 'name'));
        $rows = $this->rows((string) $this->second->uuid);

        $this->assertSame([
            'ingredient_id' => $this->rice->id, 'name' => 'Guruch', 'base_unit' => 'kg',
            'first_count' => false, 'negative_before' => false, 'no_receipts' => false, 'late_postings' => 0,
            'expected' => '50.500000', 'counted' => '47.000000', 'difference' => '-3.500000',
            'opening' => '48.000000', 'receipts' => '20.000000', 'theoretical' => '16.000000', 'waste' => '1.500000', 'closing' => '47.000000',
            'actual_usage' => '21.000000', 'variance' => '3.500000', 'variance_percent' => '21.9', 'variance_amount' => '37058.82',
        ], $rows['Guruch']);

        // A surplus without a receipt in the period: probably a stock-in nobody typed
        $this->assertSame([
            'ingredient_id' => $this->meat->id, 'name' => "Go'sht", 'base_unit' => 'kg',
            'first_count' => false, 'negative_before' => false, 'no_receipts' => true, 'late_postings' => 0,
            'expected' => '6.000000', 'counted' => '7.000000', 'difference' => '1.000000',
            'opening' => '10.000000', 'receipts' => '0.000000', 'theoretical' => '4.000000', 'waste' => '0.000000', 'closing' => '7.000000',
            'actual_usage' => '3.000000', 'variance' => '-1.000000', 'variance_percent' => '-25.0', 'variance_amount' => '-80000.00',
        ], $rows["Go'sht"]);

        // First counts: only what the approval froze
        $blank = ['opening' => null, 'receipts' => null, 'theoretical' => null, 'waste' => null, 'closing' => null, 'actual_usage' => null, 'variance' => null, 'variance_percent' => null, 'variance_amount' => null];
        $this->assertSame([
            'ingredient_id' => $this->oil->id, 'name' => "Yog'", 'base_unit' => 'l',
            'first_count' => true, 'negative_before' => false, 'no_receipts' => false, 'late_postings' => 0,
            'expected' => '0.000000', 'counted' => '3.000000', 'difference' => '3.000000',
        ] + $blank, $rows["Yog'"]);
        // Sold without any stock-in: the books were below zero when it was counted
        $this->assertSame([
            'ingredient_id' => $this->onion->id, 'name' => 'Piyoz', 'base_unit' => 'kg',
            'first_count' => true, 'negative_before' => true, 'no_receipts' => false, 'late_postings' => 0,
            'expected' => '-2.000000', 'counted' => '5.000000', 'difference' => '7.000000',
        ] + $blank, $rows['Piyoz']);

        // Shortages and surpluses side by side, never netted
        $this->assertSame(['shortage_amount' => '37058.82', 'surplus_amount' => '80000.00', 'shortage_amount_partial' => false, 'surplus_amount_partial' => false], $report->json('data.totals'));
        // Nothing arrived late: the variance is the difference the approval posted, with the other sign
        foreach (['Guruch', "Go'sht"] as $name) {
            $this->assertSame(ltrim($rows[$name]['difference'], '-'), ltrim($rows[$name]['variance'], '-'), $name);
            $this->assertNotSame(str_starts_with($rows[$name]['difference'], '-'), str_starts_with($rows[$name]['variance'], '-'), $name);
        }
    }

    public function test_a_sale_that_arrives_after_the_approval_moves_to_the_theoretical_side(): void
    {
        // Sold an hour before the count, posted an hour after its approval (an offline till)
        $this->at($this->day3, '13:00');
        $this->sell($this->rice, '1', Carbon::parse("{$this->day3} 11:00:00"));
        // Sold after the count: the next period's
        $this->sell($this->rice, '3', Carbon::parse("{$this->day3} 12:30:00"));
        $this->sell($this->meat, '1');

        $report = $this->stock('GET', "/counts/{$this->second->uuid}/variance")->assertOk();
        $rows = collect($report->json('data.rows'))->keyBy('name');
        $this->assertSame(
            ['17.000000', '21.000000', '2.500000', '14.7', '26470.59', 1, '-3.500000', '50.500000'],
            [$rows['Guruch']['theoretical'], $rows['Guruch']['actual_usage'], $rows['Guruch']['variance'], $rows['Guruch']['variance_percent'], $rows['Guruch']['variance_amount'], $rows['Guruch']['late_postings'], $rows['Guruch']['difference'], $rows['Guruch']['expected']],
        );
        $this->assertSame(['-1.000000', 0], [$rows["Go'sht"]['variance'], $rows["Go'sht"]['late_postings']]);
        $this->assertSame(['shortage_amount' => '26470.59', 'surplus_amount' => '80000.00', 'shortage_amount_partial' => false, 'surplus_amount_partial' => false], $report->json('data.totals'));
        // The balance took the late sale on top of the counted quantity: 47 - 1 - 3
        $this->assertSame('43.000000', $this->held($this->rice)[0]);
    }

    public function test_a_first_count_has_only_its_frozen_figures(): void
    {
        $report = $this->stock('GET', "/counts/{$this->first->uuid}/variance")->assertOk();
        $rows = collect($report->json('data.rows'))->keyBy('name');
        $this->assertSame(
            [true, '50.000000', '48.000000', '-2.000000', null, null, null],
            [$rows['Guruch']['first_count'], $rows['Guruch']['expected'], $rows['Guruch']['counted'], $rows['Guruch']['difference'], $rows['Guruch']['opening'], $rows['Guruch']['variance'], $rows['Guruch']['variance_amount']],
        );
        $this->assertSame([true, '0.000000', '10.000000', '10.000000'], [$rows["Go'sht"]['first_count'], $rows["Go'sht"]['expected'], $rows["Go'sht"]['counted'], $rows["Go'sht"]['difference']]);
        $this->assertSame(['shortage_amount' => '0.00', 'surplus_amount' => '0.00', 'shortage_amount_partial' => false, 'surplus_amount_partial' => false], $report->json('data.totals'));
        // What count 2 posted later does not reach back into count 1
        $this->assertSame([0, 0], [$rows['Guruch']['late_postings'], $rows["Go'sht"]['late_postings']]);
    }

    public function test_the_so_m_of_a_variance_is_for_those_who_may_see_costs(): void
    {
        $uuid = (string) $this->second->uuid;
        // A manager approves and reads quantities; without a cost permission no so'm key is in the answer
        $plain = $this->stock('GET', "/counts/{$uuid}/variance", [], $this->manager)->assertOk()->assertJsonPath('data.sees_money', false);
        $plain->assertJsonMissingPath('data.totals')->assertJsonMissingPath('data.rows.0.variance_amount')->assertJsonPath('data.rows.1.variance', '3.500000');
        $this->assertSame([], $this->keysMatching($plain, self::SOM_KEY));
        foreach (['37058', '80000', '10588'] as $figure) {
            $this->assertStringNotContainsString($figure, (string) $plain->getContent());
        }

        $this->grant(UserRole::MANAGER, Permission::COSTS_VIEW);
        $this->stock('GET', "/counts/{$uuid}/variance", [], $this->manager)->assertOk()->assertJsonPath('data.sees_money', true)
            ->assertJsonPath('data.rows.1.variance_amount', '37058.82')->assertJsonPath('data.totals.shortage_amount', '37058.82');
    }
}
