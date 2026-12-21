<?php

namespace Tests\Feature\ClientErrors;

use App\Support\Partitions\PartitionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md A.3): client_error_reports is created partitioned by month of received_at,
 * with a DEFAULT partition; db:partitions:ensure keeps the next months attached and db:partitions:archive drops the
 * months past the retention (CLIENT_ERRORS_MONTHS, 2) without an archive copy. client_error_groups is a plain
 * platform table. DDL is transactional: whatever a test creates goes with it.
 */
class ClientErrorReportsPartitionTest extends TestCase
{
    // Does DDL itself (attach, detach, drop, the migrations' down/up): the schema owner when the roles are split
    use \Tests\Concerns\UsesOwnerConnection;
    use RefreshDatabase;

    private function months(): array
    {
        return array_column(array_filter(app(PartitionManager::class)->partitions('client_error_reports'), fn (array $p) => !$p['default']), 'name');
    }

    private function insertAt(string $receivedAt): int
    {
        return (int) DB::table('client_error_reports')->insertGetId(['received_at' => $receivedAt, 'group_id' => 1]);
    }

    public function test_the_table_is_partitioned_by_received_at_with_two_months_online_three_ahead_and_a_default(): void
    {
        $manager = app(PartitionManager::class);
        $this->assertTrue($manager->isPartitioned('client_error_reports'));
        $this->assertContains('client_error_reports_default', array_column($manager->partitions('client_error_reports'), 'name'));

        $current = PartitionManager::monthStart(now());
        $expected = [];
        for ($month = $current->subMonths(1); $month <= $current->addMonths(3); $month = $month->addMonth()) {
            $expected[] = PartitionManager::monthName('client_error_reports', $month);
        }
        $this->assertSame($expected, $this->months(), 'the retention window (2 months) back, 3 ahead; nothing from partitions.first_month');

        $this->assertSame('PRIMARY KEY (id, received_at)', DB::selectOne("SELECT pg_get_constraintdef(oid) AS d FROM pg_constraint WHERE conrelid = 'client_error_reports'::regclass AND contype = 'p'")->d);
        $this->assertSame('RANGE (received_at)', DB::selectOne("SELECT pg_get_partkeydef('client_error_reports'::regclass) AS d")->d);
        $indexes = collect(DB::select("SELECT indexdef FROM pg_indexes WHERE tablename = 'client_error_reports'"))->pluck('indexdef')->implode("\n");
        $this->assertStringContainsString('USING brin (received_at)', $indexes);
        $this->assertStringContainsString('USING btree (group_id, received_at)', $indexes);
        // No foreign key on a partitioned journal (M3 rule) and no row-level security (NOT_UNDER_RLS: MIXED)
        $this->assertSame(0, (int) DB::selectOne("SELECT count(*) AS n FROM pg_constraint WHERE conrelid = 'client_error_reports'::regclass AND contype = 'f'")->n);
        $this->assertFalse((bool) DB::selectOne("SELECT relrowsecurity AS r FROM pg_class WHERE oid = 'client_error_reports'::regclass")->r);
        $this->assertFalse((bool) DB::selectOne("SELECT relrowsecurity AS r FROM pg_class WHERE oid = 'client_error_groups'::regclass")->r);
        // A month ensure attaches gets the parent's indexes
        $month = PartitionManager::monthName('client_error_reports', $current);
        // (the BRIN on received_at, the group's samples, and the partial index of a person's samples)
        $this->assertSame(3, (int) DB::selectOne('SELECT count(*) AS n FROM pg_indexes WHERE tablename = ? AND indexdef NOT LIKE ?', [$month, '%_pkey%'])->n);
    }

    public function test_the_database_itself_refuses_an_oversized_stack_or_context(): void
    {
        $insert = fn (array $row) => DB::transaction(fn () => DB::table('client_error_reports')->insert(['group_id' => 1] + $row));

        // The context's backstop is 2 KB of jsonb text: twice what the scrubber lets through (fix B, B1)
        $insert(['stack' => str_repeat('x', 8192), 'context' => json_encode(['k' => str_repeat('x', 2000)])]);
        foreach ([['stack' => str_repeat('x', 8193)], ['context' => json_encode(['k' => str_repeat('x', 2100)])]] as $row) {
            try {
                $insert($row);
                $this->fail('an oversized value was stored');
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertSame('23514', $e->getCode());
            }
        }
        $this->assertSame(1, DB::table('client_error_reports')->count());
    }

