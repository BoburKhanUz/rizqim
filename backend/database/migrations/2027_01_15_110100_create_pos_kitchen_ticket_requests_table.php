<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * L review 2 #1: the kitchen tickets no till printed itself (a waiter's phone, an online order accepted anywhere, an
 * order for later at its kitchen time, a void or a moved table), kept for the till that prints them
 * (App\Domain\Pos\Kitchen\Tickets): one row per station per change. Rows older than two days are pruned as new ones
 * come.
 *
 * Working rows, no money (not under the policy `tenant`, as pos_bill_print_requests: TenantRlsInventoryTest); every key
 * ON DELETE NO ACTION. A new, empty table: the foreign keys take a brief SHARE ROW EXCLUSIVE lock on the parents, waited for at most half of
 * deadlock_timeout and tried again (as 2027_01_13_100100). Can be run again.
 */
return new class extends Migration
{
    // Every step takes its locks in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private const TABLE = 'pos_kitchen_ticket_requests';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            $this->locked(function () {
                Schema::create(self::TABLE, function (Blueprint $table) {
                    $table->id();
                    $table->uuid('request_id')->unique();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->constrained()->noActionOnDelete();
                    $table->foreignId('order_id')->constrained()->noActionOnDelete();
                    // sent | void | moved (KitchenTicketKind)
                    $table->string('kind', 8);
                    // null: the dishes without a station (the general kitchen printer); no key: a station may be deleted
                    $table->unsignedBigInteger('station_id')->nullable();
                    $table->jsonb('item_ids');
                    // `moved`: the place the food was meant for; `void`: why, when the lines do not say it themselves
                    $table->string('note', 120)->nullable();
                    // A relayed LAN operation's op_id: the hub that printed it already knows it
                    $table->uuid('source_key')->nullable();
                    // When it happened (an operation synced later: the device's time)
                    $table->timestamp('created_at');
                    $table->timestamp('taken_at')->nullable();
                    $table->unsignedBigInteger('taken_device_id')->nullable();
                    $table->timestamp('printed_at')->nullable();
                    $table->timestamp('dismissed_at')->nullable();

                    $table->index('store_id');
                    $table->index('order_id');
                    $table->index(['branch_id', 'created_at']);
                });
            });
        }
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists(self::TABLE));
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS, then it fails the migration.
     */
    private function locked(callable $step): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $step();

            return;
        }

        $deadlock = (int) DB::selectOne("SELECT setting::int AS ms FROM pg_settings WHERE name = 'deadlock_timeout'")->ms;
        $timeout = max(10, min(500, intdiv($deadlock, 2))) . 'ms';
        $retryUntil = null;
        while (true) {
            try {
                DB::transaction(function () use ($step, $timeout) {
                    DB::statement("SET LOCAL lock_timeout = '{$timeout}'");
                    $step();
                });

                return;
            } catch (QueryException $e) {
                $retryUntil ??= microtime(true) + self::LOCK_RETRY_SECONDS;
                if ($e->getCode() !== '55P03' || microtime(true) >= $retryUntil) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
