<?php

namespace Tests\Feature\Stock\Control;

use App\Domain\Pos\Stock\StockPosting;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockMovement;
use App\Models\StockSweepCursor;
use App\Models\StockThreshold;
use App\Models\StockWriteoff;
use App\Models\Store;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\Concerns\AsSchemaOwner;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\TestCase;

/**
 * A3 (design 2.2 to 2.4, test group H): the stock control tables stay inside ONE store. The policy `tenant` looks at
 * store_id alone and a foreign key is satisfied by any store's parent, so a trigger refuses a row whose branch,
 * ingredient or parent count is another store's, on insert and on change. Also: the ledger's widened source list,
 * the writers inside a tenant request, and the migrations run again.
 */
class StockControlTenancyTest extends TestCase
{
    use RefreshDatabase;
    use StockControlFixtures;

    private const TABLES_MIGRATION = 'migrations/2026_12_31_100100_create_stock_control_tables.php';

    private const SOURCES_MIGRATION = 'migrations/2026_12_31_100110_widen_stock_movements_source_types.php';

    private Ingredient $meat;

    private Ingredient $rice;

    private Store $other;

    private Branch $theirBranch;

    private Ingredient $theirMeat;

    private StockCount $mine;

    private StockCount $theirs;

    private StockWriteoff $writeoff;

    private function seedControl(): void
    {
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg', '90000');
        $this->rice = $this->ingredient('Guruch', 'kg', '18000');
        $this->stockIn($this->meat, '10', '900000');
        $this->thresholds()->set($this->branch, [['ingredient_id' => $this->meat->id, 'min_quantity' => '3', 'unit' => 'kg']], $this->owner);
        $this->writeoff = $this->writeoffs()->create($this->branch, ['reason' => 'spoiled', 'lines' => [['ingredient_id' => $this->meat->id, 'quantity' => '1', 'unit' => 'kg']]], (string) Str::uuid(), $this->owner)['writeoff'];
        $this->mine = $this->draft([[$this->meat, '8']], $this->owner);
        DB::table('stock_sweep_cursors')->insert(['store_id' => $this->store->id, 'void_cursor_id' => 1, 'updated_at' => now()]);

        $this->other = $this->makeStore('Other Store');
        $this->theirBranch = $this->makeBranch($this->other, 'Their Branch');
        $this->theirMeat = $this->ingredient("Begona go'sht", 'kg', null, 'raw', $this->other);
        $their = $this->makeStaff(\App\Enums\UserRole::OWNER, null, $this->other);
        $this->thresholds()->set($this->theirBranch, [['ingredient_id' => $this->theirMeat->id, 'min_quantity' => '7', 'unit' => 'kg']], $their);
        $this->writeoffs()->create($this->theirBranch, ['reason' => 'expired', 'lines' => [['ingredient_id' => $this->theirMeat->id, 'quantity' => '2', 'unit' => 'kg']]], (string) Str::uuid(), $their);
        $this->theirs = $this->counts()->setLines($this->counts()->open($this->theirBranch, null, (string) Str::uuid(), $their)['count'], [['ingredient_id' => $this->theirMeat->id, 'quantity' => '4', 'unit' => 'kg']], $their);
        DB::table('stock_sweep_cursors')->insert(['store_id' => $this->other->id, 'void_cursor_id' => 9, 'updated_at' => now()]);
    }

    /**
     * @param  list<string>  $codes
     */
    private function assertRefused(array $codes, callable $write, string $label): void
    {
        try {
            // A savepoint: the refusal undoes this statement only
            DB::transaction($write);
            $this->fail("{$label}: not refused");
        } catch (QueryException $e) {
            $this->assertContains((string) $e->getCode(), $codes, "{$label}: {$e->getMessage()}");
        }
    }

