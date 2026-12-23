<?php

namespace Tests\Feature\Stock\Control;

use App\Domain\Pos\Stock\Control\StockCounts;
use App\Enums\StockCountStatus;
use App\Enums\StockMovementKind;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A3 (design 3.1): a stock count from its draft to the ledger. A count is typed, submitted (the instant it refers to
 * is the server time of the submit) and posted by a second person; only posting moves stock, by counted minus what
 * the ledger held AT THAT INSTANT, so what was sold or received after the count stays applied.
 */
class StockCountTest extends TestCase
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
        $this->travelTo(Carbon::parse('2026-12-20 08:00:00'));
    }

    public function test_a_count_is_opened_typed_and_submitted_without_touching_the_ledger(): void
    {
        $key = (string) Str::uuid();
        $opened = $this->counts()->open($this->branch, '  Oy oxiri  ', $key, $this->manager);
        $count = $opened['count'];
        $this->assertFalse($opened['replayed']);
        $this->assertSame(
            [$this->store->id, $this->branch->id, StockCountStatus::DRAFT, 'Oy oxiri', $this->manager->id, 0, null, null],
            [$count->store_id, $count->branch_id, $count->status, $count->note, $count->created_by, $count->lines_count, $count->counted_at, $count->submitted_at],
        );
        $this->assertTrue(Str::isUuid($count->uuid));

        // The same key answers the same count and writes nothing
        $again = $this->counts()->open($this->branch, 'Boshqa', $key, $this->manager);
        $this->assertSame([$count->id, true], [$again['count']->id, $again['replayed']]);
        $this->assertSame(1, StockCount::count());

        // Lines: typed in any unit of the ingredient's family, stored in its base unit; 0 is a count
        $count = $this->counts()->setLines($count, [
            ['ingredient_id' => $this->meat->id, 'quantity' => '8500', 'unit' => 'g'],
            ['ingredient_id' => $this->rice->id, 'quantity' => '0', 'unit' => 'kg'],
            ['ingredient_id' => $this->oil->id, 'quantity' => '2.5', 'unit' => 'l'],
        ], $this->manager);
        $this->assertSame(3, $count->lines_count);
        $this->assertSame(['8.500000', '0.000000', '2.500000'], [
            $this->line($count, $this->meat)->counted_quantity, $this->line($count, $this->rice)->counted_quantity, $this->line($count, $this->oil)->counted_quantity,
        ]);

        // Typed again: the line is replaced; a null quantity takes the line out; the others stay. Only the opener
        // and the owner type (security review B1): anybody else is refused, an approver too
        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $again = [
            ['ingredient_id' => $this->meat->id, 'quantity' => '9', 'unit' => 'kg'],
            ['ingredient_id' => $this->oil->id, 'quantity' => null, 'unit' => 'l'],
            // The figure the line holds: it stays the manager's
            ['ingredient_id' => $this->rice->id, 'quantity' => '0', 'unit' => 'g'],
        ];
        foreach ([$cook, $this->makeStaff(UserRole::MANAGER)] as $stranger) {
            $this->assertRefusal('not_own_draft', 403, fn () => $this->counts()->setLines($count, $again, $stranger));
        }
        $this->assertSame('8.500000', $this->line($count, $this->meat)->counted_quantity);
        $count = $this->counts()->setLines($count, $again, $this->owner);
        $this->assertSame(2, $count->lines_count);
        $this->assertSame(['9.000000', $this->owner->id], [$this->line($count, $this->meat)->counted_quantity, $this->line($count, $this->meat)->entered_by]);
        $this->assertSame($this->manager->id, $this->line($count, $this->rice)->entered_by);
        $this->assertSame([$this->manager->id, $this->owner->id], $count->refresh()->editors);
        $this->assertFalse(StockCountLine::where('count_id', $count->id)->where('ingredient_id', $this->oil->id)->exists());
        $frozen = $this->line($count, $this->meat);
        $this->assertSame([null, null, null, null, null, null], [$frozen->expected_quantity, $frozen->difference, $frozen->unit_cost, $frozen->counted_at, $frozen->previous_line_id, $frozen->movement_id]);

        // Submitted: the instant of the count is the server's clock at the submit
        $this->travelTo(Carbon::parse('2026-12-20 09:30:15'));
        // Not by a stranger: only the opener and the owner send a draft in (wave R)
        $this->assertRefusal('not_own_draft', 403, fn () => $this->counts()->submit($count, $cook));
        $count = $this->counts()->submit($count, $this->manager);
        $this->assertSame(
            [StockCountStatus::SUBMITTED, '2026-12-20 09:30:15', '2026-12-20 09:30:15', $this->manager->id],
            [$count->status, $count->counted_at->toDateTimeString(), $count->submitted_at->toDateTimeString(), $count->submitted_by],
        );
        // A second submit (a retried request) changes nothing: the instant is not moved
        $this->travelTo(Carbon::parse('2026-12-20 09:45:00'));
        $this->assertSame('2026-12-20 09:30:15', $this->counts()->submit($count, $cook)->counted_at->toDateTimeString());
        // A submitted count takes no more lines
        $this->assertRefusal('count_changed', 409, fn () => $this->counts()->setLines($count, $this->countLines([[$this->meat, '1']]), $this->manager));

        // Nothing was posted
        $this->assertSame(0, StockMovement::count());
        $this->assertSame([null, null], $this->held($this->meat));
        $this->assertSame(['stock.count_opened', 'stock.count_lines_changed', 'stock.count_lines_changed', 'stock.count_submitted'], $this->auditActions('stock.count'));
    }

    public function test_a_branch_has_one_open_count_and_the_refusal_names_it(): void
    {
        $first = $this->draft([[$this->meat, '5']]);

        $refused = $this->assertRefusal('count_open', 409, fn () => $this->counts()->open($this->branch, null, (string) Str::uuid(), $this->owner));
        $this->assertSame($first->uuid, $refused->context['uuid']);
        // Submitted is still open
        $this->counts()->submit($first, $this->manager);
        $this->assertRefusal('count_open', 409, fn () => $this->counts()->open($this->branch, null, (string) Str::uuid(), $this->owner));
        // The database's own guard (a partial unique index), whatever the application checked
        try {
            DB::transaction(fn () => StockCount::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(), 'status' => 'draft']));
            $this->fail('A second open count was accepted.');
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            $this->addToAssertionCount(1);
        }

        // Another branch counts on its own
        $elsewhere = $this->counts()->open($this->otherBranch, null, $key = (string) Str::uuid(), $this->owner)['count'];
        $this->assertSame($this->otherBranch->id, $elsewhere->branch_id);
        // A key is one count's: sent for another branch it is a client bug, not a replay
        $this->assertRefusal('idempotency_key_reused', 409, fn () => $this->counts()->open($this->branch, null, $key, $this->owner));

        // Once the first is posted or cancelled the branch may count again
        $this->counts()->post($first->refresh(), $this->owner);
        $second = $this->counts()->open($this->branch, null, (string) Str::uuid(), $this->manager)['count'];
        $this->counts()->cancel($second, 'Xato ochilgan', $this->manager);
        $this->assertSame(StockCountStatus::DRAFT, $this->counts()->open($this->branch, null, (string) Str::uuid(), $this->manager)['count']->status);
    }

    public function test_a_submitted_count_is_sent_back_or_cancelled_and_a_closed_one_takes_nothing(): void
    {
        $count = $this->submitted([[$this->meat, '5']]);

        $this->assertSame([1, 0], [$this->counts()->awaiting($this->store->id, $this->branch->id), $this->counts()->awaiting($this->store->id, $this->otherBranch->id)]);

        // Sent back: a draft again, the instant is forgotten
        $count = $this->counts()->reopen($count, '  Guruch sanalmagan  ', $this->owner);
        $this->assertSame([StockCountStatus::DRAFT, null, null, null, 'Guruch sanalmagan'], [$count->status, $count->counted_at, $count->submitted_at, $count->submitted_by, $count->reopen_reason]);
        $this->assertSame(0, $this->counts()->awaiting($this->store->id, $this->branch->id));
        $count = $this->counts()->setLines($count, $this->countLines([[$this->rice, '12']]), $this->manager);
        $this->travelTo(Carbon::parse('2026-12-20 11:00:00'));
        $count = $this->counts()->submit($count, $this->manager);
        $this->assertSame(['2026-12-20 11:00:00', null, 2], [$count->counted_at->toDateTimeString(), $count->reopen_reason, $count->lines_count]);

        // Cancelled, with who and why
        $count = $this->counts()->cancel($count, 'Qayta sanaymiz', $this->owner);
        $this->assertSame([StockCountStatus::CANCELLED, 'Qayta sanaymiz', $this->owner->id, '2026-12-20 11:00:00'], [$count->status, $count->cancel_reason, $count->cancelled_by, $count->cancelled_at->toDateTimeString()]);
        // A repeat answers the same count
        $this->assertSame(StockCountStatus::CANCELLED, $this->counts()->cancel($count, 'Yana', $this->owner)->status);

        foreach ([
            fn () => $this->counts()->setLines($count, $this->countLines([[$this->meat, '1']]), $this->manager),
            fn () => $this->counts()->submit($count, $this->manager),
            fn () => $this->counts()->reopen($count, 'Sabab', $this->owner),
            fn () => $this->counts()->post($count, $this->owner),
        ] as $call) {
            $this->assertRefusal('count_changed', 409, $call);
        }
        $this->assertSame(0, StockMovement::count());
        // A reason is required for both
        $draft = $this->draft([[$this->meat, '5']]);
        $this->assertInvalid('reason', fn () => $this->counts()->cancel($draft, '   ', $this->manager));
        $this->assertInvalid('reason', fn () => $this->counts()->reopen($this->counts()->submit($draft, $this->manager), '', $this->owner));
        // A draft cannot be posted, and nothing can be sent back that was not sent in
        $other = $this->draft([[$this->meat, '5']], $this->owner, $this->otherBranch);
        $this->assertRefusal('count_changed', 409, fn () => $this->counts()->post($other, $this->owner));
        $this->assertRefusal('count_changed', 409, fn () => $this->counts()->reopen($other, 'Sabab', $this->owner));

        $this->assertSame(
            ['stock.count_opened', 'stock.count_submitted', 'stock.count_reopened', 'stock.count_submitted', 'stock.count_cancelled', 'stock.count_opened', 'stock.count_submitted', 'stock.count_opened'],
            array_values(array_diff($this->auditActions('stock.count'), ['stock.count_lines_changed'])),
        );
    }

    public function test_the_lines_of_a_count_are_checked_as_a_stock_in_is(): void
    {
        $count = $this->draft([]);
        $set = fn (array $lines) => fn () => $this->counts()->setLines($count, $lines, $this->manager);
        $line = fn (Ingredient $ingredient, mixed $quantity, string $unit = 'kg') => ['ingredient_id' => $ingredient->id, 'quantity' => $quantity, 'unit' => $unit];

        $archived = $this->ingredient('Eski', 'kg');
        $archived->forceFill(['archived_at' => now()])->save();
        $prepared = $this->ingredient('Zirvak', 'kg', null, 'prepared');
        $unitless = $this->ingredient('Birliksiz', null);
        $theirs = $this->ingredient('Begona', 'kg', null, 'raw', $this->makeStore('Other Store'));

        $this->assertInvalid('lines.0.ingredient_id', $set([$line($theirs, '1')]), 'topilmadi');
        $this->assertInvalid('lines.0.ingredient_id', $set([$line($archived, '1')]), 'arxiv');
        $this->assertInvalid('lines.0.ingredient_id', $set([$line($prepared, '1')]), 'yarim tayyor');
        $this->assertInvalid('lines.0.ingredient_id', $set([$line($unitless, '1')]), "o'lchov birligini");
        $this->assertInvalid('lines.1.unit', $set([$line($this->meat, '1'), $line($this->rice, '1', 'l')]));
        $this->assertInvalid('lines.0.unit', $set([$line($this->oil, '1', 'dona')]));
        foreach (['-1', 'abc', '', '1,5', '1e3', '0.0000001'] as $bad) {
            $this->assertInvalid('lines.0.quantity', $set([$line($this->meat, $bad)]));
        }
        // 0.5 g is the smallest step of a kilogram ingredient; a gram cannot be split further than 6 decimals of a kg
        $this->assertInvalid('lines.0.quantity', $set([$line($this->meat, '0.0001', 'g')]), 'mayda');
        $this->assertInvalid('lines.0.quantity', $set([$line($this->meat, '100000.000001')]), 'juda katta');
        $this->assertInvalid('lines.1.ingredient_id', $set([$line($this->meat, '1'), $line($this->meat, '2')]), 'ikki marta');
        $this->assertInvalid('lines', $set(array_fill(0, StockCounts::MAX_LINES + 1, $line($this->meat, '1'))));
        $this->assertSame(0, StockCountLine::count());

        // The largest count of a line, and the smallest
        $count = $this->counts()->setLines($count, [$line($this->meat, '100000'), $line($this->rice, '0.5', 'g'), $line($this->oil, 3, 'l')], $this->manager);
        $this->assertSame(['100000.000000', '0.000500', '3.000000'], StockCountLine::where('count_id', $count->id)->orderBy('id')->pluck('counted_quantity')->all());
        // A line can be taken out even when its ingredient was archived meanwhile
        $this->meat->forceFill(['archived_at' => now()])->save();
        $this->assertSame(2, $this->counts()->setLines($count, [$line($this->meat, null)], $this->manager)->lines_count);

        // Nothing to submit: refused
        $this->counts()->setLines($count, [$line($this->rice, null), $line($this->oil, null)], $this->manager);
        $this->assertInvalid('lines', fn () => $this->counts()->submit($count->refresh(), $this->manager));
    }

    public function test_posting_adjusts_by_counted_minus_expected_at_the_average_and_freezes_the_lines(): void
    {
        $this->stockIn($this->meat, '10', '900000');
        $this->stockIn($this->rice, '25', '450000');
        $this->stockIn($this->oil, '4', '80000');

        $this->travelTo(Carbon::parse('2026-12-20 21:00:00'));
        $count = $this->submitted([[$this->meat, '8.5'], [$this->rice, '26'], [$this->oil, '4', 'l']]);
        $this->assertSame(0, StockMovement::where('kind', 'adjust')->count());

        $this->travelTo(Carbon::parse('2026-12-21 07:10:00'));
        $posted = $this->counts()->post($count, $this->owner);
        $this->assertFalse($posted['already']);
        $count = $posted['count'];
        $this->assertSame([StockCountStatus::POSTED, '2026-12-21 07:10:00', $this->owner->id, '2026-12-20 21:00:00'], [$count->status, $count->posted_at->toDateTimeString(), $count->posted_by, $count->counted_at->toDateTimeString()]);

        // Meat: 1.5 kg short; rice: 1 kg over; oil matched: no row
        $rows = StockMovement::where('source_type', 'count')->where('source_id', $count->id)->orderBy('ingredient_id')->get();
        $this->assertCount(2, $rows);
        $meat = $rows->firstWhere('ingredient_id', $this->meat->id);
        $this->assertSame(
            [StockMovementKind::ADJUST, '-1.500000', '90000.0000', null, '8.500000', null, 0, '2026-12-20 21:00:00', '2026-12-21 07:10:00', $this->owner->id, $this->branch->id],
            [$meat->kind, $meat->quantity, $meat->unit_cost, $meat->amount, $meat->quantity_after, $meat->avg_cost_after, $meat->seq, $meat->occurred_at->toDateTimeString(), $meat->posted_at->toDateTimeString(), $meat->created_by, $meat->branch_id],
        );
        $rice = $rows->firstWhere('ingredient_id', $this->rice->id);
        $this->assertSame(['1.000000', '18000.0000', '26.000000', null], [$rice->quantity, $rice->unit_cost, $rice->quantity_after, $rice->avg_cost_after]);

        // The balances are what was counted; the averages did not move
        $this->assertSame(['8.500000', '90000.0000'], $this->held($this->meat));
        $this->assertSame(['26.000000', '18000.0000'], $this->held($this->rice));
        $this->assertSame(['4.000000', '20000.0000'], $this->held($this->oil));

        // Every line is frozen, the matching one too
        $line = $this->line($count, $this->meat);
        $this->assertSame(['8.500000', '10.000000', '-1.500000', '90000.0000', '2026-12-20 21:00:00', null, $meat->id], [
            $line->counted_quantity, $line->expected_quantity, $line->difference, $line->unit_cost, $line->counted_at->toDateTimeString(), $line->previous_line_id, $line->movement_id,
        ]);
        $line = $this->line($count, $this->oil);
        $this->assertSame(['4.000000', '4.000000', '0.000000', '20000.0000', '2026-12-20 21:00:00', null], [
            $line->counted_quantity, $line->expected_quantity, $line->difference, $line->unit_cost, $line->counted_at->toDateTimeString(), $line->movement_id,
        ]);

        // A repeat answers the posted count and writes nothing
        $again = $this->counts()->post($count, $this->manager);
        $this->assertSame([true, StockCountStatus::POSTED, $this->owner->id], [$again['already'], $again['count']->status, $again['count']->posted_by]);
        $this->assertSame(2, StockMovement::where('kind', 'adjust')->count());
        $this->assertReplays();

        // The audit line: how many lines differed, the largest differences, the so'm only here (an owner's page)
        $audit = AuditLog::where('action', 'stock.count_posted')->sole();
        $this->assertSame([$this->owner->id, $this->store->id, $this->branch->id, $count->id], [$audit->user_id, $audit->store_id, $audit->branch_id, $audit->model_id]);
        $this->assertSame([3, 2, '135000.00', '18000.00'], [$audit->payload_json['lines'], $audit->payload_json['differing'], $audit->payload_json['shortage_amount'], $audit->payload_json['surplus_amount']]);
        $this->assertSame([["Go'sht", '-1.500000'], ['Guruch', '1.000000']], array_map(fn (array $row) => [$row['ingredient'], $row['difference']], $audit->payload_json['largest']));
    }

    public function test_a_negative_balance_is_counted_back_and_a_never_stocked_ingredient_opens_at_the_journal_price(): void
    {
        // Sold without ever entering a purchase: the ledger says -3 kg of meat
        $this->sell($this->meat, '3');
        $this->assertSame(['-3.000000', null], $this->held($this->meat));

        $count = $this->submitted([[$this->meat, '2'], [$this->rice, '25'], [$this->oil, '6', 'l']]);
        $count = $this->counts()->post($count, $this->owner)['count'];

        // Meat: expected -3, counted 2: +5, and with no average the journal price is adopted
        $this->assertSame(['-3.000000', '5.000000', '90000.0000'], [$this->line($count, $this->meat)->expected_quantity, $this->line($count, $this->meat)->difference, $this->line($count, $this->meat)->unit_cost]);
        $this->assertSame(['2.000000', '90000.0000'], $this->held($this->meat));
        // Rice was never stocked (no balance row): the count is its opening balance
        $this->assertSame(['0.000000', '25.000000', '18000.0000'], [$this->line($count, $this->rice)->expected_quantity, $this->line($count, $this->rice)->difference, $this->line($count, $this->rice)->unit_cost]);
        $this->assertSame(['25.000000', '18000.0000'], $this->held($this->rice));
        // Oil has no price anywhere: counted in, worth nothing known
        $this->assertSame(['6.000000', null], [$this->line($count, $this->oil)->difference, $this->line($count, $this->oil)->unit_cost]);
        $this->assertSame(['6.000000', null], $this->held($this->oil));

        // An adopted price is the journal's, not a purchase: no row says it set an average (the cost book reads those)
        $this->assertSame(0, StockMovement::where('kind', 'adjust')->whereNotNull('avg_cost_after')->count());
        $this->assertSame(['90000.0000', '18000.0000', null], StockMovement::where('kind', 'adjust')->orderBy('ingredient_id')->pluck('unit_cost')->all());
        $this->assertReplays();

        // The next priced receipt weighs against the opening balance: 25 kg at 18 000 + 25 kg for 500 000
        $this->stockIn($this->rice, '25', '500000');
        $this->assertSame(['50.000000', '19000.0000'], $this->held($this->rice));
        $this->assertReplays();
    }

    public function test_what_happened_after_the_count_stays_on_top_of_it(): void
    {
        $this->stockIn($this->meat, '10', '900000');
        $this->stockIn($this->rice, '20', '360000');
        $this->stockIn($this->oil, '5', '100000');

        // Counted at 21:00: meat 8, rice 20, oil 5
        $this->travelTo(Carbon::parse('2026-12-20 21:00:00'));
        $count = $this->submitted([[$this->meat, '8'], [$this->rice, '20'], [$this->oil, '5', 'l']]);

        // Next morning, before anybody approves: 5 kg of meat arrives, and a line is sold that takes 2 kg of rice
        $this->travelTo(Carbon::parse('2026-12-21 08:00:00'));
        $this->stockIn($this->meat, '5', '450000');
        $this->sell($this->rice, '2');
        // And a till that was offline last night syncs: 1 l of oil sold at 20:30, BEFORE the count, posted only now
        $this->sell($this->oil, '1', Carbon::parse('2026-12-20 20:30:00'));
        $this->assertSame(['15.000000', '18.000000', '4.000000'], [$this->held($this->meat)[0], $this->held($this->rice)[0], $this->held($this->oil)[0]]);

        $this->travelTo(Carbon::parse('2026-12-21 09:00:00'));
        $count = $this->counts()->post($count, $this->owner)['count'];

        // Meat: the ledger held 10 at the count, 8 were there: -2; the morning's receipt stays on top: 13
        $this->assertSame(['10.000000', '-2.000000'], [$this->line($count, $this->meat)->expected_quantity, $this->line($count, $this->meat)->difference]);
        $this->assertSame('13.000000', $this->held($this->meat)[0]);
        // Rice: counted what the ledger held; the morning's sale is not adjusted away: no row, 18 left
        $this->assertSame(['20.000000', '0.000000', null], [$this->line($count, $this->rice)->expected_quantity, $this->line($count, $this->rice)->difference, $this->line($count, $this->rice)->movement_id]);
        $this->assertSame('18.000000', $this->held($this->rice)[0]);
        // Oil: the late sale happened before the count, so the ledger held 4 then; 5 were counted: +1
        $this->assertSame(['4.000000', '1.000000'], [$this->line($count, $this->oil)->expected_quantity, $this->line($count, $this->oil)->difference]);
        $this->assertSame('5.000000', $this->held($this->oil)[0]);

        $this->assertSame([$this->meat->id => '-2.000000', $this->oil->id => '1.000000'], $this->adjusted($count));
        // The rows say when the count was taken, and when they were written
        $this->assertSame([['2026-12-20 21:00:00', '2026-12-21 09:00:00']], StockMovement::where('kind', 'adjust')->get()->map(fn (StockMovement $row) => [$row->occurred_at->toDateTimeString(), $row->posted_at->toDateTimeString()])->unique()->values()->all());
        $this->assertReplays();

        // A sale that happened in the very second of the count belongs to before it
        $next = $this->submitted([[$this->rice, '15']]);
        $this->sell($this->rice, '1', $next->counted_at);
        $next = $this->counts()->post($next, $this->owner)['count'];
        $this->assertSame(['17.000000', '-2.000000', '15.000000'], [$this->line($next, $this->rice)->expected_quantity, $this->line($next, $this->rice)->difference, $this->held($this->rice)[0]]);
    }

    public function test_a_manager_cannot_approve_a_count_they_sent_in_but_the_owner_can(): void
    {
        $this->stockIn($this->meat, '10', '900000');
        $other = $this->makeStaff(UserRole::MANAGER, $this->branch);

        $count = $this->submitted([[$this->meat, '9']], $this->manager);
        $refused = $this->assertRefusal('own_count', 403, fn () => $this->counts()->post($count, $this->manager));
        $this->assertStringContainsString('boshqa odam', $refused->getMessage());
        $this->assertSame([StockCountStatus::SUBMITTED, 0], [$count->refresh()->status, StockMovement::where('kind', 'adjust')->count()]);
        // Somebody who had no hand in it approves
        $this->assertSame(false, $this->counts()->post($count, $other)['already']);
        $this->assertSame('9.000000', $this->held($this->meat)[0]);

        // Sent back and sent in again by somebody else (only the owner may, wave R; another manager is refused): the
        // one who opened and typed it still does not approve (security review B1); a third person does
        $count = $this->submitted([[$this->meat, '8']], $other);
        $this->assertRefusal('own_count', 403, fn () => $this->counts()->post($count, $other));
        $count = $this->counts()->reopen($count, 'Qayta sanang', $this->owner);
        $this->assertRefusal('not_own_draft', 403, fn () => $this->counts()->submit($count, $this->manager));
        $count = $this->counts()->submit($count, $this->owner);
        $this->assertRefusal('own_count', 403, fn () => $this->counts()->post($count, $other));
        $this->assertSame(false, $this->counts()->post($count, $this->manager)['already']);

        // The owner counts and approves alone
        $count = $this->submitted([[$this->meat, '7.5']], $this->owner);
        $this->assertSame(false, $this->counts()->post($count, $this->owner)['already']);
        $this->assertSame('7.500000', $this->held($this->meat)[0]);
    }

    public function test_each_line_points_at_the_previous_posted_line_of_its_ingredient(): void
    {
        $first = $this->counts()->post($this->submitted([[$this->meat, '10'], [$this->rice, '20']]), $this->owner)['count'];
        // A cancelled count in between leaves no trace in the chain
        $this->travelTo(Carbon::parse('2026-12-21 08:00:00'));
        $this->counts()->cancel($this->submitted([[$this->meat, '1'], [$this->rice, '1']]), 'Xato', $this->owner);
        // A partial count: meat only
        $this->travelTo(Carbon::parse('2026-12-22 08:00:00'));
        $second = $this->counts()->post($this->submitted([[$this->meat, '9']]), $this->owner)['count'];
        // Rice and oil, in another count; and the other branch's count of the same ingredient is its own chain
        $this->travelTo(Carbon::parse('2026-12-23 08:00:00'));
        $third = $this->counts()->post($this->submitted([[$this->rice, '18'], [$this->oil, '3', 'l']]), $this->owner)['count'];
        $elsewhere = $this->counts()->post($this->submitted([[$this->meat, '4']], $this->owner, $this->otherBranch), $this->owner)['count'];
        $this->travelTo(Carbon::parse('2026-12-24 08:00:00'));
        $fourth = $this->counts()->post($this->submitted([[$this->meat, '8'], [$this->rice, '18']]), $this->owner)['count'];

        $this->assertSame([null, null], [$this->line($first, $this->meat)->previous_line_id, $this->line($first, $this->rice)->previous_line_id]);
        $this->assertSame($this->line($first, $this->meat)->id, $this->line($second, $this->meat)->previous_line_id);
        $this->assertSame([$this->line($first, $this->rice)->id, null], [$this->line($third, $this->rice)->previous_line_id, $this->line($third, $this->oil)->previous_line_id]);
        $this->assertNull($this->line($elsewhere, $this->meat)->previous_line_id);
        $this->assertSame([$this->line($second, $this->meat)->id, $this->line($third, $this->rice)->id], [$this->line($fourth, $this->meat)->previous_line_id, $this->line($fourth, $this->rice)->previous_line_id]);

        // Between two consecutive lines of an ingredient the ledger holds no adjust row but the later line's own
        $this->assertSame(['10.000000', '-1.000000', '-1.000000'], StockMovement::where('kind', 'adjust')->where('branch_id', $this->branch->id)->where('ingredient_id', $this->meat->id)->orderBy('id')->pluck('quantity')->all());
        $this->assertReplays();
    }

    public function test_a_posted_or_cancelled_count_and_its_lines_never_change(): void
    {
        $this->stockIn($this->meat, '10', '900000');
        $posted = $this->counts()->post($this->submitted([[$this->meat, '9']]), $this->owner)['count'];
        $cancelled = $this->counts()->cancel($this->draft([[$this->meat, '5']]), 'Xato', $this->owner);
        $open = $this->draft([[$this->oil, '5', 'l']]);

        $refused = function (callable $write, string $label): void {
            try {
                DB::transaction($write);
                $this->fail("{$label}: not refused");
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertSame('23001', (string) $e->getCode(), "{$label}: {$e->getMessage()}");
            }
        };
        foreach (['posted' => $posted, 'cancelled' => $cancelled] as $state => $count) {
            $line = $this->line($count, $this->meat);
            $refused(fn () => DB::table('stock_counts')->where('id', $count->id)->update(['note' => 'Boshqa']), "{$state}: header update");
            $refused(fn () => DB::table('stock_counts')->where('id', $count->id)->update(['status' => 'draft']), "{$state}: header back to draft");
            $refused(fn () => DB::table('stock_counts')->where('id', $count->id)->delete(), "{$state}: header delete");
            $refused(fn () => DB::table('stock_count_lines')->where('id', $line->id)->update(['counted_quantity' => '99']), "{$state}: line update");
            $refused(fn () => DB::table('stock_count_lines')->where('id', $line->id)->update(['difference' => '0']), "{$state}: line figures");
            $refused(fn () => DB::table('stock_count_lines')->where('id', $line->id)->delete(), "{$state}: line delete");
            $refused(fn () => DB::table('stock_count_lines')->insert([
                'count_id' => $count->id, 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'ingredient_id' => $this->rice->id, 'counted_quantity' => '1',
            ]), "{$state}: line insert");
            // A line of an open count cannot be moved into a closed one either
            $refused(fn () => DB::table('stock_count_lines')->where('count_id', $open->id)->update(['count_id' => $count->id]), "{$state}: line moved in");
        }
        $this->assertSame(['9.000000', '-1.000000'], [$this->line($posted, $this->meat)->counted_quantity, $this->line($posted, $this->meat)->difference]);

        // An open count is not in the way
        $this->assertSame(1, DB::table('stock_counts')->where('id', $open->id)->update(['note' => 'Tuzatildi']));
        $this->assertSame(1, DB::table('stock_count_lines')->where('count_id', $open->id)->update(['counted_quantity' => '6']));
        $this->assertSame(1, DB::table('stock_count_lines')->where('count_id', $open->id)->delete());
    }
}
