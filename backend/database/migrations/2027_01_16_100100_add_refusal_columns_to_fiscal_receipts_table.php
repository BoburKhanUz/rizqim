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

    private const COLUMNS = ['failure_kind', 'may_be_registered', 'revision', 'sent_revision'];

    /** Rows marked at a time */
    private const BATCH = 500;

    /**
     * What is known of a receipt that was not registered (config('fiscal.refused_ways_out'), App\Domain\Fiscal\
     * FiscalService):
     *
     * - failure_kind: how its last attempt ended (App\Domain\Fiscal\FiscalFailureKind: refused, unanswered, internal);
     *   null: not known (a receipt of before), or nothing failed;
     * - may_be_registered: a send left without an answer, so the provider may hold the receipt;
     * - revision: how many times its content was put right (fiscal_receipt_revisions keeps what was replaced);
     * - sent_revision: the revision of the content sent last (what the provider holds, if it holds it).
     *
     * Constant defaults: the table is not rewritten, the columns take a short ACCESS EXCLUSIVE lock on it and on its
     * months, waited for at most half of deadlock_timeout and tried again. The status words `withdrawn` and
     * `waiting_sale` fit the status columns as they are (varchar(16): fiscal_receipts.status, order_bills and
     * pos_refunds fiscal_status).
     *
     * A receipt that was sent and not registered before today is marked as one the provider may hold: nothing says
     * how its attempts ended. By id, a few at a time; can be run again: a receipt the new code has answered for
     * (failure_kind) is left alone.
     */
    public function up(): void
    {
        $this->locked(function () {
            Schema::table('fiscal_receipts', function (Blueprint $table) {
                if (!Schema::hasColumn('fiscal_receipts', 'failure_kind')) {
                    $table->string('failure_kind', 16)->nullable();
                }
                if (!Schema::hasColumn('fiscal_receipts', 'may_be_registered')) {
                    $table->boolean('may_be_registered')->default(false);
                }
                if (!Schema::hasColumn('fiscal_receipts', 'revision')) {
                    $table->smallInteger('revision')->default(0);
                }
                if (!Schema::hasColumn('fiscal_receipts', 'sent_revision')) {
                    $table->smallInteger('sent_revision')->default(0);
                }
            });
        });

        $this->markUnknown();
    }

    public function down(): void
    {
        $columns = array_values(array_filter(self::COLUMNS, fn (string $column) => Schema::hasColumn('fiscal_receipts', $column)));
        if ($columns !== []) {
            $this->locked(fn () => Schema::table('fiscal_receipts', fn (Blueprint $table) => $table->dropColumn($columns)));
        }
    }

    /**
     * A batch at a time, each UPDATE a transaction of its own: no row stays locked while the next batch is read. The
     * reads go by (status, next_attempt_at), never through the issued receipts (EXPLAIN on 200 000 rows).
     */
    private function markUnknown(): void
    {
        $after = 0;
        do {
            $ids = DB::table('fiscal_receipts')
                ->where(fn ($query) => $query->where('status', 'failed')
                    ->orWhere(fn ($query) => $query->where('status', 'pending')->where('attempts', '>', 0)))
                ->whereNull('failure_kind')
                ->where('may_be_registered', false)
                ->where('id', '>', $after)
                ->orderBy('id')
                ->limit(self::BATCH)
                ->pluck('id')
                ->all();
            if ($ids !== []) {
                // Still as it was read: an attempt may have answered meanwhile
                DB::table('fiscal_receipts')->whereIn('id', $ids)->whereIn('status', ['failed', 'pending'])->whereNull('failure_kind')
                    ->update(['may_be_registered' => true]);
                $after = (int) end($ids);
            }
        } while (count($ids) === self::BATCH);
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS of this step, then it fails the
     * migration.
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
