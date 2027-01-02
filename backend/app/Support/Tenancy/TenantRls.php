<?php

namespace App\Support\Tenancy;

use App\Domain\Realtime\RevisionPostgresConnection;
use App\Support\Database\OwnerConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M4 stage 3 (docs/scale/M4_DESIGN.md 4.3): row-level security for tenant requests.
 *
 * With TENANT_RLS on, every transaction of a tenant-bound request (TenantContext) runs as the database role
 * `rizqim_tenant` with the store in the setting `app.store_id` (RevisionPostgresConnection does the switch). On the
 * tables of TABLES the policy `tenant` then shows and accepts only that store's rows: a read of another store's row
 * returns nothing, an update or delete of it changes 0 rows, an insert for it fails (SQLSTATE 42501). Everything else
 * (console, queue workers, scheduler, webhooks, admin, marketplace, reads outside a transaction) runs as the login
 * role, which bypasses the policies.
 *
 * What the policy does NOT cover, by PostgreSQL's design:
 * - foreign-key actions. ON DELETE CASCADE / SET NULL run as the table's owner: deleting a row of a table that is not
 *   under the policy (a users row, a branch) deletes or changes the rows of these tables that reference it, in
 *   whichever store they are. The application must not hard-delete such a parent (OwnerEmployeeController::destroy);
 * - foreign-key checks. A row of the tenant's own store may reference another store's parent
 *   (order_bills.order_id, pos_refunds.payment_id, cash_movements.shift_id): the policy looks at store_id only. The
 *   row cannot be used to read the parent. payments is the exception: its trigger takes the store from the order
 *   (the payments_store_id trigger function, SECURITY DEFINER; no callable helper since 2026_12_09_100200), so "my
 *   store, your order" is refused;
 * - the children without a store_id of their own (order_items, order_bill_items, staff_pay_statement_lines,
 *   pos_tip_distribution_lines, ...): reached only through their parents, guarded by the application.
 */
