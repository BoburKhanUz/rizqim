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

    /** As TenantRls::POLICY when this migration was written (a migration does not follow later changes of the code) */
    private const POLICY = "store_id = nullif(current_setting('app.store_id', true), '')::bigint";

    /**
     * A branch's delivery prices by the kilometre (App\Domain\Delivery\DistanceFee). A row is never changed: a trigger refuses
     * UPDATE, every save is a new version. DELETE is allowed: a branch without orders is deleted with its settings
     * (BranchService::delete). A store's rows: NOT NULL store_id, under the policy `tenant` (TenantRls::TABLES), every key
     * ON DELETE NO ACTION.
     *
     * A new table; the foreign keys take a brief SHARE ROW EXCLUSIVE lock on stores, branches and users, waited for at most
     * half of deadlock_timeout and tried again. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('branch_delivery_tariffs')) {
            $this->locked(function () {
                Schema::create('branch_delivery_tariffs', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->constrained()->noActionOnDelete();
                    $table->unsignedInteger('version');
                    $table->decimal('base_fee', 12, 2);
                    $table->decimal('included_km', 5, 1);
                    $table->decimal('per_km_fee', 12, 2);
                    $table->decimal('max_fee', 12, 2);
                    // null: never free
                    $table->decimal('free_delivery_from', 12, 2)->nullable();
                    // null: not a person (the console)
                    $table->foreignId('created_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('created_at');

                    $table->unique(['branch_id', 'version']);
                    $table->index('store_id');
                    $table->index('created_by');
                });
                // The step of DistanceFee: a base or a maximum off it would be moved by the rounding
                DB::statement('ALTER TABLE branch_delivery_tariffs ADD CONSTRAINT branch_delivery_tariffs_numbers_check CHECK ('
                    . 'base_fee >= 0 AND included_km >= 0 AND per_km_fee >= 0 AND max_fee >= base_fee AND mod(base_fee, 500) = 0 AND mod(max_fee, 500) = 0'
                    . ' AND (free_delivery_from IS NULL OR free_delivery_from >= 0))');
            });
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION branch_delivery_tariffs_no_update() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'a branch_delivery_tariffs row is never changed: save a new version' USING ERRCODE = 'check_violation';
            END;
            $$;
            SQL);

        $this->locked(function () {
            $table = 'branch_delivery_tariffs';
            if (!(bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = ?::regclass AND tgname = 'branch_delivery_tariffs_no_update')", [$table])) {
                DB::statement('CREATE TRIGGER branch_delivery_tariffs_no_update BEFORE UPDATE ON branch_delivery_tariffs FOR EACH ROW EXECUTE FUNCTION branch_delivery_tariffs_no_update()');
            }
            if (!(bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_policy WHERE polrelid = ?::regclass AND polname = 'tenant')", [$table])) {
                DB::statement('CREATE POLICY tenant ON branch_delivery_tariffs USING (' . self::POLICY . ')');
            }
            DB::statement('ALTER TABLE branch_delivery_tariffs ENABLE ROW LEVEL SECURITY');
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('branch_delivery_tariffs'));
        DB::unprepared('DROP FUNCTION IF EXISTS branch_delivery_tariffs_no_update()');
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
