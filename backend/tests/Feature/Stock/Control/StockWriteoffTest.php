<?php

namespace Tests\Feature\Stock\Control;

use App\Domain\Pos\Stock\Control\StockWriteoffs;
use App\Enums\StockMovementKind;
use App\Enums\StockWasteReason;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\StockMovement;
use App\Models\StockWriteoff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A3 (design 3.3, owner decision 3): a manual write-off of raw ingredients. A reason is always required; it takes
 * effect at once as `waste` rows at the branch's average, which does not change; a wrong one is voided by its exact
 * negation. The person types quantities only, never a sum.
 */
class StockWriteoffTest extends TestCase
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
     * @param  list<array{0: Ingredient, 1: string|int, 2?: string}>  $lines
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function body(array $lines, string $reason = 'spoiled', array $more = []): array
    {
        return $more + ['reason' => $reason, 'lines' => array_map(fn (array $line) => ['ingredient_id' => $line[0]->id, 'quantity' => $line[1], 'unit' => $line[2] ?? 'kg'], $lines)];
    }

    /**
     * @param  list<array{0: Ingredient, 1: string|int, 2?: string}>  $lines
     * @param  array<string, mixed>  $more
     */
    private function writeOff(array $lines, string $reason = 'spoiled', array $more = [], ?string $key = null): StockWriteoff
    {
        return $this->writeoffs()->create($this->branch, $this->body($lines, $reason, $more), $key ?? (string) Str::uuid(), $this->manager)['writeoff'];
    }

    public function test_a_write_off_takes_the_quantity_at_once_at_the_average_which_does_not_move(): void
    {
        $this->stockIn($this->meat, '10', '900000');
        $this->travelTo(Carbon::parse('2026-12-20 15:30:00'));

        $created = $this->writeoffs()->create($this->branch, $this->body(
            [[$this->meat, '1250', 'g'], [$this->rice, '2'], [$this->oil, '0.5', 'l'], [$this->meat, '0.25']],
            'spoiled', ['note' => '  Muzlatgich buzildi  '],
        ), $key = (string) Str::uuid(), $this->manager);
        $writeoff = $created['writeoff'];
        $this->assertFalse($created['replayed']);
        $this->assertSame(
            [$this->store->id, $this->branch->id, StockWasteReason::SPOILED, 'Muzlatgich buzildi', '2026-12-20 15:30:00', $this->manager->id, null, false],
            [$writeoff->store_id, $writeoff->branch_id, $writeoff->reason, $writeoff->note, $writeoff->written_at->toDateTimeString(), $writeoff->created_by, $writeoff->voided_at, $writeoff->isVoided()],
        );

        // Its lines are its waste rows: negative, numbered by line, valued at the average, else the journal, else nothing
        $rows = $writeoff->movements()->get();
        $this->assertSame([
            [$this->meat->id, '-1.250000', '90000.0000', 0, '8.750000'],
            [$this->rice->id, '-2.000000', '18000.0000', 1, '-2.000000'],
            [$this->oil->id, '-0.500000', null, 2, '-0.500000'],
            [$this->meat->id, '-0.250000', '90000.0000', 3, '8.500000'],
        ], $rows->map(fn (StockMovement $row) => [$row->ingredient_id, $row->quantity, $row->unit_cost, $row->seq, $row->quantity_after])->all());
        foreach ($rows as $row) {
            $this->assertSame(
                [StockMovementKind::WASTE, 'writeoff', $writeoff->id, null, null, '2026-12-20 15:30:00', '2026-12-20 15:30:00', $this->manager->id],
                [$row->kind, $row->source_type, $row->source_id, $row->amount, $row->avg_cost_after, $row->occurred_at->toDateTimeString(), $row->posted_at->toDateTimeString(), $row->created_by],
            );
        }

        // The average is where it was; an ingredient never stocked goes below zero and adopts no price
        $this->assertSame(['8.500000', '90000.0000'], $this->held($this->meat));
        $this->assertSame(['-2.000000', null], $this->held($this->rice));
        $this->assertSame(['-0.500000', null], $this->held($this->oil));
        $this->assertReplays();

        // The same key answers the first write-off and writes nothing
        $this->travelTo(Carbon::parse('2026-12-20 15:31:00'));
        $again = $this->writeoffs()->create($this->branch, $this->body([[$this->meat, '5']], 'expired'), $key, $this->owner);
        $this->assertSame([$writeoff->id, true, 4], [$again['writeoff']->id, $again['replayed'], StockMovement::count() - 1]);
        // For another branch the key is a client bug
        $this->assertRefusal('idempotency_key_reused', 409, fn () => $this->writeoffs()->create($this->otherBranch, $this->body([[$this->meat, '1']]), $key, $this->owner));

        $audit = AuditLog::where('action', 'stock.written_off')->sole();
        $this->assertSame([$this->manager->id, $this->branch->id, $writeoff->id, 'spoiled', 4], [$audit->user_id, $audit->branch_id, $audit->model_id, $audit->payload_json['reason'], count($audit->payload_json['lines'])]);
        $this->assertSame(['ingredient' => "Go'sht", 'quantity' => '1.250000', 'unit' => 'kg'], $audit->payload_json['lines'][0]);
        // Quantities only: nobody typed a sum and none is written down
        $this->assertStringNotContainsString('90000', (string) json_encode($audit->payload_json));
    }

    public function test_a_reason_is_always_required_and_the_sweeps_reason_is_not_a_persons_to_choose(): void
    {
        $create = fn (array $data) => fn () => $this->writeoffs()->create($this->branch, $data, (string) Str::uuid(), $this->manager);
        $lines = $this->body([[$this->meat, '1']])['lines'];

        $this->assertInvalid('reason', $create(['lines' => $lines]));
        $this->assertInvalid('reason', $create(['reason' => '', 'lines' => $lines]));
        $this->assertInvalid('reason', $create(['reason' => 'lost', 'lines' => $lines]));
        $this->assertInvalid('reason', $create(['reason' => 'voided_cooked', 'lines' => $lines]));
        // "Boshqa sabab" says nothing by itself
        $this->assertInvalid('note', $create(['reason' => 'other', 'lines' => $lines]));
        $this->assertInvalid('note', $create(['reason' => 'other', 'note' => '   ', 'lines' => $lines]));

        // The lines are checked as a stock-in's are
        $prepared = $this->ingredient('Zirvak', 'kg', null, 'prepared');
        $this->assertInvalid('lines', $create(['reason' => 'spoiled', 'lines' => []]));
        $this->assertInvalid('lines', $create(['reason' => 'spoiled', 'lines' => array_fill(0, StockWriteoffs::MAX_LINES + 1, $lines[0])]));
        $this->assertInvalid('lines.0.ingredient_id', $create($this->body([[$prepared, '1']])), 'hisobdan chiqarilmaydi');
        $this->assertInvalid('lines.0.quantity', $create($this->body([[$this->meat, '0']])));
        $this->assertInvalid('lines.0.quantity', $create($this->body([[$this->meat, '-1']])));
        $this->assertInvalid('lines.0.quantity', $create($this->body([[$this->meat, '100000.5']])), 'juda katta');
        $this->assertInvalid('lines.0.unit', $create($this->body([[$this->meat, '1', 'l']])));
        $this->assertSame([0, 0], [StockWriteoff::count(), StockMovement::count()]);

        foreach (['spoiled', 'expired', 'dropped', 'staff_meal'] as $reason) {
            $this->assertSame($reason, $this->writeOff([[$this->meat, '0.1']], $reason)->reason->value);
        }
        $this->assertSame(['other', 'Mushuk yedi'], [($other = $this->writeOff([[$this->meat, '0.1']], 'other', ['note' => 'Mushuk yedi']))->reason->value, $other->note]);
        $this->assertSame(['spoiled', 'expired', 'dropped', 'staff_meal', 'other'], StockWasteReason::manualValues());
    }

    public function test_a_line_above_what_the_branch_holds_must_be_confirmed_and_is_never_refused_for_good(): void
    {
        $this->stockIn($this->meat, '10', '900000');
        $this->stockIn($this->rice, '5', '90000');

        // 12 kg of 10: probably a slip of the unit
        $refused = $this->assertRefusal('large_writeoff', 422, fn () => $this->writeOff([[$this->rice, '1'], [$this->meat, '12']]));
        $this->assertSame([1], $refused->context['lines']);
        // Two lines of one ingredient count together
        $refused = $this->assertRefusal('large_writeoff', 422, fn () => $this->writeOff([[$this->meat, '6'], [$this->rice, '1'], [$this->meat, '4.5']]));
        $this->assertSame([0, 2], $refused->context['lines']);
        $this->assertSame([0, '10.000000'], [StockWriteoff::count(), $this->held($this->meat)[0]]);

        // Exactly what is held needs no confirmation
        $this->writeOff([[$this->rice, '5']]);
        $this->assertSame('0.000000', $this->held($this->rice)[0]);
        // Confirmed: written, and the balance goes below zero
        $this->writeOff([[$this->meat, '12']], 'expired', ['confirm' => true]);
        $this->assertSame(['-2.000000', '90000.0000'], $this->held($this->meat));
        // A branch that holds nothing (it never enters its purchases) is not asked every time
        $this->writeOff([[$this->meat, '1'], [$this->rice, '1'], [$this->oil, '1', 'l']]);
        $this->assertSame(['-3.000000', '-1.000000', '-1.000000'], [$this->held($this->meat)[0], $this->held($this->rice)[0], $this->held($this->oil)[0]]);
        $this->assertReplays();
    }

    public function test_voiding_a_write_off_negates_it_exactly_once(): void
    {
        $this->stockIn($this->meat, '10', '900000');
        $writeoff = $this->writeOff([[$this->meat, '1.25'], [$this->oil, '2', 'l'], [$this->meat, '0.75']], 'dropped');
        // The average moves meanwhile: the void still gives back at the cost the rows were written with
        $this->travelTo(Carbon::parse('2026-12-21 09:00:00'));
        $this->stockIn($this->meat, '8', '800000');
        $this->assertSame(['16.000000', '95000.0000'], $this->held($this->meat));

        $this->assertInvalid('reason', fn () => $this->writeoffs()->void($writeoff, '  ', $this->owner));
        $voided = $this->writeoffs()->void($writeoff, '  Xato kiritilgan  ', $this->owner);
        $this->assertFalse($voided['already']);
        $this->assertSame(['2026-12-21 09:00:00', $this->owner->id, 'Xato kiritilgan', true], [
            $voided['writeoff']->voided_at->toDateTimeString(), $voided['writeoff']->voided_by, $voided['writeoff']->void_reason, $voided['writeoff']->isVoided(),
        ]);

        $rows = $writeoff->movements()->get();
        $this->assertSame([
            [$this->meat->id, '-1.250000', '90000.0000', 0], [$this->oil->id, '-2.000000', null, 1], [$this->meat->id, '-0.750000', '90000.0000', 2],
            [$this->meat->id, '1.250000', '90000.0000', StockWriteoffs::VOID_SEQ], [$this->oil->id, '2.000000', null, StockWriteoffs::VOID_SEQ + 1], [$this->meat->id, '0.750000', '90000.0000', StockWriteoffs::VOID_SEQ + 2],
        ], $rows->map(fn (StockMovement $row) => [$row->ingredient_id, $row->quantity, $row->unit_cost, $row->seq])->all());
        $reversal = $rows->last();
        // Money review S2: the reversal happened when the row it takes back did; it was posted when it was voided
        $this->assertSame([StockMovementKind::WASTE, 'writeoff', '2026-12-20 08:00:00', '2026-12-21 09:00:00', $this->owner->id, 'Xato kiritilgan', null], [
            $reversal->kind, $reversal->source_type, $reversal->occurred_at->toDateTimeString(), $reversal->posted_at->toDateTimeString(), $reversal->created_by, $reversal->note, $reversal->avg_cost_after,
        ]);
        // Everything is back, the average untouched, and the rows of the write-off add up to nothing
        $this->assertSame(['18.000000', '95000.0000'], $this->held($this->meat));
        $this->assertSame(['0.000000', null], $this->held($this->oil));
        $this->assertSame('0.000000', (string) StockMovement::where('source_type', 'writeoff')->where('source_id', $writeoff->id)->sum('quantity'));

        // The day's number of write-offs (the nightly message): the voided one is not counted, nor another branch's or day's
        $this->writeOff([[$this->meat, '0.1']]);
        $day = fn (string $date) => [Carbon::parse("{$date} 00:00:00"), Carbon::parse("{$date} 00:00:00")->addDay()];
        $this->assertSame([1, 0, 0], [
            $this->writeoffs()->written($this->store->id, $this->branch->id, ...$day('2026-12-21')),
            $this->writeoffs()->written($this->store->id, $this->branch->id, ...$day('2026-12-20')),
            $this->writeoffs()->written($this->store->id, $this->otherBranch->id, ...$day('2026-12-21')),
        ]);

        // A repeat answers the voided write-off and writes nothing
        $again = $this->writeoffs()->void($writeoff, 'Yana', $this->manager);
        $this->assertSame([true, $this->owner->id, 'Xato kiritilgan', 6], [$again['already'], $again['writeoff']->voided_by, $again['writeoff']->void_reason, $writeoff->movements()->count()]);
        $this->assertSame(['stock.written_off', 'stock.writeoff_voided', 'stock.written_off'], $this->auditActions('stock.wr'));
        $this->assertReplays();
    }

    public function test_counts_write_offs_receipts_and_sales_replay_to_the_stored_balances_in_every_order(): void
    {
        $events = [
            'in' => fn (Ingredient $ingredient) => $this->stockIn($ingredient, '10', '250000'),
            'sale' => fn (Ingredient $ingredient) => $this->sell($ingredient, '1.5'),
            'count' => fn (Ingredient $ingredient) => $this->counts()->post($this->submitted([[$ingredient, '7']]), $this->owner),
            'waste' => fn (Ingredient $ingredient) => $this->writeoffs()->void($this->writeOff([[$ingredient, '0.4']], 'spoiled', ['confirm' => true]), 'Xato', $this->owner),
            'lost' => fn (Ingredient $ingredient) => $this->writeOff([[$ingredient, '2']], 'expired', ['confirm' => true]),
        ];
        $orders = [];
        $permute = function (array $left, array $done) use (&$permute, &$orders): void {
            if ($left === []) {
                $orders[] = $done;
            }
            foreach ($left as $i => $name) {
                $rest = $left;
                unset($rest[$i]);
                $permute($rest, [...$done, $name]);
            }
        };
        $permute(array_keys($events), []);
        $this->assertCount(120, $orders);

        $minute = 0;
        foreach ($orders as $n => $order) {
            // Half of the ingredients have a journal price for a first count to adopt, half have none
            $ingredient = $this->ingredient("Masalliq {$n}", 'kg', $n % 2 === 0 ? '20000' : null);
            foreach ($order as $name) {
                $this->travelTo(Carbon::parse('2026-12-21 00:00:00')->addMinutes(++$minute));
                $events[$name]($ingredient);
            }

            // Row by row the ledger's own running balance holds
            $balance = '0';
            foreach (StockMovement::where('ingredient_id', $ingredient->id)->orderBy('id')->get() as $row) {
                $balance = bcadd($balance, (string) $row->quantity, 6);
                $this->assertSame($balance, (string) $row->quantity_after, implode(' → ', $order));
            }
            $this->assertSame($balance, $this->held($ingredient)[0], implode(' → ', $order));
            // After the count the branch holds what was counted, moved by what came after it
            $after = array_slice($order, array_search('count', $order, true) + 1);
            $expected = '7.000000';
            foreach ($after as $name) {
                $expected = bcadd($expected, ['in' => '10', 'sale' => '-1.5', 'waste' => '0', 'lost' => '-2'][$name], 6);
            }
            $this->assertSame($expected, $this->held($ingredient)[0], implode(' → ', $order));
        }

        $this->assertSame(['rows' => 120, 'changed' => 0], app(\App\Domain\Pos\Stock\StockBalances::class)->rebuild($this->store->id, false));
        $this->assertReplays();
    }
}