    /**
     * Every way a stock control row could point out of its store, on insert and on update, and what stays allowed.
     */
    private function assertControlRowsStayInTheirStore(string $who): void
    {
        $base = ['store_id' => $this->store->id, 'branch_id' => $this->branch->id];
        $threshold = $base + ['ingredient_id' => $this->rice->id, 'min_quantity' => '1'];
        $count = $base + ['uuid' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid(), 'status' => 'cancelled'];
        $line = $base + ['count_id' => $this->mine->id, 'ingredient_id' => $this->rice->id, 'counted_quantity' => '1'];
        $writeoff = $base + ['uuid' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid(), 'reason' => 'spoiled', 'written_at' => now()];
        $insert = fn (string $table, array $row) => fn () => DB::table($table)->insert($row);
        $update = fn (string $table, array $where, array $set) => fn () => DB::table($table)->where($where)->update($set);

        // INSERT: 23514 is the trigger. Under the tenant role a row for another store may be refused by the policy first (42501)
        $this->assertRefused(['23514'], $insert('stock_thresholds', ['branch_id' => $this->theirBranch->id] + $threshold), "{$who}: a threshold in their branch");
        $this->assertRefused(['23514'], $insert('stock_thresholds', ['ingredient_id' => $this->theirMeat->id] + $threshold), "{$who}: a threshold of their ingredient");
        $this->assertRefused(['23514'], $insert('stock_counts', ['branch_id' => $this->theirBranch->id] + $count), "{$who}: a count in their branch");
        $this->assertRefused(['23514'], $insert('stock_writeoffs', ['branch_id' => $this->theirBranch->id] + $writeoff), "{$who}: a write-off in their branch");
        $this->assertRefused(['23514'], $insert('stock_count_lines', ['branch_id' => $this->theirBranch->id] + $line), "{$who}: a line in their branch");
        $this->assertRefused(['23514'], $insert('stock_count_lines', ['ingredient_id' => $this->theirMeat->id] + $line), "{$who}: a line of their ingredient");
        $this->assertRefused(['23514'], $insert('stock_count_lines', ['count_id' => $this->theirs->id] + $line), "{$who}: a line in their count");
        // A line belongs to its count's branch too
        $this->assertRefused(['23514'], $insert('stock_count_lines', ['branch_id' => $this->otherBranch->id] + $line), "{$who}: a line in another branch than its count");
        $this->assertRefused(['23514', '42501'], $insert('stock_thresholds', ['store_id' => $this->other->id] + $threshold), "{$who}: a threshold for their store");
        $this->assertRefused(['23503', '42501'], $insert('stock_sweep_cursors', ['store_id' => 987654321]), "{$who}: a cursor of no store");

        // UPDATE of each checked column
        $ownThreshold = ['branch_id' => $this->branch->id, 'ingredient_id' => $this->meat->id];
        $ownLine = ['count_id' => $this->mine->id, 'ingredient_id' => $this->meat->id];
        $this->assertRefused(['23514'], $update('stock_thresholds', $ownThreshold, ['branch_id' => $this->theirBranch->id]), "{$who}: a threshold to their branch");
        $this->assertRefused(['23514'], $update('stock_thresholds', $ownThreshold, ['ingredient_id' => $this->theirMeat->id]), "{$who}: a threshold to their ingredient");
        $this->assertRefused(['23514', '42501'], $update('stock_thresholds', $ownThreshold, ['store_id' => $this->other->id]), "{$who}: a threshold to their store");
        $this->assertRefused(['23514'], $update('stock_counts', ['id' => $this->mine->id], ['branch_id' => $this->theirBranch->id]), "{$who}: a count to their branch");
        $this->assertRefused(['23514', '42501'], $update('stock_counts', ['id' => $this->mine->id], ['store_id' => $this->other->id]), "{$who}: a count to their store");
        $this->assertRefused(['23514'], $update('stock_writeoffs', ['id' => $this->writeoff->id], ['branch_id' => $this->theirBranch->id]), "{$who}: a write-off to their branch");
        $this->assertRefused(['23514', '42501'], $update('stock_writeoffs', ['id' => $this->writeoff->id], ['store_id' => $this->other->id]), "{$who}: a write-off to their store");
        $this->assertRefused(['23514'], $update('stock_count_lines', $ownLine, ['branch_id' => $this->theirBranch->id]), "{$who}: a line to their branch");
        $this->assertRefused(['23514'], $update('stock_count_lines', $ownLine, ['ingredient_id' => $this->theirMeat->id]), "{$who}: a line to their ingredient");
        $this->assertRefused(['23514'], $update('stock_count_lines', $ownLine, ['count_id' => $this->theirs->id]), "{$who}: a line to their count");
        $this->assertRefused(['23514', '42501'], $update('stock_count_lines', $ownLine, ['store_id' => $this->other->id]), "{$who}: a line to their store");

        // The other checks of the tables
        $this->assertRefused(['23514'], $insert('stock_thresholds', ['min_quantity' => '0'] + $threshold), "{$who}: a threshold of zero");
        $this->assertRefused(['23514'], $insert('stock_counts', ['status' => 'approved'] + $count), "{$who}: an unknown status");
        $this->assertRefused(['23514'], $insert('stock_count_lines', ['counted_quantity' => '-0.000001'] + $line), "{$who}: a negative count");
        $this->assertRefused(['23505'], $insert('stock_count_lines', ['ingredient_id' => $this->meat->id] + $line), "{$who}: an ingredient twice in a count");

        // Nothing moved
        $this->assertSame([$this->store->id, $this->branch->id], array_values((array) DB::table('stock_counts')->where('id', $this->mine->id)->first(['store_id', 'branch_id'])), $who);
        $this->assertSame(1, DB::table('stock_count_lines')->where($ownLine)->where($base)->count(), $who);
        $this->assertSame(1, DB::table('stock_thresholds')->where($ownThreshold)->where('store_id', $this->store->id)->count(), $who);

        // What the application does is not in the way
        $this->assertTrue($insert('stock_thresholds', $threshold)());
        $this->assertTrue($insert('stock_count_lines', $line)());
        $this->assertTrue($insert('stock_counts', $count)());
        $this->assertSame(1, $update('stock_thresholds', $ownThreshold, ['min_quantity' => '4'])());
        $this->assertSame(1, $update('stock_count_lines', $ownLine, ['counted_quantity' => '7.5'])());
        $this->assertSame(1, $update('stock_writeoffs', ['id' => $this->writeoff->id], ['note' => 'Sinov'])());
        $this->assertSame(1, $update('stock_sweep_cursors', ['store_id' => $this->store->id], ['void_cursor_id' => 2])());
    }

