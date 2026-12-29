<?php

namespace Tests\Support;

use App\Support\Database\OwnerConnection;
use App\Support\Tenancy\TenantRls;
use Illuminate\Support\Facades\DB;

/**
 * Wave T5: the cleanup of tests that COMMIT their fixtures (the pcntl concurrency tests: no wrapping transaction to
 * roll back). Since 2026_12_25_100000_restrict_foreign_keys_into_tenant_tables no row of a table under the tenant
 * policy goes away with its store, order or user (every such key is ON DELETE NO ACTION), so a store can only be
 * removed after its journals, child tables first. No application code does this: a store is only ever soft-deleted.
 */
trait PurgesStores
{
    /**
     * Removes the stores for good: their rows in every table of TenantRls::TABLES (children before the tables they
     * reference; audit lines, the stock ledger, the couriers' cash and closed stock counts with their guarding trigger off for that moment), the money records of their orders,
     * the stores (what is left goes with them by its own ON DELETE CASCADE) and then the users: the stores' staff and
     * $userIds (customers, referrers), with the audit lines that name them and no store.
     *
     * @param  array<int, int|string|null>  $storeIds
     * @param  array<int, int|string|null>  $userIds
     */
    protected function purgeStores(array $storeIds, array $userIds = []): void
    {
        [$storeIds, $userIds] = $this->purgeStoreJournals($storeIds, $userIds);

        DB::table('stores')->whereIn('id', $storeIds)->delete();
        DB::table('users')->whereIn('id', $userIds)->delete();
    }

    /**
     * The first half of purgeStores() alone, for a test that removes rows of its own between the two (events or
     * bookings that the journals reference): the stores' rows under the policy, the money records of their orders and
     * the stores' audit lines and the users' lines without a store. Returns the store ids and the user ids (with the stores' staff).
     *
     * @param  array<int, int|string|null>  $storeIds
     * @param  array<int, int|string|null>  $userIds
     * @return array{list<int>, list<int>}
     */
    protected function purgeStoreJournals(array $storeIds, array $userIds = []): array
    {
        $storeIds = array_values(array_unique(array_map('intval', array_filter($storeIds))));
        $userIds = array_map('intval', array_filter($userIds));
        $userIds = array_values(array_unique(array_merge($userIds, DB::table('users')->whereIn('store_id', $storeIds)->pluck('id')->map(fn ($id) => (int) $id)->all())));

        $orders = fn () => DB::table('orders')->whereIn('store_id', $storeIds)->select('id');
        // Not under the policy, and they do not go with the order either (the same migration)
        foreach (['order_ledger_reversals', 'order_refund_requests', 'banquet_settlements'] as $table) {
            DB::table($table)->whereIn('order_id', $orders())->delete();
        }

        foreach ($this->tenantTablesChildrenFirst() as $table) {
            if ($table === 'audit_logs') {
                $this->purgeAsOwner('ALTER TABLE audit_logs DISABLE TRIGGER audit_logs_append_only');
                try {
                    // The stores' lines, and the users' lines that name no store; a line of ANOTHER store that names
                    // one of the users is not this purge's to remove (the user's delete below is then refused)
                    DB::table('audit_logs')->whereIn('store_id', $storeIds)
                        ->orWhere(fn ($lines) => $lines->whereNull('store_id')->whereIn('user_id', $userIds))->delete();
                } finally {
                    $this->purgeAsOwner('ALTER TABLE audit_logs ENABLE TRIGGER audit_logs_append_only');
                }

                continue;
            }
            // Phase 7, K2: what was written on a courier's account stays (migration 2027_01_12_100100)
            if (in_array($table, ['courier_cash_entries', 'courier_cash_handovers'], true)) {
                $this->purgeAsOwner("ALTER TABLE {$table} DISABLE TRIGGER USER");
                try {
                    DB::table($table)->whereIn('store_id', $storeIds)->delete();
                } finally {
                    $this->purgeAsOwner("ALTER TABLE {$table} ENABLE TRIGGER USER");
                }

                continue;
            }
            // Wave A2: the stock ledger is append-only too. Wave A3: a posted or cancelled stock count and its lines
            // never change either (migration 2026_12_31_100100)
            $guard = ['stock_movements' => 'stock_movements_append_only', 'stock_counts' => 'stock_counts_frozen', 'stock_count_lines' => 'stock_count_lines_frozen'][$table] ?? null;
            if ($guard !== null) {
                $this->purgeAsOwner("ALTER TABLE {$table} DISABLE TRIGGER {$guard}");
                try {
                    DB::table($table)->whereIn('store_id', $storeIds)->delete();
                } finally {
                    $this->purgeAsOwner("ALTER TABLE {$table} ENABLE TRIGGER {$guard}");
                }

                continue;
            }
            DB::table($table)->whereIn('store_id', $storeIds)->delete();
        }

        return [$storeIds, $userIds];
    }

    /**
     * TenantRls::TABLES ordered so that a table comes before every table it references (read from the catalog: a new
     * table or key needs no change here). A key of a table to itself is no obstacle: NO ACTION is checked when the
     * statement ends, and one statement removes all of a store's rows.
     *
     * @return list<string>
     */
    private function tenantTablesChildrenFirst(): array
    {
        $references = array_fill_keys(TenantRls::TABLES, []);
        $rows = DB::select(
            "SELECT DISTINCT c.conrelid::regclass::text AS child, c.confrelid::regclass::text AS parent
               FROM pg_constraint c WHERE c.contype = 'f' AND c.conparentid = 0 AND c.conrelid <> c.confrelid",
        );
        foreach ($rows as $row) {
            if (isset($references[$row->child], $references[$row->parent])) {
                $references[$row->parent][] = $row->child; // parent waits for its children
            }
        }

        $ordered = [];
        while ($references !== []) {
            $free = array_keys(array_filter($references, fn (array $children) => array_diff($children, $ordered) === []));
            if ($free === []) {
                throw new \RuntimeException('Tables under the tenant policy reference each other in a circle: ' . implode(', ', array_keys($references)));
            }
            foreach ($free as $table) {
                $ordered[] = $table;
                unset($references[$table]);
            }
        }

        return $ordered;
    }

    /** One DDL statement on the owner's own session when the roles are split (as AuditLogCleanup::asSchemaOwner). */
    private function purgeAsOwner(string $sql): void
    {
        if (OwnerConnection::prepare() && DB::getDefaultConnection() !== OwnerConnection::NAME) {
            DB::connection(OwnerConnection::NAME)->unprepared($sql);
            DB::disconnect(OwnerConnection::NAME);

            return;
        }
        DB::unprepared($sql);
    }
}