    public function test_ensure_attaches_new_months_and_the_archive_drops_the_expired_ones_without_a_copy(): void
    {
        $kept = $this->insertAt(now()->format('Y-m-d H:i:s'));
        $oldMonth = PartitionManager::monthStart(now())->subMonths(1);
        $old = $this->insertAt($oldMonth->addDays(3)->format('Y-m-d H:i:s'));

        // One month on: ensure attaches the new month, the archive takes the months past the retention (2 months,
        // counting the current one): the month before last goes, last month (with $kept) stays
        $this->travelTo(PartitionManager::monthStart(now())->addMonths(1)->addDays(1)->setTime(22, 40));
        $this->artisan('db:partitions:ensure')->assertSuccessful();
        $this->assertContains(PartitionManager::monthName('client_error_reports', PartitionManager::monthStart(now())->addMonths(3)), $this->months());

        $this->artisan('db:partitions:archive')->assertSuccessful();

        $cutoff = PartitionManager::monthStart(now())->subMonths(1);
        foreach ($this->months() as $name) {
            $this->assertGreaterThanOrEqual($cutoff->format('Y_m'), substr($name, -7), "{$name} is within the retention");
        }
        $this->assertFalse(app(PartitionManager::class)->exists(PartitionManager::monthName('client_error_reports', $oldMonth)), 'dropped, not kept detached');
        $this->assertSame('dropped', DB::table('partition_archives')->where('partition_name', PartitionManager::monthName('client_error_reports', $oldMonth))->value('status'));
        $this->assertFalse(DB::table('client_error_reports')->where('id', $old)->exists());
        $this->assertSame(0, DB::table('partition_archives')->where('table_name', 'client_error_reports')->whereNotIn('status', ['dropped'])->count(), 'no archive copy is made of error samples');
        $this->assertTrue(DB::table('client_error_reports')->where('id', $kept)->exists(), 'the month inside the retention keeps its rows');

        $status = app(PartitionManager::class)->status();
        $row = collect($status['tables'])->firstWhere('table', 'client_error_reports');
        $this->assertEquals(['partitioned' => true, 'online_months' => 2, 'archive' => false, 'due_for_archive' => 0, 'default_rows' => 0], array_intersect_key($row, array_flip(['partitioned', 'online_months', 'archive', 'due_for_archive', 'default_rows'])));
        $this->assertSame([], array_values(array_filter($status['problems'], fn (array $p) => $p['table'] === 'client_error_reports')));
    }

    public function test_ensure_moves_a_row_out_of_default_into_its_month(): void
    {
        $this->travelTo(PartitionManager::monthStart(now())->addMonths(5)->addDays(2));
        $id = $this->insertAt(now()->format('Y-m-d H:i:s'));
        $this->assertSame('client_error_reports_default', DB::selectOne('SELECT tableoid::regclass::text AS p FROM client_error_reports WHERE id = ?', [$id])->p);

        $this->artisan('db:partitions:ensure')->assertSuccessful();
        $this->assertSame(PartitionManager::monthName('client_error_reports', PartitionManager::monthStart(now())), DB::selectOne('SELECT tableoid::regclass::text AS p FROM client_error_reports WHERE id = ?', [$id])->p);
    }

    #[\Tests\Concerns\AsSchemaOwner]
    public function test_the_migrations_go_down_and_up_again(): void
    {
        $reports = require database_path('migrations/2026_12_21_100120_create_client_error_reports_table.php');
        $groups = require database_path('migrations/2026_12_21_100110_create_client_error_groups_table.php');
        $manager = app(PartitionManager::class);

        $reports->down();
        $groups->down();
        $this->assertFalse($manager->exists('client_error_reports'));
        $this->assertFalse($manager->exists('client_error_reports_default'));
        $this->assertFalse($manager->exists(PartitionManager::monthName('client_error_reports', PartitionManager::monthStart(now()))));
        $this->assertFalse(Schema::hasTable('client_error_groups'));

        $groups->up();
        $groups->up();
        $reports->up();
        $this->assertTrue($manager->isPartitioned('client_error_reports'));
        $this->assertContains('client_error_reports_default', array_column($manager->partitions('client_error_reports'), 'name'));
        $this->assertSame(
            ['app', 'confirmed_at', 'fingerprint', 'first_seen_at', 'id', 'last_release', 'last_seen_at', 'message', 'resolved_at', 'resolved_by', 'status', 'total', 'type'],
            collect(Schema::getColumnListing('client_error_groups'))->sort()->values()->all(),
        );
        $this->assertSame(1, (int) DB::selectOne("SELECT count(*) AS n FROM pg_indexes WHERE tablename = 'client_error_groups' AND indexdef LIKE 'CREATE UNIQUE INDEX%(app, fingerprint)'")->n);
        $this->insertAt(now()->format('Y-m-d H:i:s'));
    }
}
