<?php

namespace Tests\Feature\Tenancy;

use App\Support\Partitions\PartitionManager;
use App\Support\Tenancy\TenantRls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * M4 stage 3 (docs/scale/M4_DESIGN.md 4.3), from the migrated schema: every table with a `store_id` column is under
 * the policy `tenant` (TenantRls::TABLES) or listed here with the reason it is not; the policy is on exactly the listed
 * tables, in exactly the agreed shape. A table added later with a store_id fails here until somebody decides.
 */
class TenantRlsInventoryTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC = 'marketplace-public: customers read it across stores, and a policy cannot hide columns (design 4.3)';

    private const CONFIG = "a store's settings and reference rows, no money: the application guard, the store scope (stage 2) and the cross-tenant route suite (stage 1)";

    private const WORK = 'working rows of the hall, kitchen, bookings, queue and staff, no money: the application guard, the store scope and the route suite';

    private const PLATFORM = "RIZQIM's own rows about a store (billing, CRM, status history), written by admin, console and webhooks, which never take the tenant role";

    private const REGISTRY = 'looked up across stores on purpose (uniqueness over all stores is what it is for)';

    private const LATER = "a money journal outside the design's list of high-value tables (4.3): the application guard, the store scope and the route suite; a candidate once stage 3 has run in production";

    private const MIXED = 'store_id NULL is a platform or customer row that every store may meet: no store policy fits (design 4.3)';

    /** Tables with a `store_id` column that are not under the policy, each with its reason. */
    public const NOT_UNDER_RLS = [
        // NOT NULL store_id
        'auto_guest_items' => self::CONFIG,
        'bank_terminal_reports' => self::LATER,
        'banquet_cancellations' => self::LATER,
        'banquet_events' => self::WORK,
        'banquet_extras' => self::CONFIG,
        'banquet_hall_rates' => self::CONFIG,
        'banquet_ops_settings' => self::CONFIG,
        'banquet_packages' => self::CONFIG,
        'banquet_payment_settings' => self::CONFIG,
        'banquet_settings' => self::CONFIG,
        'banquet_settlements' => self::LATER,
        'bookings' => self::WORK,
        'branch_booking_rules' => self::CONFIG,
        'branch_brands' => self::PUBLIC,
        'branch_label_settings' => self::CONFIG,
        'branch_lan_settings' => self::CONFIG,
        'branch_packaging_rules' => self::CONFIG,
        'branch_takeaway_settings' => self::CONFIG,
        'branch_terminal_setups' => self::CONFIG,
        'branches' => self::PUBLIC,
        'brand_channels' => self::CONFIG,
        'brands' => self::PUBLIC,
        'channel_commissions' => self::CONFIG,
        'channel_prices' => self::CONFIG,
        'combos' => self::PUBLIC,
        'customer_account_members' => self::CONFIG,
        'daily_menus' => self::PUBLIC,
        'daily_sets' => self::PUBLIC,
        'delivery_zones' => self::PUBLIC,
        'device_pairing_codes' => self::REGISTRY,
        'dining_tables' => self::CONFIG,
        'finance_adjustments' => self::PLATFORM,
        'fiscal_receipt_keys' => self::REGISTRY,
        // RIZQIM's couriers (TenantRls::PLATFORM_ONLY): the tenant role has no right on them at all
        'fleet_assignments' => self::PLATFORM,
        'fleet_ops' => self::PLATFORM,
        'halls' => self::CONFIG,
        // Wave A1: the price journal of the ingredients (so'm per unit, a setting the owner types; no money movement)
        'ingredients' => self::CONFIG,
        'integration_connections' => self::CONFIG,
        'kitchen_station_routes' => self::CONFIG,
        'kitchen_stations' => self::CONFIG,
        'menu_batch_plans' => self::CONFIG,
        'menu_batch_writeoffs' => self::WORK,
        'menu_batches' => self::PUBLIC,
        'menu_price_history' => self::CONFIG,
        'modifier_groups' => self::PUBLIC,
        'order_ledger_reversals' => self::LATER,
        'order_refund_requests' => self::LATER,
        // Wave H: when and to whom the nightly report goes (no amount in it); the figures a report was sent with are in
        // owner_report_runs, which is under the policy
        'owner_report_settings' => self::CONFIG,
        'payout_requests' => self::LATER,
        'pos_approvals' => self::WORK,
        'pos_bill_print_requests' => self::WORK,
        'pos_kitchen_ticket_requests' => self::WORK,
        'pos_qr_refund_attempts' => self::LATER,
        'pos_qr_settings' => self::CONFIG,
        'pos_queue_blocks' => self::WORK,
        'pos_sync_operations' => self::REGISTRY,
        'pos_tip_distributions' => self::LATER,
        'pos_tip_settings' => self::CONFIG,
        'pos_waitlist_entries' => self::WORK,
        'printers' => self::CONFIG,
        'products' => self::PUBLIC,
        // Wave A1: the lines of a recipe version (ingredient, quantity, loss %)
        'recipe_lines' => self::CONFIG,
        // Wave A1: recipe versions of the store's dishes
        'recipes' => self::CONFIG,
        'role_permission_overrides' => self::CONFIG,
        'room_tariff_calendars' => self::CONFIG,
        'room_tariffs' => self::CONFIG,
        'service_fee_settings' => self::CONFIG,
        'staff_pay_rules' => self::CONFIG,
        'staff_pay_settings' => self::CONFIG,
        'staff_work_sessions' => self::WORK,
        'stop_list_entries' => self::PUBLIC,
        'store_crm_profiles' => self::PLATFORM,
        'store_health_scores' => self::PLATFORM,
        'store_ratings' => self::PUBLIC,
        'store_status_logs' => self::PLATFORM,
        'store_subscriptions' => self::PLATFORM,
        'store_topup_requests' => self::LATER,
        'subscription_dunning_events' => self::PLATFORM,
        'subscription_invoices' => self::PLATFORM,
        // nullable store_id
        'alerts' => self::PLATFORM,
        // Wave P step 2 (docs/ANALYTICS_PLAN.md A.2): raw Mini App events of customers, written by the unbound ingestion
        // endpoint and read only by the aggregation jobs; a store sees its funnel through the RLS daily tables
        'analytics_events' => self::MIXED,
        // T3 step 4 (agent B1): store_id NULL = RIZQIM's own campaign; the owner API filters by store_id itself
        'campaigns' => self::MIXED,
        // Written by the sign-in and the bot webhook (no tenant role); store_id = the store whose link brought the customer
        'user_attributions' => self::PLATFORM,
        'pending_attributions' => self::PLATFORM,
        // Wave P step 6 (docs/ANALYTICS_PLAN.md A.2): scrubbed samples of the apps' error reports, store_id only says which
        // store's app sent one (null on a sign-in page or for the control centre); written by the unbound report
        // endpoints and read only by the RIZQIM team's Monitoring, never by a store
        'client_error_reports' => self::MIXED,
        'devices' => self::MIXED,
        'promo_codes' => self::MIXED,
        'promos' => self::MIXED,
        'store_applications' => self::PLATFORM,
        'store_notes' => self::PLATFORM,
        'store_tasks' => self::PLATFORM,
        'users' => self::MIXED,
    ];

    /** Under the policy although store_id is nullable: a NULL row (a platform-level entry) is simply no store's row. */
    private const NULLABLE_UNDER_RLS = ['audit_logs'];

    public const POLICY = "(store_id = (NULLIF(current_setting('app.store_id'::text, true), ''::text))::bigint)";

    /**
     * Tables (partitioned parents included, partitions not) with a store_id column => NOT NULL
     *
     * @return array<string, bool>
     */
    private function storeTables(): array
    {
        $rows = DB::select("SELECT c.relname AS name, a.attnotnull AS required FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            JOIN pg_attribute a ON a.attrelid = c.oid AND a.attname = 'store_id' AND NOT a.attisdropped
            WHERE n.nspname = current_schema() AND c.relkind IN ('r', 'p') AND NOT c.relispartition ORDER BY c.relname");

        return array_column(array_map(fn (object $row) => [$row->name, (bool) $row->required], $rows), 1, 0);
    }

    public function test_every_table_with_a_store_is_under_the_policy_or_listed_with_its_reason(): void
    {
        $tables = $this->storeTables();
        $this->assertGreaterThan(80, count($tables), 'the schema query found the store tables');

        $problems = [];
        foreach ($tables as $table => $required) {
            $under = in_array($table, TenantRls::TABLES, true);
            $listed = isset(self::NOT_UNDER_RLS[$table]);
            if ($under === $listed) {
                $problems[] = $under
                    ? "{$table} is in TenantRls::TABLES and in NOT_UNDER_RLS: one of them"
                    : "{$table} has a store_id: put it under the policy (TenantRls::TABLES and a migration) or into NOT_UNDER_RLS with the reason";
            }
            if ($under && !$required && !in_array($table, self::NULLABLE_UNDER_RLS, true)) {
                $problems[] = "{$table} is under the policy with a nullable store_id: its NULL rows are invisible inside every tenant transaction";
            }
        }
        foreach (array_merge(TenantRls::TABLES, array_keys(self::NOT_UNDER_RLS)) as $table) {
            if (!isset($tables[$table])) {
                $problems[] = "{$table} is listed but the schema has no such table with a store_id";
            }
        }

        $this->assertSame([], $problems);
    }

    public function test_the_policy_is_on_exactly_the_listed_tables_in_the_agreed_shape(): void
    {
        $this->assertPolicies();
    }

    /**
     * The journals are rebuilt as new tables when they are converted to partitions or back (the M3 migration's up() and
     * down(), PartitionConverter): the table that replaces one keeps its row-level security, like its triggers.
     */
    #[\Tests\Concerns\AsSchemaOwner]
    public function test_a_journal_rebuilt_by_the_partition_conversion_keeps_its_policy(): void
    {
        $manager = app(PartitionManager::class);
        $conversion = require database_path('migrations/2026_11_25_100000_partition_journals.php');
        // As PartitionMigrationTest: the fiscal keys migration goes first (its trigger needs the partitioned table)
        $keys = require database_path('migrations/2026_11_25_100300_create_fiscal_receipt_keys_table.php');

        $keys->down();
        $conversion->down();
        $this->assertSame(['r', 'r'], [$manager->relkind('audit_logs'), $manager->relkind('fiscal_receipts')]);
        $this->assertPolicies();

        $conversion->up();
        $keys->up();
        $this->assertTrue($manager->isPartitioned('audit_logs') && $manager->isPartitioned('fiscal_receipts'));
        $this->assertPolicies();
    }

    /**
     * Everything in app/ and routes/ that can take a statement of a tenant request out of the policy, by file. A new
     * one fails this test until somebody has decided that it is right (and has said why in a comment next to it).
     * Counted outside comments, in every spelling: a call, `?->`, a callable (`[TenantRls::class, 'asApp']`,
     * `TenantRls::asApp(...)`), a role statement written by hand, the schema owner's connection.
     */
    public function test_every_way_around_the_policy_is_listed(): void
    {
        $expected = [
            // TenantRls::asApp(): a statement that must reach another store's or a platform row
            'asApp' => [
                // Phase 9 (account deletion): a customer has rows at every store, and the daily job and the customer's
                // own request must see them all whoever calls
                'app/Domain/Account/Deletion/AccountDeletion.php' => 5, // "has this customer an unfinished order", "an order that owes them money", "an undecided refund request", "which stores were told of a former courier's cash", at any store
                'app/Domain/Account/Deletion/AccountEraser.php' => 4, // the erasure (two passes) clears the customer's rows at every store; "did this row ever work at a store" (indexed, unindexed)
                'app/Domain/Account/Deletion/ErasedAccountMarkers.php' => 3, // the customer's no-show pickups and promo uses at every store; clear-marker reads the account's keshbek movements at every store
                // RIZQIM's field agents: their tables are the platform's own (TenantRls::PLATFORM_ONLY). Every one of their questions
                // passes this one door, Agents::rows(), which only app/Domain/Agents may use (the next test)
                'app/Domain/Agents/Agents.php' => 1,
                'app/Domain/Ai/PhotoLine.php' => 1, // whether the one line of photos moves: the newest start of any store, the moment alone
                // Phase 7, K2: what is open between a former courier and every store, asked when their account is to be deleted
                'app/Domain/Courier/Staff/OpenCash.php' => 1,
                // Stage 2 of docs/PHASE8_COURIERS_PLAN.md (5.4): "is a RIZQIM courier near another store's customer": a yes or no
                'app/Domain/Courier/Tracking/OrderTracking.php' => 1,
                // The tables of the platform the tenant role has no right on (TenantRls::PLATFORM_ONLY). Each question names one
                // courier, or one delivery; of a store only its id is among them
                'app/Domain/Fleet/Fleet.php' => 2, // whether food is with a courier, or may be (yes or no): they finish it when all is switched off, or they were blocked
                'app/Domain/Fleet/FleetAssignments.php' => 4, // whose delivery it is and of which store; what keeps the courier busy
                'app/Domain/Fleet/FleetCouriers.php' => 4, // the courier's own row: signing up, state, may they work, approve and block
                'app/Domain/Fleet/FleetDeliveries.php' => 2, // the courier's own list and history: which deliveries, of which stores
                'app/Domain/Fleet/FleetEarnings.php' => 2, // what the courier earned: booked with the order's own ledger, and read back by them
                'app/Domain/Fleet/FleetMirror.php' => 1, // the row of the delivery that is being saved
                'app/Domain/Fleet/FleetShifts.php' => 10, // the courier's own shift; "is this person on shift at a store" (yes or no); who has waited longest in a zone
                'app/Domain/Fleet/FleetZones.php' => 5, // the zones and prices, no store's data
                'app/Domain/Fleet/Sync/FleetSync.php' => 1, // the courier's own ops
                // Phase 8 (plan 5.3): whether a person's own other accounts hear their stores' alarm: on or off, nothing else
                'app/Domain/Partner/Alerts/LinkedPhones.php' => 1,
                // How many imports from photos every store together started today: the number alone, for the platform's limit
                'app/Domain/PhotoImport/PhotoImports.php' => 1,
                // T3 Q5: a row of the availability journal, for the store whose own row was just saved; it must never
                // fail the save it records (a debt lock inside a sale's ledger booking, an admin action)
                'app/Domain/Stores/AvailabilityJournal.php' => 1,
                // "has this employee a customer's orders at any store": they must survive the employee's removal
                'app/Http/Controllers/Api/V1/Store/OwnerEmployeeController.php' => 1,
                'app/Models/AuditLog.php' => 1, // an audit line for no store (store_id NULL), never one for another store
                'app/Models/Order.php' => 1, // "is this short code taken at any store": the unique index spans every store
                'app/Services/Finance/LedgerService.php' => 1, // the referral: the customer's bonus at any store, the referrer's monthly cap
            ],
            // suspend/resumeTenantRole(): what asApp() is made of
            'suspend/resume' => [
                'app/Support/Tenancy/QueuedJobsRunUnbound.php' => 2, // an inline queued job runs as the login role, as a worker runs it
                'app/Support/Tenancy/TenantRls.php' => 2, // asApp() itself
            ],
            // SET [LOCAL|SESSION] ROLE in a string
            'role statement' => [
                'app/Console/Commands/CheckProductionConfigCommand.php' => 1, // a message ("... SET ROLE qila oladi"), no statement
                'app/Domain/Realtime/RevisionPostgresConnection.php' => 5, // the switch itself
                'app/Support/Tenancy/TenantRls.php' => 2, // setupProblems(): the probe that the role can be taken, and a message
            ],
            // The schema owner's connection (bound by no policy): console and maintenance code only, never a request
            'owner connection' => [
                'app/Console/Commands/CheckProductionConfigCommand.php' => true,
                'app/Console/Commands/PartitionsArchiveCommand.php' => true,
                'app/Console/Commands/PartitionsEnsureCommand.php' => true,
                'app/Domain/Realtime/RevisionPostgresConnection.php' => true, // only to never switch on it
                'app/Providers/PartitionsServiceProvider.php' => true, // migrate and db:partitions:* run on it
                'app/Services/Admin/Monitoring/Checks/PartitionsCheck.php' => true, // the scheduler's check that the owner can log in
                'app/Support/Database/OwnerConnection.php' => true,
                'app/Support/Tenancy/TenantRls.php' => true, // only to not ask the role question of it
            ],
        ];
        $patterns = [
            'asApp' => '/\basApp\b/',
            'suspend/resume' => '/\b(?:suspend|resume)TenantRole\b/',
            'role statement' => '/\bSET\s+(?:LOCAL\s+|SESSION\s+)?ROLE\b/i',
            'owner connection' => '/\bOwnerConnection\b|pgsql_owner/',
        ];
        // Where each thing is defined
        $defined = ['asApp' => ['app/Support/Tenancy/TenantRls.php'], 'suspend/resume' => ['app/Domain/Realtime/RevisionPostgresConnection.php']];

        $found = array_fill_keys(array_keys($patterns), []);
        foreach ((new Finder())->files()->in([app_path(), base_path('routes')])->name('*.php') as $file) {
            $relative = substr($file->getPathname(), strlen(base_path()) + 1);
            $code = '';
            foreach (\PhpToken::tokenize($file->getContents()) as $token) {
                $code .= $token->is([T_COMMENT, T_DOC_COMMENT]) ? '' : $token->text;
            }
            foreach ($patterns as $what => $pattern) {
                $count = in_array($relative, $defined[$what] ?? [], true) ? 0 : preg_match_all($pattern, $code);
                if ($count > 0) {
                    $found[$what][$relative] = $what === 'owner connection' ? true : $count;
                }
            }
        }
        foreach ($found as &$files) {
            ksort($files);
        }

        $this->assertSame($expected, $found);
    }

    /** Agents::rows() is a door like the ones above: a request of a store or a customer has no business behind it */
    public function test_the_agents_door_is_used_by_their_own_domain_alone(): void
    {
        $users = [];
        foreach ((new Finder())->files()->in([app_path(), base_path('routes')])->name('*.php') as $file) {
            $relative = substr($file->getPathname(), strlen(base_path()) + 1);
            if (!str_starts_with($relative, 'app/Domain/Agents/') && preg_match('/\bAgents::rows\b|\bAgents::class\s*,\s*[\'"]rows\b/', $file->getContents()) === 1) {
                $users[] = $relative;
            }
        }
        $this->assertSame([], $users);
    }

    private function assertPolicies(): void
    {
        $secured = DB::select("SELECT c.relname AS name, c.relforcerowsecurity AS forced FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = current_schema() AND c.relrowsecurity ORDER BY c.relname");
        $expected = TenantRls::TABLES;
        sort($expected);
        $this->assertSame($expected, array_map(fn (object $row) => $row->name, $secured), 'row-level security is enabled on TenantRls::TABLES and nowhere else (no partition, no other table)');
        // FORCE would bind the owner too: its pg_dump and the partition commands would see no rows
        $this->assertSame([], array_values(array_filter($secured, fn (object $row) => $row->forced)));

        $policies = DB::select("SELECT c.relname AS name, p.polname, p.polcmd, p.polpermissive, p.polroles::text AS roles,
                pg_get_expr(p.polqual, p.polrelid) AS qual, pg_get_expr(p.polwithcheck, p.polrelid) AS with_check
            FROM pg_policy p JOIN pg_class c ON c.oid = p.polrelid ORDER BY c.relname, p.polname");
        $this->assertSame($expected, array_map(fn (object $row) => $row->name, $policies), 'one policy per table');
        foreach ($policies as $policy) {
            $this->assertSame(
                ['tenant', '*', true, '{0}', self::POLICY, null],
                [$policy->polname, $policy->polcmd, (bool) $policy->polpermissive, $policy->roles, $policy->qual, $policy->with_check],
                "{$policy->name}: one permissive policy `tenant` for every command and every role, the same expression as check",
            );
        }
    }
}
