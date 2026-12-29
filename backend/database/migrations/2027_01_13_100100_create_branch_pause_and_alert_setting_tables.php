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

    private const TABLES = ['branch_pauses', 'partner_alert_settings'];

    /**
     * Phase 8, wave H2 (docs/PHASE8_PLAN.md 6.1, 6.8): what a store manages from the partner app.
     *
     * - branch_pauses: the "busy" button: a branch closed to the marketplace until a moment, and how that ended. The
     *   branch itself says `temporarily_closed` meanwhile; the row says until when and what to put back. At most one open
     *   row per branch. 180 days after it ended.
     * - partner_alert_settings: a branch's settings of the alarm's SMS step; no row: the defaults (SMS on, nobody besides
     *   the owner and the managers). `sms_extra_phones`: at most two, `[{n, phone, verified_at}]`, only numbers whose
     *   owner confirmed an SMS code. Personal data: masked in every answer and log, gone with the account of the same
     *   number (AccountEraser).
     *
     * Both are a store's rows: NOT NULL store_id, under the policy `tenant` (TenantRls::TABLES), every key ON DELETE NO
     * ACTION; partner_branch_row_store_match() refuses a row whose branch is another store's (SQLSTATE 23514): the policy
     * looks at store_id only, and a foreign-key check passes for any store's parent.
     *
     * New, empty tables; nothing is added to branches, stores or users. The foreign keys into them take a brief SHARE ROW
     * EXCLUSIVE lock on the parent, waited for at most half of deadlock_timeout and tried again, as 2027_01_11_100100
     * does. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('branch_pauses')) {
            $this->locked(function () {
                Schema::create('branch_pauses', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->constrained()->noActionOnDelete();
                    $table->timestamp('started_at');
                    $table->timestamp('until');
                    // What was asked for: so many minutes, or until the branch closes
                    $table->string('reason', 16);
                    $table->foreignId('created_by')->constrained('users')->noActionOnDelete();
                    $table->timestamp('ended_at')->nullable();
                    // null with ended_at: the clock (branches:end-pauses), or a change nobody signed in made
                    $table->foreignId('ended_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->string('end_reason', 16)->nullable();
                    // What the end of the pause puts back
                    $table->string('previous_status', 20);
                    $table->timestamps();

                    $table->index('store_id');
                    $table->index('branch_id');
                    $table->index('created_by');
                    $table->index('ended_by');
                    // The 180-day prune
                    $table->index('ended_at');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE branch_pauses ADD CONSTRAINT branch_pauses_reason_check CHECK (reason IN ('minutes', 'until_close'))");
                    DB::statement("ALTER TABLE branch_pauses ADD CONSTRAINT branch_pauses_end_reason_check CHECK (end_reason IS NULL OR end_reason IN ('expired', 'resumed', 'status_changed'))");
                    // A pause never puts a closed branch "back": it closes an open one only
                    DB::statement("ALTER TABLE branch_pauses ADD CONSTRAINT branch_pauses_previous_status_check CHECK (previous_status = 'active')");
                    DB::statement('ALTER TABLE branch_pauses ADD CONSTRAINT branch_pauses_times_check CHECK (until > started_at AND (ended_at IS NULL OR ended_at >= started_at))');
                    // That it ended and why are one fact; the clock is nobody
                    DB::statement('ALTER TABLE branch_pauses ADD CONSTRAINT branch_pauses_ended_check CHECK ((ended_at IS NULL) = (end_reason IS NULL)'
                        . " AND (ended_by IS NULL OR (ended_at IS NOT NULL AND end_reason <> 'expired')))");
                    // Two pauses at once are one
                    DB::statement('CREATE UNIQUE INDEX branch_pauses_open_unique ON branch_pauses (branch_id) WHERE ended_at IS NULL');
                    // branches:end-pauses, every minute
                    DB::statement('CREATE INDEX branch_pauses_until_index ON branch_pauses (until) WHERE ended_at IS NULL');
                }
            });
        }

        if (!Schema::hasTable('partner_alert_settings')) {
            $this->locked(function () {
                Schema::create('partner_alert_settings', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->unique()->constrained()->noActionOnDelete();
                    $table->boolean('sms_enabled')->default(true);
                    $table->jsonb('sms_extra_phones')->default('[]');
                    $table->timestamps();

                    $table->index('store_id');
                });
                if (DB::getDriverName() === 'pgsql') {
                    // Two at most, each a whole {n: 1|2, phone, verified_at} (a number nobody confirmed is not kept), no
                    // number and no place twice. CASE: the length of what is no list must not be asked
                    DB::statement(<<<'SQL'
                        ALTER TABLE partner_alert_settings ADD CONSTRAINT partner_alert_settings_phones_check CHECK (CASE WHEN jsonb_typeof(sms_extra_phones) <> 'array' THEN false ELSE
                            jsonb_array_length(sms_extra_phones) <= 2
                            AND jsonb_array_length(sms_extra_phones) = jsonb_array_length(jsonb_path_query_array(sms_extra_phones,
                                '$[*] ? ((@.n == 1 || @.n == 2) && @.phone like_regex "^[+]998[0-9]{9}$" && @.verified_at like_regex "^20[0-9]{2}-")'))
                            AND (jsonb_array_length(sms_extra_phones) < 2 OR (sms_extra_phones->0->'n' <> sms_extra_phones->1->'n' AND sms_extra_phones->0->'phone' <> sms_extra_phones->1->'phone'))
                        END)
                        SQL);
                }
            });
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // No table lock: the function only
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION partner_branch_row_store_match() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM branches b WHERE b.id = NEW.branch_id AND b.store_id = NEW.store_id) THEN
                    RAISE EXCEPTION '%: branch % is not a branch of store %', TG_TABLE_NAME, NEW.branch_id, NEW.store_id
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            SQL);

        foreach (self::TABLES as $table) {
            $this->locked(function () use ($table) {
                if (!$this->hasTrigger($table, "{$table}_store_match")) {
                    DB::statement("CREATE TRIGGER {$table}_store_match BEFORE INSERT OR UPDATE OF store_id, branch_id ON {$table} FOR EACH ROW EXECUTE FUNCTION partner_branch_row_store_match()");
                }
                if (!(bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_policy WHERE polrelid = '{$table}'::regclass AND polname = 'tenant')")) {
                    DB::statement("CREATE POLICY tenant ON {$table} USING (" . self::POLICY . ')');
                }
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            });
        }
    }

    /** Not while a branch is paused: nothing would open it again (docs/OPERATIONS.md, the migrations of Phase 8). */
    public function down(): void
    {
        foreach (self::TABLES as $table) {
            $this->locked(fn () => Schema::dropIfExists($table));
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS partner_branch_row_store_match();');
        }
    }

    private function hasTrigger(string $table, string $name): bool
    {
        return (bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = '{$table}'::regclass AND tgname = ? AND NOT tgisinternal)", [$name]);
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
