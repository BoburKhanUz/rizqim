<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Every step takes its locks in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * What stands at the head of the invoice a receipt was entered from (docs/STOCK_PHOTO.md): its number, date and supplier.
     * NULL on a receipt typed by hand.
     *
     * Three nullable columns without a default: no table rewrite, an ACCESS EXCLUSIVE lock of a moment, waited for at most half
     * of deadlock_timeout and tried again. Can be run again.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('stock_receipts', 'document_number')) {
            $this->locked(fn () => Schema::table('stock_receipts', function (Blueprint $table) {
                $table->string('document_number', 64)->nullable();
                $table->date('document_date')->nullable();
                $table->string('supplier', 255)->nullable();
            }));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('stock_receipts', 'document_number')) {
            $this->locked(fn () => Schema::table('stock_receipts', fn (Blueprint $table) => $table->dropColumn(['document_number', 'document_date', 'supplier'])));
        }
    }

    /** As locked() of 2027_01_16_100200. */
    private function locked(callable $step): void
    {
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
