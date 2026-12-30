<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountEraser;
use App\Domain\Account\Deletion\ErasureInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AsSchemaOwner;
use Tests\TestCase;

/**
 * Phase 9, C0-S3 (plan section 5, "Yopiq dunyo tekshiruvlari"): a closed-world inventory of account erasure. EVERY
 * column of the schema that points at a user or can hold a customer's personal data is classified in
 * App\Domain\Account\Deletion\ErasureInventory — ERASED (how), KEPT (why) or STAFF_ACTORS — so a future column cannot
 * be forgotten: the migration that adds it fails this test until somebody decides.
 *
 * What counts (columns()):
 * 1. every foreign key to users, whatever its name;
 * 2. every column named like a person or a contact (PERSON_COLUMN);
 * 3. every column of users itself;
 * 4. every text, varchar, char or JSON column of the tables a customer's own rows live in (CUSTOMER_TABLES): where a note,
 *    a comment, a card's last digits or a snapshot of an address can sit. The many varchar columns that hold a code
 *    the system wrote (a status, a channel, a provider's name) are listed once in ErasureInventory::SYSTEM_CODES;
 * 5. (review, minor 11) every column that can point at a user without a foreign key or a telling name: the id of a
 *    polymorphic pair (actor_id, subject_id, model_id, entity_id, author_id, ...), a JSON list of user ids
 *    (*_user_ids, *_friend_ids), and columns named like a payer's data (card, last4, inn, passport, ...).
 *
 * A new TABLE with the customer in it is caught by 1 or 2 through its user column; whoever lists that column decides
 * about the table's other columns too and adds the table to CUSTOMER_TABLES when it holds free text.
 */
class AccountErasureInventoryTest extends TestCase
{
    use RefreshDatabase;

    /** POSIX regex (PostgreSQL `~`) on a column's name */
    private const PERSON_COLUMN = '^(.*_)?(user|customer|courier|staff|employee|guest|buyer|recipient)_id$'
        . '|^telegram_(id|username|photo_url)$|^(.*_)?phone$|^(.*_)?chat_id$'
        . '|^(ip|ip_address|user_agent|push_token|email)$|^(customer|guest|contact|buyer)_(name|phone)$'
        . '|^(shipping_)?address(_id)?$|^(.*_)?(lat|lng|latitude|longitude)$|^tokenable_id$'
        // 5: a user behind a polymorphic pair or a JSON list, and a payer's data
        . '|^(actor|subject|model|entity|author|causer|notifiable|owner|sender|receiver|payer)_id$|_(user|friend|customer)_ids$'
        . '|card_(number|last4|holder)|last4$|^(inn|pinfl|passport.*|birth.*|full_name|first_name|last_name)$';

    /** Tables whose rows are a customer's own or hang on a customer's order: all their text is looked at */
    private const CUSTOMER_TABLES = [
        'orders', 'order_items', 'complaints', 'complaint_replies', 'store_ratings', 'order_refund_requests', 'payments',
        'notification_logs', 'order_status_logs', 'order_status_histories', 'addresses', 'devices', 'area_demand_requests',
        'fiscal_receipts', 'ofd_marketplace_receipts', 'idempotency_keys', 'store_broadcast_recipients',
        'personal_access_tokens', 'sessions', 'phone_verifications', 'client_error_reports', 'analytics_events',
        'pending_attributions', 'account_deletion_requests', 'erased_account_markers',
        'device_account_links', 'sign_in_notices',
        // Phase 7, K1: the deliveries of a customer's orders, and what was written about them
        'deliveries', 'delivery_events', 'delivery_declines', 'courier_ops', 'courier_sync_issues', 'telegram_order_messages',
        // K2: the cash of a customer's order in its courier's account
        'courier_cash_accounts', 'courier_cash_entries', 'courier_cash_handovers', 'courier_earnings',
        // Phase 8, H0: the alarm of a customer's order, and the phones of the staff it rang on
        'order_alerts', 'order_alert_deliveries', 'order_alert_subscriptions',
        // H2: the numbers of people a store's alarm sends SMS to
        'partner_alert_settings',
        // The name a store knew a former employee by
        'staff_departures',
        // What was put right on a customer's receipt, and the receipt made for it on another device
        'fiscal_receipt_revisions', 'fiscal_manual_marks',
        // RIZQIM's couriers (docs/PHASE8_COURIERS_PLAN.md, 9.3): nothing of a customer may ever be in them
        'fleet_couriers', 'fleet_shifts', 'fleet_assignments', 'fleet_ops',
    ];

