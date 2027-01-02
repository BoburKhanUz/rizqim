<?php

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\AnalyticsErasure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * T4 (design section 8, "Erasure"; B0 review outcomes): a closed-world inventory. EVERY table of the schema that has a
 * person column is classified, so a future table cannot be forgotten:
 *
 * - AnalyticsErasure::COVERED — statistics about the person, cleared by a privacy request;
 * - AnalyticsErasure::KEPT — statistics about the person (or what the same request handles elsewhere) that stay, with
 *   the reason;
 * - NOT_STATISTICS below — not statistics at all (accounts, orders, money, staff, security), with a one-line reason.
 *
 * "Person column" (PERSON_COLUMN): `user_id`, `*_user_id`, `customer_id`, `courier_id`, `staff_id`, `employee_id`
 * (with any prefix), `telegram_id`, `phone` and `*_phone`, `chat_id` and `*_chat_id`. Actor columns named `*_by`
 * (created_by, approved_by, ...) are not matched: they record who of the staff did a thing, never whom a row is about.
 * A new table with such a column fails the first test until somebody decides which of the three lists it belongs to.
 */
class AnalyticsErasureInventoryTest extends TestCase
{
    use RefreshDatabase;

    /** POSIX regex (PostgreSQL `~`) on a column's name */
    private const PERSON_COLUMN = '^(.*_)?(user|customer|courier|staff|employee)_id$|^telegram_id$|^(.*_)?phone$|^(.*_)?chat_id$';

    /**
     * COVERED tables whose statement is not in AnalyticsErasure yet: none (platform_customer_stats got its statement
     * in T4 step 13). A table may wait here only between the migration that creates it and the code that clears it;
     * the last test below fails as soon as the code names the table.
     *
     * @var list<string>
     */
    private const STATEMENT_PENDING = [];

