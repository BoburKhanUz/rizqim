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

    private const SUMS = ['opening_sum', 'share_sum', 'floor_sum', 'correction_sum', 'gross', 'tax', 'net', 'social'];

    /**
     * Paying RIZQIM's field agents, as the couriers are paid (2027_01_19_100400), with the taxes of a contract:
     *
     * - agent_payout_lists: one a period, made by one person and approved by another. One that was not rejected per period;
     * - agent_payouts: what one agent gets by a list under one contract, and how it was sent.
     *
     * Triggers keep the rest as it was written: nothing is deleted, a decided list and a sum never change, and that a payout was paid
     * is said once, in an approved list. Which entries are in a payout: agent_entries.payout_id.
     *
     * Tables of the platform, as agent_contracts. New and empty; the foreign keys take a brief SHARE ROW EXCLUSIVE lock on users,
     * agents and agent_contracts. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('agent_payout_lists')) {
            $this->locked(function () {
                Schema::create('agent_payout_lists', function (Blueprint $table) {
                    $table->id();
                    // Days of Tashkent, both in it
                    $table->date('period_from');
                    $table->date('period_to');
                    // pending | approved | rejected
                    $table->string('state', 16)->default('pending');
                    $table->foreignId('created_by')->constrained('users')->noActionOnDelete();
                    $table->timestamp('created_at');
                    $table->foreignId('decided_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('decided_at')->nullable();
                    $table->string('reject_reason', 500)->nullable();

                    $table->index('created_by');
                    $table->index('decided_by');
                });
                DB::statement("ALTER TABLE agent_payout_lists ADD CONSTRAINT agent_payout_lists_state_check CHECK (state IN ('pending', 'approved', 'rejected')"
                    . " AND (state = 'pending') = (decided_by IS NULL) AND (state = 'pending') = (decided_at IS NULL) AND (state = 'rejected') = (reject_reason IS NOT NULL)"
                    . " AND (state <> 'approved' OR decided_by <> created_by))");
                DB::statement('ALTER TABLE agent_payout_lists ADD CONSTRAINT agent_payout_lists_period_check CHECK (period_to >= period_from)');
                DB::statement("CREATE UNIQUE INDEX agent_payout_lists_period_unique ON agent_payout_lists (period_from) WHERE state <> 'rejected'");
            });
        }

        if (!Schema::hasTable('agent_payouts')) {
            $this->locked(function () {
                Schema::create('agent_payouts', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('list_id')->constrained('agent_payout_lists')->noActionOnDelete();
                    $table->foreignId('agent_id')->constrained()->noActionOnDelete();
                    $table->foreignId('contract_id')->constrained('agent_contracts')->noActionOnDelete();
                    $table->integer('openings');
                    $table->decimal('opening_sum', 12, 2);
                    $table->decimal('share_sum', 12, 2);
                    $table->decimal('floor_sum', 12, 2);
                    $table->decimal('correction_sum', 12, 2);
                    $table->decimal('gross', 12, 2);
                    // Withheld from the agent; null: the contract has none
                    $table->decimal('tax_percent', 5, 2)->nullable();
                    $table->decimal('tax', 12, 2);
                    $table->decimal('net', 12, 2);
                    // RIZQIM's own, on top
                    $table->decimal('social_percent', 5, 2)->nullable();
                    $table->decimal('social', 12, 2);
                    $table->timestamp('paid_at')->nullable();
                    $table->foreignId('paid_by')->nullable()->constrained('users')->noActionOnDelete();
                    // card | bank: sent by hand, never by this program
                    $table->string('way', 8)->nullable();
                    $table->string('ref', 40)->nullable();

                    $table->unique(['list_id', 'agent_id', 'contract_id']);
                    $table->index(['agent_id', 'id']);
                    $table->index('contract_id');
                    $table->index('paid_by');
                });
                $whole = implode(' AND ', array_map(fn (string $sum) => "{$sum} = trunc({$sum})", self::SUMS));
                DB::statement('ALTER TABLE agent_payouts ADD CONSTRAINT agent_payouts_sums_check CHECK (gross = opening_sum + share_sum + floor_sum + correction_sum AND gross > 0'
                    . " AND net = gross - tax AND net >= 0 AND tax >= 0 AND social >= 0 AND {$whole})");
                DB::statement('ALTER TABLE agent_payouts ADD CONSTRAINT agent_payouts_tax_check CHECK ((tax_percent IS NULL) = (social_percent IS NULL) AND (tax_percent IS NOT NULL OR (tax = 0 AND social = 0)))');
                DB::statement("ALTER TABLE agent_payouts ADD CONSTRAINT agent_payouts_paid_check CHECK (num_nulls(paid_at, paid_by, way, ref) IN (0, 4) AND (way IS NULL OR way IN ('card', 'bank')))");
            });
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION agent_payout_lists_kept() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND OLD.state = 'pending'
                    AND to_jsonb(NEW) - ARRAY['state', 'decided_by', 'decided_at', 'reject_reason'] = to_jsonb(OLD) - ARRAY['state', 'decided_by', 'decided_at', 'reject_reason'] THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'a % row is kept as it was decided', TG_TABLE_NAME USING ERRCODE = 'check_violation';
            END;
            $$;
            CREATE OR REPLACE FUNCTION agent_payouts_kept() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' AND NEW.paid_at IS NULL AND EXISTS (SELECT 1 FROM agent_payout_lists WHERE id = NEW.list_id AND state = 'pending') THEN
                    RETURN NEW;
                END IF;
                IF TG_OP = 'UPDATE' AND OLD.paid_at IS NULL
                    AND to_jsonb(NEW) - ARRAY['paid_at', 'paid_by', 'way', 'ref'] = to_jsonb(OLD) - ARRAY['paid_at', 'paid_by', 'way', 'ref']
                    AND EXISTS (SELECT 1 FROM agent_payout_lists WHERE id = OLD.list_id AND state = 'approved') THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'a % row is kept as it was written', TG_TABLE_NAME USING ERRCODE = 'check_violation';
            END;
            $$;
            SQL);
        $this->trigger('agent_payout_lists', 'agent_payout_lists_kept', 'UPDATE OR DELETE');
        $this->trigger('agent_payouts', 'agent_payouts_kept', 'INSERT OR UPDATE OR DELETE');
        $this->shutToTheTenantRole('agent_payout_lists');
        $this->shutToTheTenantRole('agent_payouts');
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('agent_payouts'));
        $this->locked(fn () => Schema::dropIfExists('agent_payout_lists'));
        DB::unprepared('DROP FUNCTION IF EXISTS agent_payouts_kept(); DROP FUNCTION IF EXISTS agent_payout_lists_kept();');
    }

    /**
     * The default privileges of scripts/db-roles.sh gave the tenant role what it gives on every new table: taken away here, and
     * by that script itself on its next run. Without the role (one role for everything: tests, a small server) nothing to do.
     */
    private function shutToTheTenantRole(string $table): void
    {
        $role = (string) config('database.tenant_rls.role', 'rizqim_tenant');
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $role) !== 1 || !(bool) DB::scalar('SELECT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = ?)', [$role])) {
            return;
        }
        $this->locked(function () use ($table, $role) {
            DB::statement("REVOKE ALL ON TABLE {$table} FROM \"{$role}\"");
            DB::statement("REVOKE ALL ON SEQUENCE {$table}_id_seq FROM \"{$role}\"");
        });
    }

    private function trigger(string $table, string $name, string $when): void
    {
        $this->locked(function () use ($table, $name, $when) {
            if (!(bool) DB::scalar('SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = ?::regclass AND tgname = ?)', [$table, $name])) {
                DB::statement("CREATE TRIGGER {$name} BEFORE {$when} ON {$table} FOR EACH ROW EXECUTE FUNCTION {$name}()");
            }
        });
    }

    /** As locked() of 2027_01_19_100100. */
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
