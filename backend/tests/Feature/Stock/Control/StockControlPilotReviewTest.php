<?php

namespace Tests\Feature\Stock\Control;

use App\Domain\Pos\Stock\Control\CountVariance;
use App\Domain\Pos\Stock\Control\StockCounts;
use App\Domain\Pos\Stock\Control\WasteReport;
use App\Enums\StockCountStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\StockCount;
use App\Models\StockWriteoff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Wave R (pilot readiness), what two reviews of A3 left:
 *
 * 1. A so'm figure that adds up priced and unpriced rows says so, everywhere: a write-off's `total_amount`
 *    (`total_amount_partial`), and the two totals of the variance report (`shortage_amount_partial`,
 *    `surplus_amount_partial`), the audit line of an approval included. The qozon section of the waste report is in
 *    Api/StockControlPilotReviewApiTest.
 * 2. Only whoever opened a draft, or the owner, sends it in: an approver who did not open it gets 403
 *    `not_own_draft` (they could not approve it anyway, and it would freeze the counter's work).
 * 3. The audit row of a line change holds at most 200 entries: a larger change is written as several rows, nothing
 *    is dropped.
 */
class StockControlPilotReviewTest extends TestCase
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
        // Never priced
        $this->oil = $this->ingredient("Paxta yog'i", 'l');
        $this->travelTo(Carbon::parse('2026-12-20 08:00:00'));
    }

    /**
     * @param  list<array{0: Ingredient, 1: string, 2?: string}>  $lines
     */
    private function writeOff(array $lines): StockWriteoff
    {
        return $this->writeoffs()->create($this->branch, [
            'reason' => 'spoiled', 'confirm' => true,
            'lines' => array_map(fn (array $line) => ['ingredient_id' => $line[0]->id, 'quantity' => $line[1], 'unit' => $line[2] ?? 'kg'], $lines),
        ], (string) Str::uuid(), $this->manager)['writeoff'];
    }

    public function test_a_write_offs_total_that_lacks_an_unpriced_line_says_it_is_partial(): void
    {
        $report = app(WasteReport::class);

        // A kilo of meat (90 000) and a litre of oil that has no price: the total is the meat alone and says so
        $mixed = $report->writeoff($this->writeOff([[$this->meat, '1'], [$this->oil, '1', 'l']]), true);
        $this->assertSame(['90000.00', true], [$mixed['total_amount'], $mixed['total_amount_partial']]);
        $this->assertSame(['90000.00', null], array_column($mixed['lines'], 'amount'));

        // Everything priced: whole
        $whole = $report->writeoff($this->writeOff([[$this->meat, '1'], [$this->rice, '2']]), true);
        $this->assertSame(['126000.00', false], [$whole['total_amount'], $whole['total_amount_partial']]);

        // No price at all: no figure, nothing to call partial
        $none = $report->writeoff($this->writeOff([[$this->oil, '2', 'l']]), true);
        $this->assertSame([null, false], [$none['total_amount'], $none['total_amount_partial']]);

        // The list carries the same mark, newest first
        $list = $report->writeoffs($this->store->id, $this->branch->id, true, 'Asia/Tashkent')['writeoffs'];
        $this->assertSame([false, false, true], array_column($list, 'total_amount_partial'));

        // Somebody who does not see money gets neither the figure nor its mark
        $plain = $report->writeoff(StockWriteoff::orderBy('id')->firstOrFail(), false);
        $this->assertArrayNotHasKey('total_amount', $plain);
        $this->assertArrayNotHasKey('total_amount_partial', $plain);
        foreach ($report->writeoffs($this->store->id, $this->branch->id, false, 'Asia/Tashkent')['writeoffs'] as $row) {
            $this->assertArrayNotHasKey('total_amount_partial', $row);
        }
    }

    public function test_a_variance_total_that_lacks_an_unpriced_line_says_it_is_partial(): void
    {
        $this->stockIn($this->meat, '10', '900000');
        $post = function (array $lines): StockCount {
            $count = $this->submitted($lines, $this->manager);
            $this->counts()->post($count, $this->owner);

            return $count->fresh();
        };
        $post([[$this->meat, '10'], [$this->oil, '5', 'l']]);

        // A kilo of meat and two litres of oil are missing; the oil has no price, so the shortage is the meat alone
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));
        $second = $post([[$this->meat, '9'], [$this->oil, '3', 'l']]);
        $report = app(CountVariance::class)->of($second, true);
        $rows = collect($report['rows'])->keyBy('ingredient_id');
        $this->assertSame(['2.000000', null], [$rows[$this->oil->id]['variance'], $rows[$this->oil->id]['variance_amount']]);
        $this->assertSame('90000.00', $rows[$this->meat->id]['variance_amount']);
        $this->assertSame(
            ['shortage_amount' => '90000.00', 'surplus_amount' => '0.00', 'shortage_amount_partial' => true, 'surplus_amount_partial' => false],
            $report['totals'],
        );
        // The audit line of the approval adds up the same way and says the same
        $audit = AuditLog::where('action', 'stock.count_posted')->orderByDesc('id')->firstOrFail();
        $this->assertSame(
            ['90000.00', true, '0.00', false],
            [$audit->payload_json['shortage_amount'], $audit->payload_json['shortage_amount_partial'], $audit->payload_json['surplus_amount'], $audit->payload_json['surplus_amount_partial']],
        );

        // A litre of oil too many: the surplus lacks it; the meat matched, so nothing is short and nothing is missing there
        $this->travelTo(Carbon::parse('2026-12-20 16:00:00'));
        $third = $post([[$this->meat, '9'], [$this->oil, '4', 'l']]);
        $this->assertSame(
            ['shortage_amount' => '0.00', 'surplus_amount' => '0.00', 'shortage_amount_partial' => false, 'surplus_amount_partial' => true],
            app(CountVariance::class)->of($third, true)['totals'],
        );

        // Everything priced: whole. An unpriced line that matched is not missing from anything
        $this->travelTo(Carbon::parse('2026-12-20 20:00:00'));
        $fourth = $post([[$this->meat, '8.5'], [$this->oil, '4', 'l']]);
        $this->assertSame(
            ['shortage_amount' => '45000.00', 'surplus_amount' => '0.00', 'shortage_amount_partial' => false, 'surplus_amount_partial' => false],
            app(CountVariance::class)->of($fourth, true)['totals'],
        );
        $audit = AuditLog::where('action', 'stock.count_posted')->orderByDesc('id')->firstOrFail();
        $this->assertSame([false, false], [$audit->payload_json['shortage_amount_partial'], $audit->payload_json['surplus_amount_partial']]);

        // Without money: no totals, so no mark
        $this->assertSame(['rows'], array_keys(app(CountVariance::class)->of($second, false)));
    }

    public function test_only_the_opener_and_the_owner_send_a_draft_in(): void
    {
        $other = $this->makeStaff(UserRole::MANAGER, $this->branch);

        // The manager's draft: another approver does not freeze it
        $count = $this->draft([[$this->meat, '9']], $this->manager);
        $refused = $this->assertRefusal('not_own_draft', 403, fn () => $this->counts()->submit($count, $other));
        $this->assertStringContainsString('ochgan', $refused->getMessage());
        $count->refresh();
        $this->assertSame([StockCountStatus::DRAFT, null, null, null], [$count->status, $count->submitted_at, $count->submitted_by, $count->counted_at]);
        $this->assertSame([], array_values(array_intersect($this->auditActions('stock.count'), ['stock.count_submitted'])));
        // The draft is still the opener's to type and to send
        $this->counts()->setLines($count, $this->countLines([[$this->meat, '8.5']]), $this->manager);
        $sent = $this->counts()->submit($count, $this->manager);
        $this->assertSame([StockCountStatus::SUBMITTED, $this->manager->id], [$sent->status, $sent->submitted_by]);
        // Already sent in: answered as it is, to anybody who reaches it (nothing is written, the instant stays)
        $again = $this->counts()->submit($sent, $other);
        $this->assertSame([StockCountStatus::SUBMITTED, $this->manager->id, (string) $sent->counted_at], [$again->status, $again->submitted_by, (string) $again->counted_at]);
        $this->counts()->post($sent, $other);

        // The owner sends in anybody's draft
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));
        $count = $this->draft([[$this->meat, '8']], $other);
        $sent = $this->counts()->submit($count, $this->owner);
        $this->assertSame([StockCountStatus::SUBMITTED, $this->owner->id], [$sent->status, $sent->submitted_by]);
        $this->counts()->cancel($sent, 'Sinov', $this->owner);

        // A closed count tells its state to whoever reaches it, the opener or not (wave S: the state before the person)
        $this->assertRefusal('count_changed', 409, fn () => $this->counts()->submit($sent->fresh(), $this->manager));
        $this->assertRefusal('count_changed', 409, fn () => $this->counts()->submit($sent->fresh(), $other));
    }

    /**
     * Wave S (review nit): `submit` answered a non-opener 403 `not_own_draft` for a count that was posted or cancelled
     * already, where the contract says 409 `count_changed`. The state is checked first; the opener rule is a draft's.
     */
    public function test_sending_in_a_posted_or_cancelled_count_is_count_changed_for_a_non_opener_too(): void
    {
        $other = $this->makeStaff(UserRole::MANAGER, $this->branch);

        // Posted: opened and sent in by the manager, approved by the other one
        $posted = $this->submitted([[$this->meat, '9']], $this->manager);
        $this->counts()->post($posted, $other);
        $audited = count($this->auditActions('stock.count'));
        foreach ([$other, $this->manager, $this->owner] as $who) {
            $refused = $this->assertRefusal('count_changed', 409, fn () => $this->counts()->submit($posted->fresh(), $who));
            $this->assertSame(StockCountStatus::POSTED->value, $refused->context['status'] ?? null);
        }
        $this->assertCount($audited, $this->auditActions('stock.count'));

        // Cancelled as a draft the non-opener never touched
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));
        $cancelled = $this->counts()->cancel($this->draft([[$this->meat, '8']], $this->manager), 'Sinov', $this->owner);
        $audited = count($this->auditActions('stock.count'));
        foreach ([$other, $this->manager, $this->owner] as $who) {
            $refused = $this->assertRefusal('count_changed', 409, fn () => $this->counts()->submit($cancelled->fresh(), $who));
            $this->assertSame(StockCountStatus::CANCELLED->value, $refused->context['status'] ?? null);
        }
        // Nothing was written by any of the refusals
        $this->assertCount($audited, $this->auditActions('stock.count'));

        // A draft is still the opener's and the owner's alone, and a submitted count is still answered as it is
        $this->travelTo(Carbon::parse('2026-12-20 13:00:00'));
        $draft = $this->draft([[$this->meat, '7']], $this->manager);
        $this->assertRefusal('not_own_draft', 403, fn () => $this->counts()->submit($draft, $other));
        $sent = $this->counts()->submit($draft, $this->manager);
        $this->assertSame(StockCountStatus::SUBMITTED, $this->counts()->submit($sent, $other)->status);
    }

    public function test_a_large_change_of_lines_is_audited_in_rows_of_at_most_two_hundred_and_nothing_is_dropped(): void
    {
        $this->assertSame(200, StockCounts::AUDIT_LINES);
        $ingredients = [];
        for ($i = 1; $i <= 401; $i++) {
            $ingredients[] = $this->ingredient(sprintf('Masalliq %03d', $i), 'kg');
        }
        $lines = fn (string $quantity, int $from, int $to) => array_map(fn (Ingredient $ingredient) => [$ingredient, $quantity], array_slice($ingredients, $from, $to - $from));
        $logged = fn () => AuditLog::where('action', 'stock.count_lines_changed')->orderBy('id')->get();

        // 401 lines in one call: three rows, 200 + 200 + 1, each saying which part of how many it is
        $count = $this->draft($lines('1', 0, 401), $this->manager);
        $rows = $logged();
        $this->assertSame([[1, 3, 200, 401], [2, 3, 200, 401], [3, 3, 1, 401]], $rows->map(fn (AuditLog $row) => [
            $row->payload_json['part'], $row->payload_json['parts'], count($row->payload_json['lines']), $row->payload_json['changed'],
        ])->all());
        $this->assertSame([(string) $count->uuid], $rows->map(fn (AuditLog $row) => $row->payload_json['count'])->unique()->values()->all());
        $this->assertSame([$this->manager->id], $rows->pluck('user_id')->unique()->values()->all());
        // Every change is there once, in the order it was typed
        $entries = $rows->flatMap(fn (AuditLog $row) => $row->payload_json['lines'])->all();
        $this->assertSame(array_map(fn (Ingredient $ingredient) => $ingredient->id, $ingredients), array_column($entries, 'ingredient_id'));
        $this->assertSame(['1.000000'], array_values(array_unique(array_column($entries, 'new'))));

        // Exactly 200: one row, as a small change is written (no part)
        $this->counts()->setLines($count, $this->countLines($lines('2', 0, 200)), $this->manager);
        $rows = $logged();
        $this->assertCount(4, $rows);
        $this->assertSame([200, 200], [count($rows[3]->payload_json['lines']), $rows[3]->payload_json['changed']]);
        $this->assertArrayNotHasKey('part', $rows[3]->payload_json);
        $this->assertArrayNotHasKey('parts', $rows[3]->payload_json);

        // 201: two rows
        $this->counts()->setLines($count, $this->countLines($lines('3', 0, 201)), $this->manager);
        $this->assertSame([[1, 2, 200], [2, 2, 1]], $logged()->slice(4)->values()->map(fn (AuditLog $row) => [$row->payload_json['part'], $row->payload_json['parts'], count($row->payload_json['lines'])])->all());
    }
}