    /**
     * Frozen: the tables with a person column that are not statistics, table => why a statistics erasure does not
     * touch them. Add a table here only when it truly is no statistic about the person; a rollup, a counter or a
     * profile computed from behaviour belongs in AnalyticsErasure::COVERED or ::KEPT.
     *
     * @var array<string, string>
     */
    private const NOT_STATISTICS = [
        // The account and what the customer entered
        'users' => 'the account itself (telegram_id, phone): closed by account deletion, not by a statistics request',
        'addresses' => "the customer's saved delivery addresses: account data they manage themselves",
        'notification_preferences' => "the user's own notification settings",
        'area_demand_requests' => "the customer's own 'tell me when a store opens here' request (wave X7): account data they make and cancel themselves, deleted with the account, closed rows pruned after 90 days",
        'phone_verifications' => 'one-time phone confirmation codes: security, short-lived',
        // Phase 9: the customer app's sign-in bookkeeping and account deletion
        'device_account_links' => 'which installs of the customer app an account signed in on (a hash, dates): security, deleted with the account',
        'sign_in_notices' => "'somebody signed in on a new device' notices: security, kept 30 days, deleted with the account",
        'phone_proof_handovers' => "which account took a phone's proof from which: security, kept 30 days, deleted with either account",
        'account_deletion_requests' => "the account's own deletion request: the id of the users row, dates and the forfeited amount, no statistics",
        'erased_account_markers' => 'what outlives an erased account (debt, cash ban, promo uses) under keyed hashes: money and fraud control, no statistics',
        'refresh_tokens' => 'login tokens of the user: security',
        'sessions' => 'web sessions (Laravel): security, expire by themselves',
        'admin_login_challenges' => "the admin panel's second-factor challenges: security",
        'devices' => 'paired POS devices and who uses them: operations',
        'platform_invites' => 'invitations of RIZQIM team members: staff administration',
        // Orders, money and their history (kept on the legal basis of the transaction)
        'orders' => 'the order record (customer, courier): receipts and money',
        'order_assignments' => 'which courier carried an order: delivery operations',
        'order_status_histories' => 'who changed an order status: the order history',
        'order_status_logs' => 'who changed an order status: the order history',
        'keshbek_transfers' => 'keshbek sent between two customers: a money ledger',
        'voucher_entries' => 'voucher ledger lines and who entered them: money',
        'vouchers' => 'a sold voucher with its buyer phone: money',
        'cash_movements' => 'till cash in and out (the cashier, the paid employee): money',
        'pos_refunds' => 'POS refunds and the cashier who made them: money',
        'pos_qr_refund_attempts' => 'QR payment refund attempts and the cashier: money',
        'booking_payments' => 'payments of a table booking and who took them: money',
        'banquet_payment_entries' => 'payments of a banquet and who took them: money',
        'customer_account_entries' => "a corporate account's ledger lines and who entered them: money",
        // Things the customer or a guest wrote or asked for
        'complaints' => "the customer's complaint about an order: support record",
        'store_ratings' => "the customer's own rating of a store: their published content",
        'bookings' => 'a table booking with its contact phone: the reservation itself',
        'banquet_events' => 'a banquet with the customer phone: the contract record',
        'pos_waitlist_entries' => "the hall waitlist with a guest's phone: operations of the day",
        'customer_accounts' => 'corporate accounts with their contact phones: contract data',
        'customer_account_members' => 'phones allowed to order on a corporate account: contract data',
        'store_applications' => "a restaurant's application to join with the applicant's phone: onboarding",
        // Messages sent
        'notification_logs' => 'the log of notifications sent to a user: delivery log, not behaviour statistics',
        'store_broadcast_recipients' => "the recipients of a store's broadcast: delivery log of one mailing",
        // Staff
        'banquet_event_staff' => 'staff assigned to a banquet: operations',
        'staff_pay_rules' => 'wage rules of a staff member: payroll',
        'staff_pay_statement_lines' => 'wage statement lines of a staff member: payroll',
        'staff_departures' => 'who left a store or changed role, and when: payroll (whose rate counts for which day)',
        'staff_work_sessions' => 'clock-in and clock-out of a staff member: payroll',
        'pos_tips' => 'tips and the waiter they are for: payroll',
        'pos_tip_distribution_lines' => 'the split of tips between staff members: payroll',
        'pos_sync_operations' => 'offline POS operations and the staff member who made them: sync journal',
        // Security and business contacts
        'audit_logs' => 'the security audit trail (it also records each erasure): kept by its own retention',
        'stores' => "the store's business phone and its admin Telegram chat: a business contact, not a customer",
        'branches' => "a branch's business phone: a business contact, not a customer",
        // Phase 7, K1 (the courier app): staff work records and delivery operations, never statistics about a customer
        'courier_shifts' => "a courier's work shifts: staff work records",
        'deliveries' => 'which courier carries an order and how far it got: delivery operations (as order_assignments)',
        'delivery_events' => "the journal of a delivery's steps and who did each: delivery operations",
        'delivery_declines' => 'which courier declined an offer and why: delivery operations',
        'courier_ops' => "the courier app's own action ids, kept so a repeated sync answers the same: idempotency, pruned by retention",
        'courier_sync_issues' => "a courier's offline action the store must decide on: delivery operations",
        'telegram_order_messages' => "the Telegram message carrying an order's card to a staff member (chat and message id), so it can be edited: operations, pruned by retention",
        // Phase 7, K2: the couriers' cash and earnings: the store's books with its own staff
        'courier_cash_accounts' => "what a courier owes the store and their limit: the store's books with its staff",
        'courier_cash_entries' => "the journal of a courier's account (append-only money): the store's books with its staff",
        'courier_cash_handovers' => "cash a courier handed over or was paid back, and who took it: the store's books with its staff",
        'courier_earnings' => 'what a courier earned with a delivery: staff pay records (as staff_pay_statements)',
        // Phase 8, stage 2: RIZQIM's own couriers, as the restaurants' couriers above
        'agents' => "who RIZQIM's field agents are: staff work records",
        'agent_places' => "the restaurants a field agent works on, with the owner's phone and consent: onboarding (as store_applications)",
        'agent_place_events' => "the steps of an agent's place and who did each: staff work records",
        'fleet_couriers' => 'who is a RIZQIM courier, their zone and state: staff work records',
        'fleet_shifts' => "a RIZQIM courier's work shifts: staff work records",
        'fleet_assignments' => 'which RIZQIM courier was offered or carries a delivery: delivery operations',
        'fleet_ops' => "the courier app's own action ids, kept so a repeated sync answers the same: idempotency",
        'fleet_entries' => 'what a RIZQIM courier earned with a delivery: pay records (as courier_earnings)',
        'fleet_payouts' => 'what a RIZQIM courier was paid for a week: pay records',
        // Phase 8, H0 (the partner's mobile app): staff members' phones, never a customer's
        'order_alert_deliveries' => 'which staff member was rung about an order and whether their phone showed it: operations, pruned after 30 days',
        'order_alert_subscriptions' => "a staff member's own alarm settings",
    ];

