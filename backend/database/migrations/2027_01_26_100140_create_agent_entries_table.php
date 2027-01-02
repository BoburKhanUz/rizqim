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

    private const CHECKS = [
        'agent_entries_kind_check' => "kind IN ('opening', 'share', 'floor', 'correction')",
        'agent_entries_amount_check' => 'amount <> 0 AND amount = trunc(amount)',
        'agent_entries_month_check' => 'extract(day FROM counts_to) = 1',
        'agent_entries_share_check' => "(kind = 'share') = (order_id IS NOT NULL) AND (kind = 'share') = (percent IS NOT NULL) AND (kind NOT IN ('share', 'opening') OR place_id IS NOT NULL)",
        // Money a person wrote has their name and a reason, and no other money has
        'agent_entries_correction_check' => "(kind = 'correction') = (created_by IS NOT NULL) AND (kind = 'correction') = (reason IS NOT NULL) AND (kind = 'correction' OR dispute_id IS NULL)",
    ];

    /**
     * What RIZQIM's field agents earned, line by line, each `op_id` once. A mistake, a refund, a day late: an opposite or a further
     * line, never a change (a trigger). A line is in one payout at a time: `payout_id` is set while that list waits and is taken away
     * only when it was not approved; the payout is of the same agent and contract.
     *
     * `facts` names orders and customers by id, for the office; no name, phone or address is ever in it.
     *
     * A table of the platform, as agent_contracts. `order_id` has no key: orders is a table under a policy, and a key would lock a
     * store's row from the platform's side. New and empty; its foreign keys take a brief SHARE ROW EXCLUSIVE lock on agents,
     * agent_contracts, agent_places, users, agent_disputes and agent_payouts. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('agent_entries')) {
            $this->locked(function () {
                Schema::create('agent_entries', function (Blueprint $table) {
                    $table->id();
                    $table->string('op_id', 80)->unique();
                    $table->foreignId('agent_id')->constrained()->noActionOnDelete();
                    $table->foreignId('contract_id')->constrained('agent_contracts')->noActionOnDelete();
                    $table->foreignId('place_id')->nullable()->constrained('agent_places')->noActionOnDelete();
                    $table->unsignedBigInteger('order_id')->nullable();
                    $table->string('kind', 12);
                    // + = RIZQIM owes the agent
                    $table->decimal('amount', 12, 2);
                    // The day of Tashkent it is dated, and the 1st of the month it belongs to
                    $table->date('earned_on');
                    $table->date('counts_to');
                    $table->decimal('percent', 5, 2)->nullable();
                    $table->jsonb('facts')->nullable();
                    $table->string('reason', 300)->nullable();
                    $table->foreignId('created_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->foreignId('dispute_id')->nullable()->constrained('agent_disputes')->noActionOnDelete();
                    $table->foreignId('payout_id')->nullable()->constrained('agent_payouts')->noActionOnDelete();
                    $table->timestamp('created_at');

                    $table->index(['agent_id', 'earned_on']);
                    $table->index(['place_id', 'earned_on']);
                    $table->index('order_id');
                    $table->index('contract_id');
                    $table->index('payout_id');
                    $table->index('dispute_id');
                    $table->index('created_by');
                });
                DB::statement('CREATE INDEX agent_entries_free_index ON agent_entries (earned_on) WHERE payout_id IS NULL');
                foreach (self::CHECKS as $name => $check) {
                    DB::statement("ALTER TABLE agent_entries ADD CONSTRAINT {$name} CHECK ({$check})");
                }
            });
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION agent_entries_kept() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' AND NEW.payout_id IS NULL THEN
                    RETURN NEW;
                END IF;
                IF TG_OP = 'UPDATE' AND to_jsonb(NEW) - 'payout_id' = to_jsonb(OLD) - 'payout_id' THEN
                    IF NEW.payout_id IS NOT DISTINCT FROM OLD.payout_id THEN
                        RETURN NEW;
                    END IF;
                    IF OLD.payout_id IS NULL AND EXISTS (SELECT 1 FROM agent_payouts p JOIN agent_payout_lists l ON l.id = p.list_id
                        WHERE p.id = NEW.payout_id AND l.state = 'pending' AND p.agent_id = NEW.agent_id AND p.contract_id = NEW.contract_id) THEN
                        RETURN NEW;
                    END IF;
                    IF NEW.payout_id IS NULL AND EXISTS (SELECT 1 FROM agent_payouts p JOIN agent_payout_lists l ON l.id = p.list_id WHERE p.id = OLD.payout_id AND l.state <> 'approved') THEN
                        RETURN NEW;
                    END IF;
                END IF;
                RAISE EXCEPTION 'a % row is never changed: write an opposite one', TG_TABLE_NAME USING ERRCODE = 'check_violation';
            END;
            $$;
            SQL);
        $this->trigger('agent_entries', 'agent_entries_kept', 'INSERT OR UPDATE OR DELETE');
        $this->shutToTheTenantRole('agent_entries');
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('agent_entries'));
        DB::unprepared('DROP FUNCTION IF EXISTS agent_entries_kept()');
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
