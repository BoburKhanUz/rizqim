<?php

namespace Tests\Feature\Stock\Control;

use App\Domain\Pos\Stock\Control\CountVariance;
use App\Domain\Pos\Stock\Control\LowStock;
use App\Domain\Pos\Stock\Control\WasteReport;
use App\Domain\Pos\Stock\StockPosting;
use App\Domain\Pos\Stock\StockReceipts;
use App\Domain\Pos\Stock\StockView;
use App\Models\Ingredient;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\StockWriteoff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A3 money review.
 *
 * S2: the reversal of a voided receipt or write-off belongs to the moment of the row it reverses (occurred_at), not
 * to the moment of the void: a count taken in between sees the document and its void net out, whenever the void is
 * typed. posted_at stays the moment of the void (the ledger's order, the average's history).
 *
 * NIT1: the days-left hint counts what was used by when it happened, takes returns off, and divides by the days the
 * branch's ledger has really been live when that is less than a week.
 *
 * NIT3: a waste figure that lacks unpriced rows says so (`amount_partial`).
 */
class StockControlMoneyReviewTest extends TestCase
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
        $this->meat = $this->ingredient("Go'sht", 'kg', '90000');
        $this->rice = $this->ingredient('Guruch', 'kg', '18000');
        $this->oil = $this->ingredient("Paxta yog'i", 'l');
        $this->at('08:00:00');
    }

    private function at(string $time, string $day = '2026-12-20'): void
    {
        $this->travelTo(Carbon::parse("{$day} {$time}"));
    }

    /** A receipt through the stock-in form, as the owner types it. */
    private function receipt(Ingredient $ingredient, string $quantity, ?string $amount): StockReceipt
    {
        $line = ['ingredient_id' => $ingredient->id, 'quantity' => $quantity, 'unit' => 'kg'] + ($amount === null ? [] : ['amount' => $amount]);

        return app(StockReceipts::class)->create($this->branch, ['branch_id' => $this->branch->id, 'lines' => [$line], 'confirm' => true], (string) Str::uuid(), $this->owner, true)['receipt'];
    }

    private function writeOff(Ingredient $ingredient, string $quantity, string $unit = 'kg', string $reason = 'spoiled'): StockWriteoff
    {
        return $this->writeoffs()->create($this->branch, ['reason' => $reason, 'confirm' => true, 'lines' => [['ingredient_id' => $ingredient->id, 'quantity' => $quantity, 'unit' => $unit]]], (string) Str::uuid(), $this->manager)['writeoff'];
    }

    /**
     * @return array<string, mixed>
     */
    private function variance(StockCount $count, Ingredient $ingredient): array
    {
        return collect(app(CountVariance::class)->of($count->fresh(), true)['rows'])->keyBy('ingredient_id')->all()[$ingredient->id];
    }

    public function test_s2_a_receipt_from_before_the_count_voided_before_its_approval_is_not_adjusted_away_twice(): void
    {
        $this->receipt($this->rice, '5', '90000');
        $this->at('09:00:00');
        // Typed by mistake: nothing arrived
        $phantom = $this->receipt($this->rice, '10', '180000');
        $this->at('10:00:00');
        // The shelf holds 5 kg
        $count = $this->submitted([[$this->rice, '5']]);
        $this->at('10:30:00');
        app(StockReceipts::class)->void($phantom, 'xato', $this->owner);

        $this->at('11:00:00');
        // The void belongs to 09:00, before the count: the books held 5 kg at the count, nothing to adjust
        $review = $this->counts()->review($count->fresh());
        $this->assertSame(['5.000000', '5.000000', '0.000000'], [$review[0]['counted'], $review[0]['expected'], $review[0]['difference']]);
        $this->counts()->post($count, $this->owner);
        $this->assertSame([], $this->adjusted($count));
        $this->assertSame('5.000000', $this->held($this->rice)[0]);

        // The reversal: happened when the receipt did, posted when it was voided
        $reversal = StockMovement::where('source_type', StockMovement::SOURCE_RECEIPT)->where('source_id', $phantom->id)->where('quantity', '<', 0)->sole();
        $this->assertSame(['2026-12-20 09:00:00', '2026-12-20 10:30:00', '-10.000000', '-180000.00'], [
            $reversal->occurred_at->toDateTimeString(), $reversal->posted_at->toDateTimeString(), (string) $reversal->quantity, (string) $reversal->amount,
        ]);
        $this->assertSame('2026-12-20 10:30:00', $phantom->fresh()->voided_at->toDateTimeString());
        $this->assertReplays();
    }

    public function test_s2_a_write_off_from_before_the_count_voided_before_its_approval_is_not_given_back_twice(): void
    {
        $this->receipt($this->rice, '10', '180000');
        $this->at('09:00:00');
        // A slip: nothing was thrown away
        $writeoff = $this->writeOff($this->rice, '4');
        $this->at('10:00:00');
        $count = $this->submitted([[$this->rice, '10']]);
        $this->at('10:30:00');
        $this->writeoffs()->void($writeoff, 'xato', $this->owner);

        $this->at('11:00:00');
        $this->counts()->post($count, $this->owner);
        $this->assertSame([], $this->adjusted($count));
        $this->assertSame(['10.000000', '18000.0000'], $this->held($this->rice));

        $reversal = StockMovement::where('source_type', StockMovement::SOURCE_WRITEOFF)->where('source_id', $writeoff->id)->where('quantity', '>', 0)->sole();
        $this->assertSame(['2026-12-20 09:00:00', '2026-12-20 10:30:00', '4.000000'], [$reversal->occurred_at->toDateTimeString(), $reversal->posted_at->toDateTimeString(), (string) $reversal->quantity]);
        $this->assertSame('2026-12-20 10:30:00', $writeoff->fresh()->voided_at->toDateTimeString());
        $this->assertReplays();
    }

    public function test_s2_a_document_from_after_the_count_voided_before_its_approval_still_nets_out(): void
    {
        $this->receipt($this->rice, '10', '180000');
        $this->at('10:00:00');
        $count = $this->submitted([[$this->rice, '9']]);
        // Both typed after the count, both voided before the approval: neither is part of what the count saw
        $this->at('10:10:00');
        $receipt = $this->receipt($this->rice, '3', '54000');
        $writeoff = $this->writeOff($this->rice, '2');
        $this->at('10:30:00');
        app(StockReceipts::class)->void($receipt, 'xato', $this->owner);
        $this->writeoffs()->void($writeoff, 'xato', $this->owner);

        $this->at('11:00:00');
        $this->counts()->post($count, $this->owner);
        $this->assertSame([$this->rice->id => '-1.000000'], $this->adjusted($count));
        $this->assertSame('9.000000', $this->held($this->rice)[0]);
        $this->assertReplays();
    }

    public function test_s2_a_write_off_voided_after_a_posted_count_nets_out_in_its_own_period_and_is_flagged_late(): void
    {
        $this->at('07:00:00');
        $this->receipt($this->rice, '20', '360000');
        $first = $this->submitted([[$this->rice, '20']]);
        $this->counts()->post($first, $this->owner);
        $this->at('08:00:00');
        $writeoff = $this->writeOff($this->rice, '4');
        $this->at('09:00:00');
        // Really thrown away: the shelf holds 16
        $second = $this->submitted([[$this->rice, '16']]);
        $this->counts()->post($second, $this->owner);
        $before = $this->variance($second, $this->rice);
        $this->assertSame(['4.000000', '0.000000', 0], [$before['waste'], $before['variance'], $before['late_postings']]);

        $this->at('10:00:00');
        // Voided by mistake after the count was approved: the books say 20, the shelf holds 16
        $this->writeoffs()->void($writeoff, 'xato', $this->owner);
        $this->assertSame('20.000000', $this->held($this->rice)[0]);
        $this->sell($this->rice, '2', Carbon::parse('2026-12-20 10:30:00'));
        $this->at('11:00:00');
        $third = $this->submitted([[$this->rice, '14']]);
        $this->counts()->post($third, $this->owner);
        // The next count puts the books right
        $this->assertSame([$this->rice->id => '-4.000000'], $this->adjusted($third));
        $this->assertSame('14.000000', $this->held($this->rice)[0]);

        // The write-off and its void net out in the period they belong to, which now shows the 4 kg as unexplained
        // and says a row came late; the period after it holds neither
        $period = $this->variance($second, $this->rice);
        $this->assertSame(['20.000000', '0.000000', '16.000000', '4.000000', '4.000000', 1], [
            $period['opening'], $period['waste'], $period['closing'], $period['actual_usage'], $period['variance'], $period['late_postings'],
        ]);
        $next = $this->variance($third, $this->rice);
        $this->assertSame(['16.000000', '2.000000', '0.000000', '14.000000', '0.000000', 0, '-4.000000'], [
            $next['opening'], $next['theoretical'], $next['waste'], $next['closing'], $next['variance'], $next['late_postings'], $next['difference'],
        ]);
        $this->assertReplays();
    }

    public function test_s2_the_average_and_the_movements_list_follow_the_posting_order_not_the_event_time(): void
    {
        // 10 kg at 18 000, then 10 kg at 20 000 (average 19 000); the first receipt is voided an hour later
        $first = $this->receipt($this->rice, '10', '180000');
        $this->at('09:00:00');
        $this->receipt($this->rice, '10', '200000');
        $this->assertSame(['20.000000', '19000.0000'], $this->held($this->rice));
        $this->at('10:00:00');
        app(StockReceipts::class)->void($first, 'xato', $this->owner);
        $this->assertSame(['10.000000', '20000.0000'], $this->held($this->rice));
        $this->assertReplays();

        // Newest posting first: the reversal on top, with the time of the receipt it takes back and its own posting time
        $rows = app(StockView::class)->movements($this->store->id, $this->branch->id, true, 'Asia/Tashkent', ['ingredient_id' => $this->rice->id])['movements'];
        $this->assertSame(['-10.000000', '10.000000', '10.000000'], array_column($rows, 'quantity'));
        $this->assertSame([Carbon::parse('2026-12-20 08:00:00')->toJSON(), Carbon::parse('2026-12-20 10:00:00')->toJSON()], [
            Carbon::parse($rows[0]['occurred_at'])->toJSON(), Carbon::parse($rows[0]['posted_at'])->toJSON(),
        ]);
        $this->assertSame('10.000000', $rows[0]['quantity_after']);
        // The list is by the day a row was POSTED: a void typed the day after is on that day's page
        $this->at('09:00:00', '2026-12-21');
        $this->writeoffs()->void($this->travelBackAndWriteOff(), 'xato', $this->owner);
        $today = app(StockView::class)->movements($this->store->id, $this->branch->id, false, 'Asia/Tashkent', ['from' => '2026-12-21', 'to' => '2026-12-21'])['movements'];
        $this->assertSame(['1.000000'], array_column($today, 'quantity'));
        $this->assertReplays();
    }

    private function travelBackAndWriteOff(): StockWriteoff
    {
        $now = now();
        $this->at('12:00:00');
        $writeoff = $this->writeOff($this->rice, '1');
        $this->travelTo($now);

        return $writeoff;
    }

    public function test_s2_a_voided_write_off_leaves_the_waste_report_of_its_own_day_empty(): void
    {
        $this->receipt($this->rice, '10', '180000');
        $writeoff = $this->writeOff($this->rice, '4');
        $this->at('09:00:00', '2026-12-22');
        $this->writeoffs()->void($writeoff, 'xato', $this->owner);

        $report = fn (string $day) => app(WasteReport::class)->report($this->store->id, $this->branch->id, $day, $day, 'Asia/Tashkent', true);
        $this->assertSame([[], '0.00'], [$report('2026-12-20')['ingredients'], $report('2026-12-20')['ingredients_amount']]);
        $this->assertSame([], $report('2026-12-22')['ingredients']);
    }

    public function test_nit1_days_left_counts_use_by_when_it_happened_and_takes_returns_off(): void
    {
        $this->at('12:00:00', '2026-12-01');
        $this->stockIn($this->meat, '100', '9000000');
        $this->stockIn($this->rice, '100', '1800000');

        $this->at('12:00:00', '2026-12-18');
        // Sold nine days ago, posted today (an offline till that came back): not this week's use
        $this->sell($this->meat, '50', Carbon::parse('2026-12-09 12:00:00'));
        // This week: 14 kg sold, 7 kg of it voided before it was cooked and given back
        $sale = $this->sell($this->meat, '7', Carbon::parse('2026-12-17 12:00:00'));
        $this->sell($this->meat, '7', Carbon::parse('2026-12-16 12:00:00'));
        $this->ledgerPost([StockPosting::returned($sale)]);
        // Everything sold this week was given back: nothing was used
        $back = $this->sell($this->rice, '5');
        $this->ledgerPost([StockPosting::returned($back)]);

        $hint = $this->lowStock()->of($this->store->id, $this->branch->id);
        // Meat: 43 kg held, 7 kg used in the week (1 kg a day): 43 days
        $this->assertSame(['43.000000', '43.0'], [$hint[$this->meat->id]['quantity'], $hint[$this->meat->id]['days_left']]);
        $this->assertSame(['100.000000', null], [$hint[$this->rice->id]['quantity'], $hint[$this->rice->id]['days_left']]);
    }

    public function test_nit1_days_left_divides_by_the_days_the_branch_has_been_live_when_that_is_less_than_a_week(): void
    {
        // The branch's ledger went live two days ago
        $this->at('12:00:00', '2026-12-16');
        $this->stockIn($this->meat, '40', '3600000');
        $this->at('12:00:00', '2026-12-18');
        $this->sell($this->meat, '10', Carbon::parse('2026-12-17 12:00:00'));

        // 30 kg held, 10 kg used in two days (5 kg a day): 6 days, not 21
        $this->assertSame('6.0', $this->lowStock()->of($this->store->id, $this->branch->id)[$this->meat->id]['days_left']);

        // Live for an hour: never less than one day
        $this->at('12:00:00', '2026-12-18');
        $this->stockIn($this->rice, '40', null, $this->otherBranch);
        $this->at('13:00:00', '2026-12-18');
        $this->sell($this->rice, '10', null, $this->otherBranch);
        $this->assertSame('3.0', $this->lowStock()->of($this->store->id, $this->otherBranch->id)[$this->rice->id]['days_left']);

        // A week and more: the seven days
        $this->at('12:00:00', '2026-12-24');
        $this->sell($this->meat, '4', Carbon::parse('2026-12-23 12:00:00'));
        // 26 kg held, 4 kg in the last seven days (the 10 kg were sold a week ago to the second: out)
        $this->assertSame('45.5', $this->lowStock()->of($this->store->id, $this->branch->id)[$this->meat->id]['days_left']);

        $this->assertSame('3.2', LowStock::daysLeft('1', '2.15'));
        $this->assertSame('1.5', LowStock::daysLeft('3', '4', '2'));
        $this->assertNull(LowStock::daysLeft('5', '0', '2'));
    }

    public function test_nit3_a_waste_figure_that_lacks_unpriced_rows_says_it_is_partial(): void
    {
        $this->at('09:00:00');
        // Oil was never priced when the first write-off was typed; it has a price for the second
        $this->writeOff($this->oil, '1', 'l');
        $this->prices()->set($this->oil, '20000');
        $this->writeOff($this->oil, '2', 'l');
        // Meat: priced throughout. Rice of another reason: never priced
        $this->writeOff($this->meat, '1');
        $unpriced = $this->ingredient('Tuz', 'kg');
        $this->writeOff($unpriced, '3', 'kg', 'expired');

        $report = app(WasteReport::class)->report($this->store->id, $this->branch->id, '2026-12-20', '2026-12-20', 'Asia/Tashkent', true);
        $rows = collect($report['ingredients'])->keyBy('ingredient_id');
        // 3 l of oil left, 2 l of them worth 40 000: the figure is a part of the truth and says so
        $this->assertSame(['3.000000', '40000.00', true], [$rows[$this->oil->id]['quantity'], $rows[$this->oil->id]['amount'], $rows[$this->oil->id]['amount_partial']]);
        $this->assertSame(['90000.00', false], [$rows[$this->meat->id]['amount'], $rows[$this->meat->id]['amount_partial']]);
        // No price at all: no figure, nothing to call partial
        $this->assertSame([null, false], [$rows[$unpriced->id]['amount'], $rows[$unpriced->id]['amount_partial']]);
        // The total lacks the unpriced oil and the salt
        $this->assertSame(['130000.00', true], [$report['ingredients_amount'], $report['ingredients_amount_partial']]);

        // Everything priced: not partial
        $this->at('09:00:00', '2026-12-21');
        $this->writeOff($this->meat, '2');
        $whole = app(WasteReport::class)->report($this->store->id, $this->branch->id, '2026-12-21', '2026-12-21', 'Asia/Tashkent', true);
        $this->assertSame(['180000.00', false, false], [$whole['ingredients_amount'], $whole['ingredients_amount_partial'], $whole['ingredients'][0]['amount_partial']]);
        // An empty period
        $empty = app(WasteReport::class)->report($this->store->id, $this->branch->id, '2026-12-25', '2026-12-25', 'Asia/Tashkent', true);
        $this->assertSame(['0.00', false], [$empty['ingredients_amount'], $empty['ingredients_amount_partial']]);

        // Somebody who does not see money gets no so'm key, this one included
        $plain = app(WasteReport::class)->report($this->store->id, $this->branch->id, '2026-12-20', '2026-12-20', 'Asia/Tashkent', false);
        $this->assertSame(['ingredients', 'dishes'], array_keys($plain));
        foreach ($plain['ingredients'] as $row) {
            $this->assertSame(['reason', 'reason_label', 'ingredient_id', 'name', 'base_unit', 'quantity'], array_keys($row));
        }
    }
}
