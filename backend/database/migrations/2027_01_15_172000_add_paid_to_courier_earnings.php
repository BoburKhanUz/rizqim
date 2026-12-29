<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LOCK_RETRY_SECONDS = 60;

    /**
     * When the store paid a courier's earning, and who said so: per earning, so that none is paid twice. NULL: not paid, and so
     * is everything earned before this; what the courier keeps of the delivery fee stands in their cash account and is never
     * marked here (App\Domain\Courier\Earnings\StoreEarnings). Two nullable columns: no rewrite.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('courier_earnings', 'paid_at')) {
            $this->locked(fn () => Schema::table('courier_earnings', function (Blueprint $table) {
                $table->timestamp('paid_at')->nullable();
                $table->foreignId('paid_by')->nullable()->constrained('users')->noActionOnDelete();
            }));
        }
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::table('courier_earnings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paid_by');
            $table->dropColumn('paid_at');
        }));
    }

    /** $step in a transaction, waiting for its locks at most 500 ms at a time; tried again for LOCK_RETRY_SECONDS. */
    private function locked(callable $step): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $step();

            return;
        }
        $deadlock = (int) DB::selectOne("SELECT setting::int AS ms FROM pg_settings WHERE name = 'deadlock_timeout'")->ms;
        $timeout = max(10, min(500, intdiv($deadlock, 2))) . 'ms';
        $retryUntil = microtime(true) + self::LOCK_RETRY_SECONDS;
        while (true) {
            try {
                DB::transaction(function () use ($step, $timeout) {
                    DB::statement("SET LOCAL lock_timeout = '{$timeout}'");
                    $step();
                });

                return;
            } catch (QueryException $e) {
                if ($e->getCode() !== '55P03' || microtime(true) >= $retryUntil) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
