<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;

/**
 * Phase 9, C0-S3 (review, minor 7): indexes for the statements the account eraser runs once per erased account
 * (App\Domain\Account\Deletion\AccountEraser), while it holds the account's users row. Without them each statement
 * reads its whole table, and a daily run of many erasures would not end inside the job's time:
 *
 * - addresses (user_id): DELETE ... WHERE user_id = ? (the table had its primary key only; the customer's own
 *   address list, GET /addresses, reads by user_id too);
 * - devices (user_id): the account's devices (the existing indexes lead with store_id, NULL for a customer's phone);
 * - store_broadcast_recipients (user_id): DELETE ... WHERE user_id = ? (indexed by broadcast only);
 * - order_status_logs (order_id): UPDATE ... WHERE order_id IN (the account's orders) (primary key only);
 * - idempotency_keys (actor_type, actor_id): DELETE of the account's stored answers (the unique index leads with scope).
 *
 * The other statements already have one: notification_preferences, notification_logs, refresh_tokens, sessions,
 * personal_access_tokens, store_ratings, area_demand_requests, order_status_histories (order_id, status), orders
 * (user_id, created_at, id), users (referred_by), phone_verifications (phone).
 *
 * Built CONCURRENTLY: no write waits. Run again after a failure: an invalid leftover is dropped and rebuilt.
 */
return new class extends Migration
{
    // CREATE/DROP INDEX CONCURRENTLY cannot run inside a transaction
    public $withinTransaction = false;

    /** @var array<string, array{string, list<string>}> */
    private const INDEXES = [
        'addresses_account_deletion_user_id_index' => ['addresses', ['user_id']],
        'devices_account_deletion_user_id_index' => ['devices', ['user_id']],
        'store_broadcast_recipients_account_deletion_user_id_index' => ['store_broadcast_recipients', ['user_id']],
        'order_status_logs_account_deletion_order_id_index' => ['order_status_logs', ['order_id']],
        'idempotency_keys_account_deletion_actor_index' => ['idempotency_keys', ['actor_type', 'actor_id']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => [$table, $columns]) {
            ConcurrentIndex::create($name, $table, $columns);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::INDEXES, true) as $name => [$table]) {
            ConcurrentIndex::drop($name, $table);
        }
    }
};