final class TenantRls
{
    /**
     * The tables under the policy `tenant` (migration 2026_11_28_100000_enable_tenant_row_level_security): the money
     * and its journals, each with a NOT NULL store_id of its own. tests/Feature/Tenancy/TenantRlsInventoryTest.php
     * compares this list with the schema and holds the reason for every store table left out.
     */
    public const TABLES = [
        'orders', 'order_bills', 'payments', 'fiscal_receipts', 'pos_shifts', 'cash_movements', 'pos_refunds', 'pos_tips',
        'pos_qr_payments', 'customer_accounts', 'customer_account_entries', 'vouchers', 'voucher_entries',
        'booking_payments', 'banquet_payments', 'banquet_payment_entries', 'staff_pay_statements', 'store_transactions',
        'store_wallet_transactions', 'audit_logs',
        // Wave H (migration 2026_12_20_100000_create_owner_report_tables): the figures a nightly report was sent with
        'owner_report_runs',
        // Plan step 5 (migration 2026_12_23_100110_create_store_availability_events_table): the availability journal
        'store_availability_events',
        // T4 (migrations 2026_12_24_100000 .. 100050): the nightly customer rollups and the Mini App funnel counts of a
        // store. Written by queue and console only (the login role); a tenant request reads its own store's rows.
        // analytics_funnel_daily also holds the platform's rows with store_id 0, which no tenant matches
        'store_customer_stats', 'store_cohort_stats', 'analytics_funnel_daily', 'analytics_product_daily',
        // Wave F (migration 2026_12_26_100000_create_ofd_marketplace_tables): the send journal of RIZQIM's marketplace
        // receipts (one row per receipt and OFD number; holds the signed JSON, which may carry the buyer's phone)
        'ofd_marketplace_receipts',
        // Wave A1 (migration 2026_12_29_100300_create_order_item_costs_table): what a sold line cost. Written by the
        // reports queue and the console only (the login role); a tenant request reads its own store's rows
        'order_item_costs',
        // Wave A1, security review S3 (migration 2026_12_29_100400_put_ingredient_prices_under_the_tenant_policy):
        // what the store pays for its ingredients, the journal every cost is computed from. Written by the owner's
        // costing pages (a tenant request, its own store), read by them and by the sweeper (the login role). The
        // dictionary (ingredients) and the recipes (recipes, recipe_lines) stay store settings, not under the policy
        'ingredient_prices',
        // Wave A2 (migration 2026_12_30_100100_create_stock_ledger_tables): the stock ledger. What a store bought, for
        // how much, and what it holds. Written by the owner's stock-in pages (a tenant request, its own store) and by
        // the sweeper of the reports queue (the login role); read by the stock pages and the sweeper
        'stock_receipts', 'stock_movements', 'ingredient_stocks',
        // Wave A3 (migration 2026_12_31_100100_create_stock_control_tables): stock control beside the ledger: the low
        // lines, the stock counts with their lines, the write-off headers and the cooked-void cursor of the sweep.
        // Written by the owner's stock pages (a tenant request, its own store) and by the sweeper (the login role)
        'stock_thresholds', 'stock_counts', 'stock_count_lines', 'stock_writeoffs', 'stock_sweep_cursors',
        // Phase 7, wave K1 (migration 2027_01_10_100100_create_courier_wave_k1_tables): the courier app's shifts and
        // deliveries with their journal, declines, op registry, sync issues, the store's courier settings and the
        // Telegram messages that carried an order to a courier. Written by the courier and dispatch routes and by the
        // order moves (tenant requests, their own store) and by the offer-expiry and prune jobs (the login role)
        'courier_settings', 'courier_shifts', 'deliveries', 'delivery_events', 'delivery_declines', 'courier_ops',
        'courier_sync_issues', 'telegram_order_messages',
        // Phase 7, wave K2 (migration 2027_01_12_100100_create_courier_wave_k2_tables): what each courier owes the store, the
        // journal of it, the cash that changed hands, and what they earned. Written by the order moves, the courier-cash
        // pages and the till (tenant requests, their own store) and by the booking job (the login role)
        'courier_cash_accounts', 'courier_cash_entries', 'courier_cash_handovers', 'courier_earnings',
        // Phase 8, wave H0 (migration 2027_01_11_100100_create_order_alert_tables): the alarm of a new order, its rings,
        // reminders and SMS with the phones' receipts, and who gets it
        'order_alerts', 'order_alert_deliveries', 'order_alert_subscriptions',
        // Phase 8, wave H2 (migration 2027_01_13_100100_create_branch_pause_and_alert_setting_tables): a branch's pauses, and
        // its settings of the alarm's SMS with the numbers of people outside the store. Written by the partner app's routes
        // (tenant requests, their own store) and by branches:end-pauses and the prune (the login role)
        'branch_pauses', 'partner_alert_settings',
        // Row LG (migration 2027_01_15_171000_create_staff_departures_table): who left a store and as whom, for the pay of
        // what they had worked. Written when a job ends (the owner's request; an invite elsewhere or the console: the login
        // role), read by the pay statements and the tip pool
        'staff_departures',
        // The ways out of a refused receipt (migration 2027_01_16_100200): the contents a receipt had before, and the
        // receipts made on another device. Written by tenant requests of their own store, by a RIZQIM admin and by the
        // retry job and sweep (the login role)
        'fiscal_receipt_revisions', 'fiscal_manual_marks',
        // Delivery by the kilometre (migration 2027_01_18_100210): the versions of a branch's delivery prices. Written by the
        // owner's page (a tenant request, its own store); read by it, by checkout, the quote and the store cards (the login role)
        'branch_delivery_tariffs',
        // Entering a menu from photos (migration 2027_01_20_100100): the imports and their photos, with the dishes read off
        // them. Written by the panel (a tenant request, its own store), by the job that reads a photo and the daily sweep
        // (the login role)
        'menu_imports', 'menu_import_photos',
        // Entering a stock receipt from a photo (migration 2027_01_21_100100): the imports, their photos with what stands on
        // them, and what the names on suppliers' papers mean to the store. Written the same way
        'stock_imports', 'stock_import_photos', 'stock_paper_names',
        // The day explained (migration 2027_01_22_100100): when a dish was off sale. Written beside the stop-list by tenant
        // requests of their own store and by the expiry (the login role); read by the day story
        'stop_list_history',
    ];

