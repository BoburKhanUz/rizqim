<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Each step under a short lock of its own; the check is validated without blocking anyone
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private const CHECK = 'order_refund_requests_kind_check';

    /**
     * `kind`: what the money of a refund is for (App\Models\OrderRefundRequest): goods | delivery_fee. NULL on every
     * request made before, and on one of an order that was not delivered: a share of the whole order, as it was booked.
     * Never filled afterwards: a booked refund keeps the meaning it was booked with (docs/BILLING.md).
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('order_refund_requests', 'kind')) {
                Schema::table('order_refund_requests', fn (Blueprint $table) => $table->string('kind', 16)->nullable());
            }

            return;
        }

        $this->locked(function () {
            DB::statement('ALTER TABLE order_refund_requests ADD COLUMN IF NOT EXISTS kind varchar(16)');
            DB::statement('ALTER TABLE order_refund_requests DROP CONSTRAINT IF EXISTS ' . self::CHECK);
            DB::statement('ALTER TABLE order_refund_requests ADD CONSTRAINT ' . self::CHECK . " CHECK (kind IN ('goods', 'delivery_fee')) NOT VALID");
        });
        $this->locked(fn () => DB::statement('ALTER TABLE order_refund_requests VALIDATE CONSTRAINT ' . self::CHECK));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('order_refund_requests', fn (Blueprint $table) => $table->dropColumn('kind'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE order_refund_requests DROP COLUMN IF EXISTS kind'));
    }

    /**
     * One step under a short lock_timeout, tried again on a lock timeout (55P03) for up to a minute, as
     * 2027_01_17_100100 does.
     */
    private function locked(callable $step): void
    {
        $until = microtime(true) + self::LOCK_RETRY_SECONDS;
        $deadlock = (int) DB::selectOne("SELECT setting::int AS ms FROM pg_settings WHERE name = 'deadlock_timeout'")->ms;
        $timeout = max(10, min(500, intdiv($deadlock, 2))) . 'ms';
        while (true) {
            try {
                DB::transaction(function () use ($step, $timeout) {
                    DB::statement("SET LOCAL lock_timeout = '{$timeout}'");
                    $step();
                });

                return;
            } catch (QueryException $e) {
                if ($e->getCode() !== '55P03' || microtime(true) >= $until) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