    public function test_a_stock_control_row_cannot_point_at_another_stores_branch_ingredient_or_count(): void
    {
        $this->seedControl();
        DB::beginTransaction();
        try {
            $this->assertControlRowsStayInTheirStore('login role');
        } finally {
            DB::rollBack();
        }

        // As the role every tenant request's transaction runs in (CI job tests-app-role): the policy lets a store
        // change its own rows, so here the trigger is the only thing between a row and another store's parent
        $role = TenantRlsPolicyTest::tenantRole();
        if ($role === null) {
            return;
        }
        DB::beginTransaction();
        try {
            DB::unprepared("SET LOCAL ROLE \"{$role}\"; SELECT set_config('app.store_id', '{$this->store->id}', true)");
            $this->assertSame($role, DB::scalar('SELECT current_user'));
            $this->assertControlRowsStayInTheirStore('tenant role');
        } finally {
            DB::rollBack();
        }
    }

    public function test_inside_a_tenant_request_a_store_reads_and_writes_only_its_own_stock_control(): void
    {
        $this->seedControl();

        app(TenantContext::class)->runAs($this->store->id, function () {
            // The models read the bound store's rows only (the store scope), whatever the query says
            $this->assertSame([$this->store->id], StockCount::query()->distinct()->pluck('store_id')->all());
            $this->assertSame([$this->store->id], StockCountLine::query()->distinct()->pluck('store_id')->all());
            $this->assertSame([$this->store->id], StockWriteoff::query()->distinct()->pluck('store_id')->all());
            $this->assertSame([$this->store->id], StockThreshold::query()->distinct()->pluck('store_id')->all());
            $this->assertSame([$this->store->id], StockSweepCursor::query()->distinct()->pluck('store_id')->all());
            $this->assertNull(StockCount::find($this->theirs->id));
            $this->assertNull(StockCount::where('uuid', $this->theirs->uuid)->first());

            // The read models name the store: asked for their branch they answer nothing
            $this->assertSame([], $this->thresholds()->of($this->store->id, $this->theirBranch->id));
            $this->assertSame([], $this->lowStock()->of($this->store->id, $this->theirBranch->id));
            $this->assertSame([], $this->lowStock()->low($this->store->id, $this->theirBranch->id));
            $this->assertSame([$this->meat->id], array_keys($this->lowStock()->of($this->store->id, $this->branch->id)));

            // The writers work as the tenant: a count through all its states, a write-off and its void, a threshold
            $count = $this->counts()->post($this->counts()->submit($this->mine, $this->manager), $this->owner)['count'];
            $this->assertSame(['9.000000', '-1.000000', '8.000000'], [$this->line($count, $this->meat)->expected_quantity, $this->line($count, $this->meat)->difference, $this->held($this->meat)[0]]);
            $this->assertTrue($this->writeoffs()->void($this->writeoff, 'Xato', $this->owner)['writeoff']->isVoided());
            $this->assertCount(1, $this->thresholds()->set($this->branch, [['ingredient_id' => $this->rice->id, 'min_quantity' => '500', 'unit' => 'g']], $this->manager));
            $this->assertReplays();

            if (!TenantRls::enabled()) {
                return;
            }
            // The policy itself, inside a transaction of the request: their rows are not there to read or to change
            foreach (['stock_thresholds', 'stock_counts', 'stock_count_lines', 'stock_writeoffs', 'stock_sweep_cursors'] as $table) {
                $this->assertSame(0, DB::transaction(fn () => DB::table($table)->where('store_id', $this->other->id)->count()), $table);
                $this->assertGreaterThan(0, DB::transaction(fn () => DB::table($table)->where('store_id', $this->store->id)->count()), $table);
                $this->assertSame(0, DB::transaction(fn () => DB::table($table)->where('store_id', $this->other->id)->update(['updated_at' => now()])), $table);
                $this->assertSame(0, DB::transaction(fn () => DB::table($table)->where('store_id', $this->other->id)->delete()), $table);
            }
            // Their count cannot be opened, typed into or posted from here: the row is not found
            foreach ([
                fn () => $this->counts()->submit($this->theirs, $this->owner),
                fn () => $this->counts()->setLines($this->theirs, [], $this->owner),
                fn () => $this->counts()->post($this->theirs, $this->owner),
            ] as $call) {
                try {
                    DB::transaction($call);
                    $this->fail('A tenant request reached another store\'s count.');
                } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|QueryException $e) {
                    $this->addToAssertionCount(1);
                }
            }
        });