    private const FREE_TEXT_COLUMN = '(note|comment|reason|description|body|message|name|title|label|error|payload)';

    /**
     * Every column the inventory must classify: table.column => why it counts.
     *
     * @return array<string, string>
     */
    private function columns(): array
    {
        $tables = "'" . implode("', '", self::CUSTOMER_TABLES) . "'";
        $rows = DB::select("WITH cols AS (
                SELECT c.oid, c.relname AS t, a.attname AS col, a.attnum, format_type(a.atttypid, a.atttypmod) AS ty
                FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum > 0 AND NOT a.attisdropped
                WHERE n.nspname = current_schema() AND c.relkind IN ('r', 'p') AND NOT c.relispartition
            ), fk AS (
                SELECT conrelid AS oid, unnest(conkey) AS attnum FROM pg_constraint WHERE contype = 'f' AND confrelid = 'users'::regclass
            )
            SELECT cols.t, cols.col, CASE
                WHEN EXISTS (SELECT 1 FROM fk WHERE fk.oid = cols.oid AND fk.attnum = cols.attnum) THEN 'a foreign key to users'
                WHEN cols.col ~ ? THEN 'named like a person or a contact'
                WHEN cols.t = 'users' THEN 'a column of users'
                WHEN cols.t IN ({$tables}) AND (cols.ty IN ('text', 'json', 'jsonb') OR cols.ty LIKE 'character%' OR cols.col ~ ?) THEN 'text of a customer table'
            END AS why
            FROM cols ORDER BY cols.t, cols.attnum", [self::PERSON_COLUMN, self::FREE_TEXT_COLUMN]);

        $columns = [];
        foreach ($rows as $row) {
            if ($row->why !== null) {
                $columns["{$row->t}.{$row->col}"] = $row->why;
            }
        }

        return $columns;
    }

    /**
     * What is wrong between the schema's columns and the inventory.
     *
     * @param  array<string, string>  $columns
     * @return list<string>
     */
    private function problems(array $columns): array
    {
        $lists = [
            'ErasureInventory::ERASED' => ErasureInventory::ERASED,
            'ErasureInventory::KEPT' => ErasureInventory::KEPT,
            'ErasureInventory::STAFF_ACTORS' => array_fill_keys(ErasureInventory::STAFF_ACTORS, ErasureInventory::STAFF_ACTOR_REASON),
            'ErasureInventory::SYSTEM_CODES' => array_fill_keys(ErasureInventory::SYSTEM_CODES, ErasureInventory::SYSTEM_CODE_REASON),
        ];
        $problems = [];
        foreach ($columns as $column => $why) {
            $in = array_keys(array_filter($lists, fn (array $list) => isset($list[$column])));
            if ($in === []) {
                $problems[] = "{$column} ({$why}) is not in the erasure inventory: decide what deleting an account does with it — ErasureInventory::ERASED (and the statement in AccountEraser), ::KEPT with the reason, or ::STAFF_ACTORS";
            } elseif (count($in) > 1) {
                $problems[] = "{$column} is in " . implode(' and in ', $in) . ': one of them';
            }
        }
        foreach ($lists as $name => $list) {
            foreach ($list as $column => $reason) {
                if (!isset($columns[$column])) {
                    $problems[] = "{$column} is listed in {$name} but the schema has no such column to classify: remove the entry";
                }
                if (mb_strlen(trim($reason)) < 20) {
                    $problems[] = "{$column} ({$name}): say what happens to it, or why it stays";
                }
            }
        }

        return $problems;
    }