    /**
     * Tables of the platform that name a store but are none of its business: where else a RIZQIM courier is (stage 2 of
     * docs/PHASE8_COURIERS_PLAN.md, 11.1), what they are paid. The tenant role has no right on them at all: a statement of a
     * store's request that names one fails (SQLSTATE 42501) instead of showing other stores' rows. Their migration revokes
     * what the default privileges gave, scripts/db-roles.sh does it again on every run (it holds the same names:
     * TenantRlsInventoryTest compares them), and setupProblems() asks. Read through asApp() by App\Domain\Fleet alone; those of
     * RIZQIM's field agents (docs/AGENTS.md), who bring restaurants and belong to none, by App\Domain\Agents alone.
     */
    public const PLATFORM_ONLY = [
        'fleet_couriers', 'fleet_shifts', 'fleet_assignments', 'fleet_ops',
        // Where they work, for how much, and what each earned
        'fleet_zones', 'fleet_tariffs', 'fleet_entries',
        // What they were paid
        'fleet_payout_lists', 'fleet_payouts', 'fleet_payout_entries',
        // RIZQIM's field agents and the places they bring
        'agents', 'agent_places', 'agent_place_events',
        // What those agents earn, by which contract, and what they were paid
        'agent_contracts', 'agent_pay_terms', 'agent_payout_lists', 'agent_payouts', 'agent_disputes', 'agent_entries',
    ];

    /** The policy's expression, as the migration writes it (setupProblems() compares what the catalog holds with it) */
    public const POLICY = "store_id = nullif(current_setting('app.store_id', true), '')::bigint";

    public static function enabled(): bool
    {
        return (bool) config('database.tenant_rls.enabled', false);
    }

    /**
     * Wave T5, reads mode (TENANT_RLS_READS, off by default; means nothing without TENANT_RLS): a select of a tenant
     * request outside a transaction that names one of TABLES runs under the policy too, in a short transaction of its
     * own (RevisionPostgresConnection::asTenantRead). Not to be switched on before its load run has passed
     * (docs/scale/M4_DESIGN.md 4.3 "As built", docs/OPERATIONS.md section 24).
     */
    public static function readsEnabled(): bool
    {
        return self::enabled() && (bool) config('database.tenant_rls.reads', false);
    }