    /** @return array<string, list<string>> table => its columns that name a person, for every table of the schema */
    private function personTables(): array
    {
        $rows = DB::select("SELECT c.relname AS name, a.attname AS col FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum > 0 AND NOT a.attisdropped
            WHERE n.nspname = current_schema() AND c.relkind IN ('r', 'p') AND NOT c.relispartition
              AND a.attname ~ ?
            ORDER BY c.relname, a.attnum", [self::PERSON_COLUMN]);
        $tables = [];
        foreach ($rows as $row) {
            $tables[$row->name][] = $row->col;
        }

        return $tables;
    }

    public function test_every_table_with_a_person_column_is_covered_kept_or_not_statistics_with_a_reason(): void
    {
        $tables = $this->personTables();
        // The scan works: the events, both attribution tables, the two customer rollups and the account are among them
        foreach (['analytics_events', 'user_attributions', 'pending_attributions', 'store_customer_stats', 'platform_customer_stats', 'users', 'orders'] as $known) {
            $this->assertArrayHasKey($known, $tables, "the scan did not find {$known}");
        }
        $this->assertSame(['telegram_id', 'phone'], $tables['users']);
        $this->assertSame(['telegram_admin_chat_id', 'phone'], $tables['stores']);

        $lists = ['AnalyticsErasure::COVERED' => AnalyticsErasure::COVERED, 'AnalyticsErasure::KEPT' => AnalyticsErasure::KEPT, 'NOT_STATISTICS' => self::NOT_STATISTICS];
        $problems = [];
        foreach ($tables as $table => $columns) {
            $in = array_keys(array_filter($lists, fn (array $list) => isset($list[$table])));
            if ($in === []) {
                $problems[] = "{$table} names a person (" . implode(', ', $columns) . '): clear it in AnalyticsErasure::forget() and list it in ::COVERED, list it in ::KEPT with the reason, or (when it is no statistic) in NOT_STATISTICS of this test';
            } elseif (count($in) > 1) {
                $problems[] = "{$table} is in " . implode(' and in ', $in) . ': one of them';
            }
        }
        foreach ($lists as $name => $list) {
            foreach ($list as $table => $reason) {
                if (!isset($tables[$table])) {
                    $problems[] = "{$table} is listed in {$name} but is no table with a person column: remove the entry";
                }
                if (mb_strlen(trim($reason)) < 20) {
                    $problems[] = "{$table} ({$name}): say what happens to the person's rows, or why they stay";
                }
            }
        }

        $this->assertSame([], $problems);
    }

    /** NOT_STATISTICS is no way around the decision: nothing that looks like a rollup or a tracker may be put there */
    public function test_no_statistics_table_is_filed_as_not_statistics(): void
    {
        $plan = [];
        foreach (File::files(database_path('migrations')) as $file) {
            $source = $file->getContents();
            if (!str_contains($source, 'ANALYTICS_PLAN')) {
                continue;
            }
            preg_match_all('/Schema::create\(\s*\'(\w+)\'|CREATE TABLE (?:IF NOT EXISTS )?(\w+)\s*\(/', $source, $matches);
            $plan += array_flip(array_filter(array_merge($matches[1], $matches[2])));
        }
        $this->assertArrayHasKey('analytics_events', $plan, 'the scan of the migrations works');
        $this->assertArrayHasKey('platform_customer_stats', $plan);

        foreach (array_keys(self::NOT_STATISTICS) as $table) {
            $this->assertArrayNotHasKey($table, $plan, "{$table} is created by a migration of docs/ANALYTICS_PLAN.md: it belongs in AnalyticsErasure::COVERED or ::KEPT");
            $this->assertDoesNotMatchRegularExpression('/^analytics_|_stats$|_attributions$|_daily$|_snapshots$/', $table, "{$table} is named like a statistics table: it belongs in AnalyticsErasure::COVERED or ::KEPT");
        }
    }

    /** The rollups without a person column need no entry: counts and sums only (design section 2) */
    public function test_the_anonymous_rollups_have_no_person_column(): void
    {
        $tables = $this->personTables();
        foreach (['store_cohort_stats', 'platform_cohort_stats', 'analytics_funnel_daily', 'analytics_product_daily', 'campaign_daily_stats', 'keshbek_daily_snapshots'] as $table) {
            $this->assertArrayNotHasKey($table, $tables);
        }
    }

    /**
     * A COVERED entry is a promise: the class's code (not its comments, not the list itself) has a statement on the
     * table, written as a literal DB::table('<table>') so that it can be found (and so that this test can).
     */
    public function test_every_covered_table_has_a_literal_statement_in_the_erasure_code(): void
    {
        $code = '';
        foreach (\PhpToken::tokenize((string) file_get_contents(app_path('Domain/Analytics/AnalyticsErasure.php'))) as $token) {
            if (!$token->is([T_COMMENT, T_DOC_COMMENT, T_WHITESPACE])) {
                $code .= $token->text;
            }
        }
        $this->assertStringContainsString("DB::table('analytics_events')", $code, 'the scan of the code works');

        foreach (array_keys(AnalyticsErasure::COVERED) as $table) {
            $named = str_contains($code, "DB::table('{$table}')");
            if (in_array($table, self::STATEMENT_PENDING, true)) {
                $this->assertFalse($named, "{$table} is cleared by AnalyticsErasure now: remove it from STATEMENT_PENDING");
            } else {
                $this->assertTrue($named, "{$table} is listed as COVERED but AnalyticsErasure has no DB::table('{$table}') statement");
            }
        }
        $this->assertSame([], array_values(array_diff(self::STATEMENT_PENDING, array_keys(AnalyticsErasure::COVERED))));
    }
}