    public function test_every_column_that_names_a_user_or_holds_customer_data_is_erased_or_kept_with_a_reason(): void
    {
        $columns = $this->columns();
        // The scan works: the account, its owned rows, the order's snapshot and a staff actor are among them
        foreach (['users.phone', 'users.telegram_id', 'users.name', 'addresses.user_id', 'addresses.latitude', 'orders.user_id', 'orders.shipping_address', 'orders.notes', 'devices.push_token', 'pos_shifts.opened_by', 'store_ratings.comment', 'erased_account_markers.debt_user_id'] as $known) {
            $this->assertArrayHasKey($known, $columns, "the scan did not find {$known}");
        }
        $this->assertGreaterThan(250, count($columns));

        $this->assertSame([], $this->problems($columns));
    }

    #[AsSchemaOwner]
    public function test_a_new_column_that_is_not_listed_fails_the_inventory(): void
    {
        $this->assertSame([], $this->problems($this->columns()));

        // A future migration: a table of the customer's own with a note, and a new contact column on the account
        DB::statement('CREATE TABLE customer_wishlists (id bigserial PRIMARY KEY, owner bigint REFERENCES users (id), customer_id bigint, delivery_phone varchar(20))');
        DB::statement('ALTER TABLE users ADD COLUMN second_phone_note varchar(64)');
        DB::statement('ALTER TABLE orders ADD COLUMN doorbell_comment text');

        $problems = implode("\n", $this->problems($this->columns()));
        foreach (['customer_wishlists.owner (a foreign key to users)', 'customer_wishlists.customer_id (named like a person or a contact)', 'customer_wishlists.delivery_phone', 'users.second_phone_note (a column of users)', 'orders.doorbell_comment (text of a customer table)'] as $expected) {
            $this->assertStringContainsString($expected, $problems);
        }
        $this->assertSame(5, substr_count($problems, 'is not in the erasure inventory'));
    }

    /**
     * An ERASED entry is a promise: the eraser's code (not its comments) names the table in a literal
     * DB::table('<table>') statement, or the table is delegated to a class the eraser calls.
     */
    public function test_every_erased_table_has_a_statement_in_the_eraser(): void
    {
        $code = '';
        foreach (\PhpToken::tokenize((string) file_get_contents(app_path('Domain/Account/Deletion/AccountEraser.php'))) as $token) {
            if (!$token->is([T_COMMENT, T_DOC_COMMENT, T_WHITESPACE])) {
                $code .= $token->text;
            }
        }
        $this->assertStringContainsString("DB::table('addresses')", $code, 'the scan of the code works');

        $tables = array_unique(array_map(fn (string $column) => explode('.', $column)[0], array_keys(ErasureInventory::ERASED)));
        foreach ($tables as $table) {
            if (isset(ErasureInventory::DELEGATED[$table])) {
                $class = class_basename(ErasureInventory::DELEGATED[$table]);
                $this->assertTrue(str_contains($code, $class . '::class') || str_contains($code, '$this->markers->'), "{$table} is delegated to {$class}, which AccountEraser does not call");
                $delegate = (string) file_get_contents((string) (new \ReflectionClass(ErasureInventory::DELEGATED[$table]))->getFileName());
                $this->assertStringContainsString("'{$table}'", $delegate, "{$class} does not name {$table}");
            } else {
                $this->assertStringContainsString("DB::table('{$table}')", $code, "{$table} is listed as ERASED but AccountEraser has no DB::table('{$table}') statement");
            }
        }
        $this->assertSame([], array_values(array_diff(array_keys(ErasureInventory::DELEGATED), $tables)), 'a delegated table with no ERASED column');
        $this->assertNotEmpty(AccountEraser::ERASED);
    }
}