    /** The role a tenant transaction switches to; null when the configured name is not a plain identifier */
    public static function role(): ?string
    {
        $role = (string) config('database.tenant_rls.role', 'rizqim_tenant');

        return preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $role) === 1 ? $role : null;
    }

    /** Cache key of the last refusal, kept for REFUSED_TTL seconds (read by the monitoring check `partitions`) */
    public const REFUSED = 'tenant_rls:refused';

    public const REFUSED_TTL = 3600;

    private static ?int $unavailableLoggedAt = null;

    /**
     * What is wrong with the database roles for row-level security right now, as this connection's login role sees it:
     * `login_bound` (whatever TENANT_RLS says) and, with TENANT_RLS on, `unavailable` and `unprotected`. Empty = nothing.
     *
     * Asked at start-up (`app:check-production` refuses to start: a wrong DB_TENANT_ROLE or a missing grant is met
     * there, not at the first sale) and every minute by the monitoring check `partitions`, which keeps a critical alert
     * open for as long as the state lasts. So the one way the protection is off while TENANT_RLS says on (the
     * connection's fail-open path: the role was lost while the application runs) cannot stay unseen.
     *
     * - login_bound: the policies bind the login role itself (no BYPASSRLS, not the tables' owner): outside tenant
     *   transactions every queue worker, webhook and report would see no row of the money tables.
     * - unavailable: the tenant role's name is not a plain identifier, the role does not exist, is not bound by the
     *   policies (superuser, BYPASSRLS, the tables' owner or its member), cannot be taken by the login role, or lacks
     *   a privilege the login role has (a statement that works as the application would fail with "permission
     *   denied" inside a tenant transaction).
     * - unprotected: a table of TABLES whose row-level security is off or whose policy is not the agreed one
     *   (unprotectedTables()).
     * - platform_open, only with FLEET_ENABLED: the tenant role has a right on a table of PLATFORM_ONLY.
     *
     * @return array<string, string> Uzbek texts for the operator
     *
     * @throws Throwable when the database cannot be asked
     */
    public static function setupProblems(): array
    {
        // The owner's connection never takes the tenant role (RevisionPostgresConnection) and owns the tables: nothing
        // to ask of it. The question is about the application's login role
        if (DB::connection()->getName() === OwnerConnection::NAME) {
            return [];
        }

        $problems = [];
        $bound = DB::select(
            "SELECT c.relname AS name FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
              WHERE n.nspname = current_schema() AND c.relkind IN ('r', 'p') AND c.relrowsecurity AND row_security_active(c.oid)
              ORDER BY c.relname",
        );
        if ($bound !== []) {
            $problems['login_bound'] = 'Ilova roli ' . DB::scalar('SELECT current_user') . " ga qator darajasidagi himoya (RLS) ta'sir qiladi (" . count($bound) . ' ta jadval: ' . self::names($bound)
                . "): navbat, vebhuk va hisobotlar bu jadvallarda hech narsa ko'rmaydi. Rolga BYPASSRLS bering: docker compose run --rm db-roles (docs/OPERATIONS.md, 24-bo'lim)";
        }
        if (!self::enabled()) {
            return $problems;
        }

        $fix = "Rollarni yangilang: docker compose run --rm db-roles, yoki himoyani o'chiring: TENANT_RLS=0 (docs/OPERATIONS.md, 24-bo'lim)";
        $role = self::role();
        if ($role === null) {
            $problems['unavailable'] = "TENANT_RLS=1, lekin DB_TENANT_ROLE noto'g'ri: rol nomi faqat kichik lotin harf, raqam va '_' dan iborat bo'lsin (standart: rizqim_tenant)";

            return $problems;
        }
        $row = DB::selectOne(
            "SELECT pg_has_role(current_user, r.oid, 'MEMBER') AS member,
                    r.rolsuper OR r.rolbypassrls OR COALESCE((SELECT bool_or(pg_has_role(r.oid, c.relowner, 'USAGE')) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                        WHERE n.nspname = current_schema() AND c.relkind IN ('r', 'p')), false) AS free
               FROM pg_roles r WHERE r.rolname = ?",
            [$role],
        );
        if ($row === null) {
            $problems['unavailable'] = "TENANT_RLS=1, lekin bazada {$role} roli yo'q: do'kon tranzaksiyalari himoyasiz ishlaydi. {$fix}";
        } elseif ($row->free) {
            $problems['unavailable'] = "TENANT_RLS=1, lekin {$role} roli himoyani chetlab o'tadi (superuser, BYPASSRLS yoki jadvallar egasi / uning a'zosi): do'kon tranzaksiyalari himoyasiz ishlaydi. {$fix}";
        } elseif (!$row->member || !self::canTake($role)) {
            $problems['unavailable'] = "TENANT_RLS=1, lekin ilova {$role} roliga o'ta olmaydi (SET ROLE): do'kon tranzaksiyalari himoyasiz ishlaydi. {$fix}";
        } elseif (($missing = self::missingGrants($role)) !== []) {
            $problems['unavailable'] = "TENANT_RLS=1, lekin {$role} rolida ilova rolidagi huquqlar yetishmaydi (" . count($missing) . ' ta obyekt: ' . self::names($missing)
                . "): do'kon so'rovlari «permission denied» xatosi bilan yiqiladi. {$fix}";
        }

        if (($open = self::unprotectedTables()) !== []) {
            $problems['unprotected'] = 'TENANT_RLS=1, lekin ' . count($open) . ' ta jadval himoyasiz (' . self::names($open) . "): unda qator darajasidagi himoya o'chirilgan yoki `tenant` siyosati "
                . "kelishilgan ko'rinishda emas (yo'q, o'zgartirilgan yoki yonida boshqa siyosat bor). Do'kon tranzaksiyasi bu jadvalda boshqa do'konlarning qatorlarini ko'radi va o'zgartira oladi. "
                . "Siyosatni tiklang (3-bosqich migratsiyasi hali yurmagan bo'lsa: avval TENANT_RLS'siz ishga tushiring) yoki himoyani o'chiring: TENANT_RLS=0 (docs/OPERATIONS.md, 24-bo'lim)";
        }

        $fleet = (bool) config('fleet.enabled', false);
        if (($fleet || (bool) config('agents.enabled', false)) && ($open = self::openPlatformTables($role)) !== []) {
            $problems['platform_open'] = ($fleet
                ? "FLEET_ENABLED=1, lekin {$role} roli RIZQIM kuryerlari jadvallarini o'qiy oladi (" . self::names($open) . "): restoran tranzaksiyasi kuryerning boshqa restoranlardagi ishini ko'rishi mumkin. "
                : "AGENTS_ENABLED=1, lekin {$role} roli RIZQIM agentlari jadvallarini o'qiy oladi (" . self::names($open) . "): restoran tranzaksiyasi boshqa restoranlarning ma'lumotini ko'rishi mumkin. ") . $fix;
        }

        return $problems;
    }

    /**
     * Tables of PLATFORM_ONLY on which the tenant role has a right after all.
     *
     * @return list<object{name: string}>
     */
    private static function openPlatformTables(string $role): array
    {
        return DB::select(
            "SELECT t.name FROM unnest(?::text[]) AS t(name) JOIN pg_class c ON c.oid = to_regclass(format('%I.%I', current_schema(), t.name))
              WHERE EXISTS (SELECT 1 FROM pg_roles r WHERE r.rolname = ?) AND has_table_privilege(?, c.oid, 'SELECT, INSERT, UPDATE, DELETE, TRUNCATE')
              ORDER BY t.name",
            ['{' . implode(',', self::PLATFORM_ONLY) . '}', $role, $role],
        );
    }

    /**
     * Tables of TABLES that exist and are not protected as agreed: row-level security off, or anything but exactly one
     * policy: `tenant`, permissive, for every command and every role, no separate check, with the expression of
     * POLICY. The roles can be right and the protection gone all the same: a second permissive policy `USING (true)`,
     * or the policy rewritten, opens the table to every tenant transaction without any error anywhere. The expression
     * is compared without blanks, parentheses and `::text` casts, which is all that differs between what was written
     * and what PostgreSQL 16 and 17 print. Partitions are not asked: a statement through the parent is bound by the
     * parent's policy alone, and nothing names a partition (TenantRlsStatementShapesTest).
     *
     * @return list<object{name: string}>
     */
    private static function unprotectedTables(): array
    {
        $plain = "regexp_replace(lower(%s), '\\s|\\(|\\)|::text', '', 'g')";

        return DB::select(
            "SELECT t.name FROM unnest(?::text[]) AS t(name)
               JOIN pg_class c ON c.oid = to_regclass(format('%I.%I', current_schema(), t.name))
              WHERE NOT c.relrowsecurity
                 OR (SELECT count(*) FROM pg_policy p WHERE p.polrelid = c.oid) <> 1
                 OR NOT EXISTS (SELECT 1 FROM pg_policy p WHERE p.polrelid = c.oid AND p.polname = 'tenant' AND p.polpermissive AND p.polcmd = '*'
                        AND p.polroles = '{0}' AND p.polwithcheck IS NULL AND " . sprintf($plain, 'pg_get_expr(p.polqual, p.polrelid)') . ' = ' . sprintf($plain, '?::text') . ')
              ORDER BY t.name',
            ['{' . implode(',', self::TABLES) . '}', self::POLICY],
        );
    }

    /**
     * SET LOCAL ROLE in a transaction of its own, as a tenant request does it (PostgreSQL 16+: a membership may forbid
     * SET while it exists).
     */
    private static function canTake(string $role): bool
    {
        DB::beginTransaction();
        try {
            DB::statement("SET LOCAL ROLE \"{$role}\"");

            return true;
        } catch (Throwable) {
            return false;
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Tables, views, sequences and functions of the schema (partitions left out: never named by a statement) that the
     * login role may use and the tenant role may not, and the schema itself. Not those of PLATFORM_ONLY: there it must not.
     *
     * @return list<object{name: string}>
     */
    private static function missingGrants(string $role): array
    {
        return DB::select(
            "SELECT c.relname::text AS name FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
              WHERE n.nspname = current_schema() AND NOT c.relispartition AND NOT c.relname = ANY (?::text[]) AND (
                    (c.relkind IN ('r', 'p', 'v', 'm') AND EXISTS (SELECT 1 FROM unnest(ARRAY['SELECT', 'INSERT', 'UPDATE', 'DELETE']) p
                        WHERE has_table_privilege(current_user, c.oid, p) AND NOT has_table_privilege(?, c.oid, p)))
                 OR (c.relkind = 'S' AND has_sequence_privilege(current_user, c.oid, 'USAGE') AND NOT has_sequence_privilege(?, c.oid, 'USAGE')))
             UNION ALL
             SELECT p.oid::regprocedure::text FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
              WHERE n.nspname = current_schema() AND has_function_privilege(current_user, p.oid, 'EXECUTE') AND NOT has_function_privilege(?, p.oid, 'EXECUTE')
             UNION ALL
             SELECT 'schema ' || current_schema() WHERE NOT has_schema_privilege(?, current_schema(), 'USAGE')
             ORDER BY 1",
            ['{' . implode(',', [...self::PLATFORM_ONLY, ...array_map(fn (string $table) => $table . '_id_seq', self::PLATFORM_ONLY)]) . '}', $role, $role, $role, $role],
        );
    }

    /**
     * @param  list<object>  $rows
     */
    private static function names(array $rows): string
    {
        return implode(', ', array_slice(array_map(fn (object $row) => (string) $row->name, $rows), 0, 5)) . (count($rows) > 5 ? ', ...' : '');
    }

    /**
     * PostgreSQL refused a statement of a tenant transaction (SQLSTATE 42501: a row of another store on a table under
     * the policy, or a table the tenant role may not write). The till gets the usual server error; here the refusal
     * becomes visible at once: a critical log line (table, route, store: no row data) and a marker the monitoring
     * check turns into an alert within its minute. Never throws.
     */
    public static function refused(Throwable $e, ?int $storeId): void
    {
        try {
            preg_match('/for (?:table|relation|sequence|function|schema) "?([\w.]+)/', $e->getMessage(), $match);
            $context = ['table' => $match[1] ?? null, 'store_id' => $storeId, 'route' => self::route()];
            Log::critical('tenant_rls: PostgreSQL refused a write (row-level security)', $context);
            $count = (int) (Cache::get(self::REFUSED)['count'] ?? 0) + 1;
            Cache::put(self::REFUSED, $context + ['count' => $count, 'at' => now()->toIso8601String()], self::REFUSED_TTL);
        } catch (Throwable) {
            // Reporting must not turn one failure into another (a cache kept in the database cannot be written while
            // the failed statement's transaction is still open: the log line is then all there is)
        }
    }

    /**
     * TENANT_RLS is on but the tenant role could not be taken: the request went on as the login role, WITHOUT
     * row-level security. Said in the log by a request that met it (at most once a minute per process); the alert
     * does not depend on this line: the monitoring check asks the database itself every minute (setupProblems()).
     * $refused: a closed request (TenantContext::closed()), which did not go on. Never throws.
     */
    public static function unavailable(Throwable $e, ?int $storeId, bool $refused = false): void
    {
        // One line a minute per process, not one per request (a role lost at lunch would write thousands). No cache:
        // nothing here may fail the request. A clock set back (tests) counts as a minute gone
        $now = now()->getTimestamp();
        if (self::$unavailableLoggedAt !== null && $now >= self::$unavailableLoggedAt && $now - self::$unavailableLoggedAt < 60) {
            return;
        }
        self::$unavailableLoggedAt = $now;

        try {
            Log::critical('tenant_rls: cannot switch to the tenant role, this request ' . ($refused ? 'was refused' : 'runs WITHOUT row-level security') . ' (run db-roles, then app:check-production)', [
                'role' => (string) config('database.tenant_rls.role'),
                'store_id' => $storeId,
                'route' => self::route(),
                'error' => mb_substr((string) preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200),
            ]);
        } catch (Throwable) {
            // as above
        }
    }

    private static function route(): ?string
    {
        $route = request()->route();

        return $route instanceof \Illuminate\Routing\Route ? request()->method() . ' ' . $route->uri() : null;
    }

    /**
     * Runs $callback as the application's login role, also inside a tenant transaction: the ONE way for a statement
     * that must read or write a row of another store or of the platform on a table of TABLES. Under the tenant role
     * such a read finds nothing and such a write does nothing or fails, whatever the Eloquent scope says.
     *
     * The uses (TenantRlsInventoryTest lists them: a new one is a decision, not a habit): the referral's "does the
     * customer's bonus stand at any store, and how many has the referrer this month" (LedgerService::grantReferralReward) an audit line for no store
     * (AuditLog::performInsert) and a row of the availability journal (AvailabilityJournal::record: it must never fail the save it records), and "is this short code taken by an order of
     * any store" (Order::shortCodeTaken: the unique index spans every store), and whether a person's own other accounts
     * hear their stores' alarm (LinkedPhones::hearing), and the tables of PLATFORM_ONLY (App\Domain\Fleet). Every use carries a comment saying which rows it needs and why that is safe. Keep the
     * callback to the statements that need it and load their results inside it (a lazy cursor read later runs as the tenant role
     * again). Outside a tenant transaction, and with TENANT_RLS off, it only calls $callback (in reads mode a select
     * inside it is then not wrapped: it runs as the login role, as before). A transaction opened
     * inside it runs as the login role as a whole. Nested calls are fine.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function asApp(callable $callback): mixed
    {
        $connection = DB::connection();
        if (!$connection instanceof RevisionPostgresConnection) {
            return $callback();
        }

        $connection->suspendTenantRole();
        try {
            return $callback();
        } finally {
            $connection->resumeTenantRole();
        }
    }
}
