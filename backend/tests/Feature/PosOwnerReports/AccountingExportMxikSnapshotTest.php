<?php

namespace Tests\Feature\PosOwnerReports;

use App\Domain\Pos\Reports\AccountingExport;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Wave T1: the accountant's workbook reads the MXIK, package code and VAT rate a line was sold under
 * (order_items snapshot), and the dish's current fields only for a line that has no snapshot.
 */
class AccountingExportMxikSnapshotTest extends TestCase
{
    use OwnerReportFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosBilling();
        $this->product->forceFill(['mxik_code' => '10202001001000000', 'package_code' => '1500123', 'vat_rate' => '12'])->save();
    }

    /** @return list<array<string, mixed>> the Cheeseburger rows of the "Sotuv" sheet */
    private function burgerRows(): array
    {
        $data = app(AccountingExport::class)->build($this->store, null, '2026-12-14', '2026-12-14');

        return array_values(array_filter($data['sales']['rows'], fn (array $row) => $row['product'] === 'Cheeseburger'));
    }

    /** Writes the snapshot of a fixture sale's line, as the line builders do when a line is created. */
    private function snapshot(\App\Models\OrderBill $bill, array $fields): void
    {
        OrderItem::query()->where('order_id', $bill->order_id)->where('product_name', 'Cheeseburger')->update($fields);
    }

    public function test_a_line_keeps_the_code_it_was_sold_under_after_the_dish_changes(): void
    {
        $shift = $this->shiftOn('2026-12-14', null, null, null, 7);
        $bill = $this->sale($shift, [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 08:10:00');
        $this->snapshot($bill, OrderItem::fiscalSnapshot($this->product->refresh()));

        // The owner changes the dish's code, package and rate after the sale
        $this->product->forceFill(['mxik_code' => '10202001009000000', 'package_code' => null, 'vat_rate' => '0'])->save();

        $rows = $this->burgerRows();
        $this->assertCount(1, $rows);
        $this->assertSame('10202001001000000', $rows[0]['mxik_code']);
        $this->assertSame('1500123', $rows[0]['package_code']);
        $this->assertSame('12.00', $rows[0]['vat_rate']);
        $this->assertSame('100000.00', $rows[0]['amount']);
    }

    public function test_a_line_without_a_snapshot_falls_back_to_the_dishs_current_code(): void
    {
        $shift = $this->shiftOn('2026-12-14', null, null, null, 7);
        $this->sale($shift, [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 08:10:00');

        $rows = $this->burgerRows();
        $this->assertCount(1, $rows);
        $this->assertSame(['10202001001000000', '1500123', '12.00'], [$rows[0]['mxik_code'], $rows[0]['package_code'], $rows[0]['vat_rate']]);
    }

    public function test_the_snapshot_is_one_set_and_a_code_changed_within_the_period_gives_two_rows(): void
    {
        $shift = $this->shiftOn('2026-12-14', null, null, null, 7);
        // Sold under the old code, with no package code and no own VAT rate at the time
        $old = $this->sale($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 08:10:00');
        $this->snapshot($old, ['mxik_code' => '10202001001000000', 'package_code' => null, 'vat_rate' => null]);
        // Then under the new one
        $new = $this->sale($shift, [['Cheeseburger', '3', '150000', $this->variant->id]], '2026-12-14 09:10:00');
        $this->snapshot($new, ['mxik_code' => '10202001009000000', 'package_code' => '777', 'vat_rate' => '12']);
        // And a line from before the snapshot existed: today's fields
        $this->sale($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 10:10:00');
        $this->product->forceFill(['mxik_code' => '10202001009000000', 'package_code' => '777', 'vat_rate' => '12'])->save();

        $rows = $this->burgerRows();
        $this->assertCount(2, $rows);
        // The old line never borrows the dish's current package code or rate
        $this->assertSame(['10202001001000000', '', '', '1', '50000.00'], [$rows[0]['mxik_code'], $rows[0]['package_code'], $rows[0]['vat_rate'], $rows[0]['quantity'], $rows[0]['amount']]);
        // The new line and the line without a snapshot are the same code: one row
        $this->assertSame(['10202001009000000', '777', '12.00', '4', '200000.00'], [$rows[1]['mxik_code'], $rows[1]['package_code'], $rows[1]['vat_rate'], $rows[1]['quantity'], $rows[1]['amount']]);
    }

    public function test_the_note_sheet_says_the_code_is_the_one_at_the_sale(): void
    {
        $note = implode(' ', AccountingExport::LIMITS);
        $this->assertStringContainsString('buyurtma vaqtidagi', $note);
        $this->assertStringContainsString("chekdagi kod to'lov paytida olinadi", $note);
        $this->assertStringNotContainsString('nusxalanmagan', $note);
    }

    public function test_a_line_sold_without_a_code_stays_without_one_while_a_legacy_null_line_uses_the_dishs_code(): void
    {
        $shift = $this->shiftOn('2026-12-14', null, null, null, 7);
        // Sold when the dish had no code: '' in the snapshot (the dish got its code later: the line must not borrow it)
        $uncoded = $this->sale($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 08:10:00');
        $this->snapshot($uncoded, ['mxik_code' => '', 'package_code' => null, 'vat_rate' => null]);
        // Sold before the snapshot existed: NULL, today's code
        $this->sale($shift, [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 09:10:00');

        $rows = $this->burgerRows();
        $this->assertCount(2, $rows);
        $byMxik = array_column($rows, null, 'mxik_code');
        $this->assertSame(['', '', '', '50000.00'], [$byMxik['']['mxik_code'], $byMxik['']['package_code'], $byMxik['']['vat_rate'], $byMxik['']['amount']]);
        $this->assertSame(['1500123', '12.00', '100000.00'], [$byMxik['10202001001000000']['package_code'], $byMxik['10202001001000000']['vat_rate'], $byMxik['10202001001000000']['amount']]);
    }

    public function test_the_rows_of_one_code_are_in_a_stable_order_by_package_and_vat(): void
    {
        $shift = $this->shiftOn('2026-12-14', null, null, null, 7);
        foreach ([['900', '12'], ['100', '0'], ['100', '12'], [null, null]] as $i => [$package, $vat]) {
            $bill = $this->sale($shift, [['Cheeseburger', '1', '10000', $this->variant->id]], sprintf('2026-12-14 %02d:10:00', 8 + $i));
            $this->snapshot($bill, ['mxik_code' => '10202001001000000', 'package_code' => $package, 'vat_rate' => $vat]);
        }

        $rows = $this->burgerRows();

        $this->assertSame([['100', '0.00'], ['100', '12.00'], ['900', '12.00'], ['', '']], array_map(fn (array $row) => [$row['package_code'], $row['vat_rate']], $rows));
    }
}
