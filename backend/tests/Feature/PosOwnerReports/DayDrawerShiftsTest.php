<?php

namespace Tests\Feature\PosOwnerReports;

use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Reports\DayReportText;
use App\Domain\Pos\Shifts\ShiftService;
use App\Models\Branch;
use App\Models\PosShift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\PosBilling\PosBillingFixtures;
use Tests\TestCase;

/**
 * Review LR (F1): shifts that follow each other on one till hand the same cash on. The night report and the panel name
 * the cash that is in the drawers, counted once, and it still adds up by hand.
 */
class DayDrawerShiftsTest extends TestCase
{
    use DrawerPencil;
    use PosBillingFixtures;
    use RefreshDatabase;

    /** @var array{device: \App\Models\Device, token: string} */
    private array $secondTill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-14 05:00:00', 'UTC')); // 10:00 in Tashkent
        $this->setUpPosBilling();
        $this->secondTill = $this->pairTerminal($this->owner, $this->branch);
    }

    private function cash(PosShift $shift, string $type, string $category, string $amount): void
    {
        app(ShiftService::class)->addMovement($this->manager, $shift, \App\Domain\Pos\Shifts\CashMovementType::from($type), $category, \App\Support\Money::of($amount), null, null, null, null);
    }

    /** @param  array<string, int>  $counted  banknote => count */
    private function close(PosShift $shift, array $counted, ?string $forced = null): PosShift
    {
        return app(ShiftService::class)->close($this->manager, $shift, $counted, $forced !== null, $forced, null, null);
    }

    /**
     * @param  list<Branch>|null  $branches
     * @return array{drawer: array<string, string>, tills: int, text: string}
     */
    private function day(string $date = '2026-11-14', ?array $branches = null): array
    {
        $report = app(DayReport::class)->build($this->store->refresh(), $branches ?? [$this->branch->refresh()], $date, true);
        $text = app(DayReportText::class)->render($report);
        $this->assertSame([$report['cash']['drawer']['expected'], $report['cash']['drawer']['expected']], $this->pencil($text, "Kassada bo'lishi kerak"), $text);

        return ['drawer' => $report['cash']['drawer'], 'tills' => $report['cash']['tills'], 'text' => $text];
    }

    /** @param  array<string, string>  $figures */
    private function assertDrawer(array $figures, array $day): void
    {
        $between = ['count_over' => '0.00', 'between_in' => '0.00', 'count_short' => '0.00', 'between_out' => '0.00'];
        $figures += $between;
        $this->assertEquals($figures, array_intersect_key($day['drawer'], $figures), $day['text']);
    }

    public function test_cash_handed_on_from_shift_to_shift_is_counted_once(): void
    {
        $first = $this->openShift('100000');
        $this->cash($first, 'cash_in', 'change_fund', '200000');
        $this->close($first, ['100000' => 3]);
        $this->travel(6)->hours();
        $second = $this->openShift('300000');
        $this->cash($second, 'cash_in', 'change_fund', '50000');

        // The second shift still open, and after it is closed (its own miscount is the Z's, not the day's)
        $this->assertDrawer(['opening' => '100000.00', 'cash_in' => '250000.00', 'expected' => '350000.00'], $day = $this->day());
        $this->assertSame(1, $day['tills']);
        $this->assertStringContainsString("Smena boshida (kunning birinchi smenasi): 100 000", $day['text']);
        $this->close($second, ['100000' => 3]);
        $this->assertDrawer(['opening' => '100000.00', 'cash_in' => '250000.00', 'expected' => '350000.00'], $this->day());
    }

    public function test_what_was_taken_or_put_in_between_two_shifts_and_a_miscount_have_their_own_lines(): void
    {
        $first = $this->openShift('300000');
        $this->close($first, ['100000' => 2, '50000' => 1, '20000' => 2, '5000' => 1]); // 295 000: 5 000 short
        $this->travel(1)->hours();
        $second = $this->openShift('45000'); // 250 000 went to the owner
        $this->close($second, ['50000' => 1]); // 5 000 more than there should be
        $this->travel(1)->hours();
        $third = $this->openShift('80000'); // 30 000 of change put in
        $this->cash($third, 'cash_out', 'supplies', '10000');

        $day = $this->day();
        $this->assertDrawer(['opening' => '300000.00', 'expenses' => '10000.00', 'count_short' => '5000.00', 'count_over' => '5000.00',
            'between_out' => '250000.00', 'between_in' => '30000.00', 'expected' => '70000.00'], $day);
        foreach (['Sanoqda ortiqcha chiqdi: 5 000', "Smenalar orasida qo'yildi: 30 000", 'Sanoqda kam chiqdi: 5 000', 'Smenalar orasida olindi: 250 000'] as $line) {
            $this->assertStringContainsString("\n{$line}\n", $day['text']);
        }
    }

    public function test_tills_open_at_once_are_added_up_over_every_branch(): void
    {
        $other = $this->makeBranch($this->store, 'Chilonzor');
        $theirs = $this->pairTerminal($this->owner, $other);
        $first = $this->openShift('100000');
        $this->openShift('50000', $this->secondTill['device'], $this->manager);
        $this->openShift('20000', $theirs['device'], $this->owner);
        $this->close($first, ['100000' => 1]);
        $this->openShift('100000');

        $day = $this->day(branches: [$this->branch->refresh(), $other]);
        $this->assertDrawer(['opening' => '170000.00', 'expected' => '170000.00'], $day);
        $this->assertSame(3, $day['tills']);
        $this->assertStringContainsString('Smena boshida (3 kassa, birinchi smenalari jami): 170 000', $day['text']);
        // Each branch by itself: its own drawers alone
        $this->assertDrawer(['opening' => '150000.00', 'expected' => '150000.00'], $this->day());
        $this->assertStringContainsString("Smena boshida: 20 000\n", $this->day(branches: [$other])['text']);
    }

    public function test_a_shift_over_midnight_belongs_to_the_day_it_was_opened_on(): void
    {
        $this->travelTo(Carbon::parse('2026-11-14 17:00:00', 'UTC')); // 22:00
        $evening = $this->openShift('100000');
        $this->cash($evening, 'cash_in', 'change_fund', '40000');
        $this->travelTo(Carbon::parse('2026-11-14 22:00:00', 'UTC')); // 03:00 of the 15th, the 14th's business day
        $this->close($evening, ['100000' => 1, '20000' => 2]);
        $night = $this->openShift('140000');
        $this->travelTo(Carbon::parse('2026-11-15 01:00:00', 'UTC')); // 06:00
        $this->cash($night, 'cash_in', 'change_fund', '10000');
        $this->close($night, ['50000' => 3]);
        $this->openShift('150000');

        $this->assertDrawer(['opening' => '100000.00', 'cash_in' => '50000.00', 'expected' => '150000.00'], $this->day());
        $this->assertDrawer(['opening' => '150000.00', 'cash_in' => '0.00', 'expected' => '150000.00'], $this->day('2026-11-15'));
    }

    /** A manager closes a till nobody counted: what the next one opens with stands against what should have been there */
    public function test_a_forced_close_without_a_count_is_no_shortage(): void
    {
        $this->close($this->openShift('300000'), [], 'Kassir ketib qolgan');
        $second = $this->openShift('300000');
        $this->assertDrawer(['opening' => '300000.00', 'expected' => '300000.00'], $this->day());

        // Counted all the same: a shortage like any other
        $this->close($second, ['100000' => 2], 'Kassir ketib qolgan');
        $this->openShift('200000');
        $this->assertDrawer(['opening' => '300000.00', 'count_short' => '100000.00', 'expected' => '200000.00'], $this->day());
    }
}
