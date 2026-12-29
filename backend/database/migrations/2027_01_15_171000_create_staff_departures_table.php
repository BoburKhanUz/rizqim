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

    /** As UserRole::assignableStaffRoles() then */
    private const ROLES = ['manager', 'cashier', 'waiter', 'cook', 'hostess', 'courier'];

    /**
     * staff_departures: who left a store, when, and with which role and name. A person who is taken out of a store keeps
     * their users row, which then says nothing of the job (User::retireFromStore), or another store's job: what they
     * worked for until that day is still paid (App\Domain\Staff\FormerStaff).
     *
     * A store's rows: NOT NULL store_id, under the policy `tenant` (TenantRls::TABLES), every key ON DELETE NO ACTION.
     *
     * A new table; the foreign keys take a brief SHARE ROW EXCLUSIVE lock on users and stores, waited for at most half of
     * deadlock_timeout and tried again. Those who left before it are read once from the journal (`staff.role_changed` to
     * customer, `staff.seat_released`). Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('staff_departures')) {
            $this->locked(function () {
                Schema::create('staff_departures', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('user_id')->constrained()->noActionOnDelete();
                    $table->string('role', 20);
                    // As the store knew them: the users row may carry another store's name for them later
                    $table->string('name');
                    $table->timestamp('left_at');

                    $table->index(['store_id', 'user_id', 'left_at']);
                    $table->index('user_id');
                });
            });
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (!DB::table('staff_departures')->exists()) {
            $this->fromTheJournal();
        }

        $this->locked(function () {
            if (!(bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_policy WHERE polrelid = 'staff_departures'::regclass AND polname = 'tenant')")) {
                DB::statement('CREATE POLICY tenant ON staff_departures USING (' . self::POLICY . ')');
            }
            DB::statement('ALTER TABLE staff_departures ENABLE ROW LEVEL SECURITY');
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('staff_departures'));
    }

    /** An erased account's name is not taken from the journal: the users row says what is left of it */
    private function fromTheJournal(): void
    {
        $left = DB::table('audit_logs as a')
            ->join('users as u', 'u.id', '=', 'a.model_id')
            ->join('stores as s', 's.id', '=', 'a.store_id')
            ->where('a.model_type', (new \App\Models\User())->getMorphClass())
            ->whereIn('a.action', ['staff.role_changed', 'staff.seat_released'])
            ->whereRaw("a.after->>'role' = 'customer'")
            ->whereIn(DB::raw("a.before->>'role'"), self::ROLES)
            ->select(['a.store_id', 'a.model_id'])
            ->selectRaw("a.before->>'role' as role, CASE WHEN u.erased_at IS NOT NULL THEN u.name ELSE coalesce(a.payload_json->>'staff_name', u.name) END as name, a.created_at");

        DB::table('staff_departures')->insertUsing(['store_id', 'user_id', 'role', 'name', 'left_at'], $left);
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