        // Outside the request nothing of theirs changed
        $this->assertSame(['draft', 1], [(string) DB::table('stock_counts')->where('id', $this->theirs->id)->value('status'), DB::table('stock_count_lines')->where('count_id', $this->theirs->id)->count()]);
        $this->assertSame('7.000000', (string) DB::table('stock_thresholds')->where('store_id', $this->other->id)->value('min_quantity'));
    }

    public function test_the_ledger_accepts_the_two_new_sources_and_still_refuses_an_unknown_one(): void
    {
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg');
        $movement = fn (array $over) => $over + [
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'ingredient_id' => $this->meat->id, 'kind' => 'adjust', 'quantity' => '1',
            'quantity_after' => '1', 'source_type' => 'count', 'source_id' => 1, 'occurred_at' => now(), 'posted_at' => now(),
        ];
        foreach (['transfer', 'banquet', 'Count', ''] as $source) {
            $this->assertRefused(['23514'], fn () => DB::table('stock_movements')->insert($movement(['source_type' => $source])), "source {$source}");
        }
        foreach (StockMovement::SOURCES as $i => $source) {
            // A write-off's rows are `waste` (the CHECK pairs the two new sources with their kinds)
            $this->assertTrue(DB::table('stock_movements')->insert($movement(['source_type' => $source, 'source_id' => 10 + $i] + ($source === 'writeoff' ? ['kind' => 'waste', 'quantity' => '-1'] : []))), $source);
        }
        $this->assertSame(['order_item', 'menu_batch', 'receipt', 'count', 'writeoff'], StockMovement::SOURCES);
        $this->assertStringContainsString("'writeoff'", (string) DB::scalar("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conrelid = 'stock_movements'::regclass AND conname = 'stock_movements_source_type_check'"));

        // The writer refuses it before the database does, and a posting keeps the sign of its kind
        $at = now();
        foreach ([
            fn () => new StockPosting($this->branch->id, $this->meat->id, \App\Enums\StockMovementKind::WASTE, '-1', 'transfer', 1, $at),
            fn () => StockPosting::adjust($this->branch->id, $this->meat->id, '0', 1, $at),
            fn () => StockPosting::adjust($this->branch->id, $this->meat->id, '0.0000001', 1, $at),
            fn () => StockPosting::waste($this->branch->id, $this->meat->id, '0', 1, $at),
            fn () => StockPosting::waste($this->branch->id, $this->meat->id, '-1', 1, $at),
            fn () => StockPosting::cookedVoid($this->branch->id, $this->meat->id, '-0.5', 1, $at),
            fn () => StockPosting::voidWaste(new StockMovement(['kind' => 'waste', 'source_type' => 'writeoff', 'quantity' => '1']), 100),
            fn () => StockPosting::voidWaste(new StockMovement(['kind' => 'waste', 'source_type' => 'order_item', 'quantity' => '-1']), 100),
            fn () => StockPosting::voidWaste(new StockMovement(['kind' => 'sale', 'source_type' => 'order_item', 'quantity' => '-1']), 100),
        ] as $i => $call) {
            try {
                $call();
                $this->fail("Case {$i} was accepted.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(['adjust', '-2.5', 'count', 7, 0], [($adjust = StockPosting::adjust($this->branch->id, $this->meat->id, '-2.5', 7, $at, '90000', 3))->kind->value, $adjust->quantity, $adjust->sourceType, $adjust->sourceId, $adjust->seq]);
        $this->assertSame(['waste', '-0.25', 'writeoff', 4], [($waste = StockPosting::waste($this->branch->id, $this->meat->id, '0.25', 9, $at, 4))->kind->value, $waste->quantity, $waste->sourceType, $waste->seq]);
        $this->assertSame(['waste', '-0.15', 'order_item', 501, 0], [($cooked = StockPosting::cookedVoid($this->branch->id, $this->meat->id, '0.15', 501, $at, '90000'))->kind->value, $cooked->quantity, $cooked->sourceType, $cooked->sourceId, $cooked->seq]);

        // A cooked void and a sale of the same line are different events of the ledger: both fit, each once
        $posted = $this->ledgerPost([StockPosting::sale($this->branch->id, $this->meat->id, '0.15', 777, $at), StockPosting::cookedVoid($this->branch->id, $this->meat->id, '0.15', 778, $at)]);
        $this->assertCount(2, $posted);
        $this->assertRefused(['23505'], fn () => $this->ledgerPost([StockPosting::cookedVoid($this->branch->id, $this->meat->id, '0.15', 778, $at)]), 'a cooked void posted twice');
    }

    /** What the database refuses whoever writes it: a reason nobody may choose, a source with the wrong kind. */
    private function assertReasonsAndPairsAreChecked(string $who): void
    {
        $base = ['store_id' => $this->store->id, 'branch_id' => $this->branch->id];
        $writeoff = fn (string $reason) => $base + ['uuid' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid(), 'reason' => $reason, 'written_at' => now()];
        $movement = fn (string $kind, string $source, int $id, string $quantity) => $base + [
            'ingredient_id' => $this->meat->id, 'kind' => $kind, 'quantity' => $quantity, 'quantity_after' => '1',
            'source_type' => $source, 'source_id' => $id, 'occurred_at' => now(), 'posted_at' => now(),
        ];
        $insert = fn (string $table, array $row) => fn () => DB::table($table)->insert($row);

        // stock_writeoffs.reason: the reasons of the form and nothing else (a cooked void has no header)
        foreach (['theft', 'Spoiled', '', 'voided_cooked', 'adjust'] as $reason) {
            $this->assertRefused(['23514'], $insert('stock_writeoffs', $writeoff($reason)), "{$who}: reason '{$reason}'");
        }
        $this->assertRefused(['23514'], fn () => DB::table('stock_writeoffs')->where('id', $this->writeoff->id)->update(['reason' => 'gift']), "{$who}: a reason changed to an unknown one");
        foreach (\App\Enums\StockWasteReason::manualValues() as $reason) {
            $this->assertTrue($insert('stock_writeoffs', $writeoff($reason))(), "{$who}: {$reason}");
        }

        // stock_movements: a count's rows are `adjust`, a write-off's are `waste`
        foreach ([['in', 'count', '5'], ['waste', 'count', '-5'], ['sale', 'count', '-5'], ['return', 'count', '5'], ['in', 'writeoff', '5'], ['adjust', 'writeoff', '5'], ['sale', 'writeoff', '-5'], ['return', 'writeoff', '5']] as $i => [$kind, $source, $quantity]) {
            $this->assertRefused(['23514'], $insert('stock_movements', $movement($kind, $source, 5000 + $i, $quantity)), "{$who}: {$kind} from a {$source}");
        }
        $this->assertTrue($insert('stock_movements', $movement('adjust', 'count', 6001, '5'))(), $who);
        $this->assertTrue($insert('stock_movements', $movement('adjust', 'count', 6002, '-5'))(), $who);
        $this->assertTrue($insert('stock_movements', $movement('waste', 'writeoff', 6003, '-5'))(), $who);
        // The reversal of a write-off is a `waste` row of the other sign
        $this->assertTrue($insert('stock_movements', $movement('waste', 'writeoff', 6004, '5'))(), $who);
        // The other sources keep their kinds
        $this->assertTrue($insert('stock_movements', $movement('waste', 'order_item', 6005, '-5'))(), $who);
        $this->assertTrue($insert('stock_movements', $movement('in', 'receipt', 6006, '5'))(), $who);
        $this->assertTrue($insert('stock_movements', $movement('sale', 'order_item', 6007, '-5'))(), $who);
    }

    /** Security review N3. */
    public function test_the_database_checks_a_write_offs_reason_and_the_kind_of_a_count_or_write_off_row(): void
    {
        $this->seedControl();
        DB::beginTransaction();
        try {
            $this->assertReasonsAndPairsAreChecked('login role');
        } finally {
            DB::rollBack();
        }

        $role = TenantRlsPolicyTest::tenantRole();
        if ($role === null) {
            return;
        }
        DB::beginTransaction();
        try {
            DB::unprepared("SET LOCAL ROLE \"{$role}\"; SELECT set_config('app.store_id', '{$this->store->id}', true)");
            $this->assertSame($role, DB::scalar('SELECT current_user'));
            $this->assertReasonsAndPairsAreChecked('tenant role');
        } finally {
            DB::rollBack();
        }
    }

    #[AsSchemaOwner]
    public function test_the_migrations_can_be_run_again_and_rolled_back(): void
    {
        $tables = require database_path(self::TABLES_MIGRATION);
        $sources = require database_path(self::SOURCES_MIGRATION);

        $check = fn () => (string) DB::scalar("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conrelid = 'stock_movements'::regclass AND conname = 'stock_movements_source_type_check'");
        $checks = fn () => (int) DB::scalar("SELECT count(*) FROM pg_constraint WHERE conrelid = 'stock_movements'::regclass AND conname LIKE 'stock_movements_source_type_check%'");
        $triggers = fn () => DB::table('pg_trigger')->whereRaw("tgrelid::regclass::text LIKE 'stock\\_%'")->whereRaw('NOT tgisinternal')
            ->whereRaw("(tgname LIKE '%\\_frozen' OR (tgname LIKE '%\\_store\\_match' AND tgrelid::regclass::text NOT IN ('stock_movements', 'stock_receipts')))")
            ->orderBy('tgname')->pluck('tgname')->all();
        $policies = fn () => (int) DB::scalar("SELECT count(*) FROM pg_policy p JOIN pg_class c ON c.oid = p.polrelid WHERE p.polname = 'tenant' AND c.relrowsecurity AND c.relname IN ('stock_thresholds', 'stock_counts', 'stock_count_lines', 'stock_writeoffs', 'stock_sweep_cursors')");
        $indexValid = fn () => DB::scalar("SELECT i.indisvalid FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid WHERE c.relname = 'stock_movements_occurred_index'");
        $expected = [
            'stock_count_lines_frozen', 'stock_count_lines_store_match', 'stock_counts_frozen', 'stock_counts_store_match',
            'stock_thresholds_store_match', 'stock_writeoffs_store_match',
        ];
        $assertUp = function () use ($check, $checks, $triggers, $policies, $indexValid, $expected): void {
            $this->assertSame($expected, $triggers());
            $this->assertSame(5, $policies());
            $this->assertStringContainsString("'count'", $check());
            $this->assertSame(1, $checks());
            $this->assertTrue($indexValid());
            $this->assertSame(TenantRls::POLICY === "store_id = nullif(current_setting('app.store_id', true), '')::bigint", true);
            $this->assertStringContainsString('BEFORE INSERT OR UPDATE OF store_id, branch_id, ingredient_id, count_id ON', (string) DB::scalar("SELECT pg_get_triggerdef(oid) FROM pg_trigger WHERE tgname = 'stock_count_lines_store_match'"));
            $this->assertStringContainsString('BEFORE INSERT OR DELETE OR UPDATE ON', (string) DB::scalar("SELECT pg_get_triggerdef(oid) FROM pg_trigger WHERE tgname = 'stock_count_lines_frozen'"));
            $this->assertStringContainsString('BEFORE DELETE OR UPDATE ON', (string) DB::scalar("SELECT pg_get_triggerdef(oid) FROM pg_trigger WHERE tgname = 'stock_counts_frozen'"));
            $this->assertSame(1, (int) DB::scalar("SELECT count(*) FROM pg_indexes WHERE indexname = 'stock_counts_open_unique' AND indexdef LIKE '%UNIQUE%WHERE%draft%submitted%'"));
        };

        // As migrated; and run again: nothing to do, no error. (The third migration, the index on occurred_at, is
        // built CONCURRENTLY by App\Support\ConcurrentIndex, which cannot run inside this test's transaction: it is
        // asserted to be there and valid, and its rerun is ConcurrentIndex's own IF NOT EXISTS.)
        $assertUp();
        $tables->up();
        $sources->up();
        $assertUp();

        // Interrupted between the steps of the CHECK swap: the run after it finishes the job
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_source_type_check2 CHECK (source_type IN ('order_item')) NOT VALID");
        $sources->up();
        $assertUp();
        $sources->down();
        $this->assertStringNotContainsString("'count'", $check());
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_source_type_check2 CHECK (source_type IN ('order_item', 'menu_batch', 'receipt', 'count', 'writeoff')) NOT VALID");
        $sources->up();
        $assertUp();

        // A trigger or a policy lost on the way is put back by a rerun
        DB::statement('DROP TRIGGER stock_counts_frozen ON stock_counts');
        DB::statement('DROP TRIGGER stock_thresholds_store_match ON stock_thresholds');
        DB::statement('DROP POLICY tenant ON stock_writeoffs');
        $tables->up();
        $assertUp();

        // Down and up again, in the order `migrate:rollback` runs them
        $sources->down();
        $tables->down();
        $this->assertSame([[], 0], [$triggers(), $policies()]);
        $this->assertStringNotContainsString("'count'", $check());
        foreach (['stock_thresholds', 'stock_counts', 'stock_count_lines', 'stock_writeoffs', 'stock_sweep_cursors'] as $table) {
            $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable($table), $table);
        }
        $this->assertNull(DB::scalar("SELECT to_regprocedure('stock_control_store_match()')"));
        $tables->up();
        $sources->up();
        $assertUp();

        // And what it made does refuse
        $this->seedControl();
        $this->assertControlRowsStayInTheirStore('schema owner');
    }
}
