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

    /** As StopListHistory::ranOut(): the reason is free text (the capitals a C locale does not lower are written out) */
    private const RAN_OUT = 'tuga|qolma|[зЗ]аконч|[кК]онч|[нН]ет в нал|sold ?out|ran out|run out|out of|no stock';

    private const TIME_ENDED = 'muddat|vaqt|smena|[сС]рок|[вВ]рем|[сС]мен|expir|shift|time';

    /** As TenantRls::POLICY when this migration was written (a migration does not follow later changes of the code) */
    private const POLICY = "store_id = nullif(current_setting('app.store_id', true), '')::bigint";

    /**
     * When a dish was off sale: one row per time something was on a branch's stop-list (App\Services\Catalog\StopListHistory),
     * which keeps only what is stopped now. `ended_at` null: it still is, or `until` has passed. `product_ids`: the dishes a
     * stopped ingredient closed. `ran_out` false: it was stopped for another reason than running out. `entry_id` and
     * `subject_id` are ids without a foreign key: the history outlives both.
     *
     * NOT NULL store_id, under the policy `tenant` (TenantRls::TABLES), every key ON DELETE NO ACTION (a branch without
     * orders is deleted with its rows: BranchService::delete). Rows are kept StopListHistory::KEEP_DAYS days after they ended.
     *
     * What is stopped now is copied in with its created_at; what came before is not known and never guessed. A new table;
     * the foreign keys take a brief SHARE ROW EXCLUSIVE lock on stores and branches, waited for at most half of
     * deadlock_timeout and tried again. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('stop_list_history')) {
            $this->locked(function () {
                Schema::create('stop_list_history', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->constrained()->noActionOnDelete();
                    $table->unsignedBigInteger('entry_id');
                    $table->string('subject_type', 16);
                    $table->unsignedBigInteger('subject_id');
                    $table->jsonb('product_ids')->nullable();
                    $table->boolean('ran_out')->default(true);
                    $table->timestamp('started_at');
                    $table->timestamp('until')->nullable();
                    $table->timestamp('ended_at')->nullable();

                    $table->index('store_id');
                    // The rows of a branch that touch one day (DaySales), and the ones old enough to go
                    $table->index(['branch_id', 'started_at']);
                    $table->index('ended_at');
                });
                DB::statement('CREATE UNIQUE INDEX stop_list_history_open_unique ON stop_list_history (entry_id) WHERE ended_at IS NULL');
                DB::statement('CREATE POLICY tenant ON stop_list_history USING (' . self::POLICY . ')');
                DB::statement('ALTER TABLE stop_list_history ENABLE ROW LEVEL SECURITY');
            });
        }

        $this->locked(fn () => DB::table('stop_list_history')->insertUsing(
            ['store_id', 'branch_id', 'entry_id', 'subject_type', 'subject_id', 'product_ids', 'ran_out', 'started_at', 'until'],
            DB::table('stop_list_entries as e')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('stop_list_history as h')->whereColumn('h.entry_id', 'e.id'))
                ->selectRaw("e.store_id, e.branch_id, e.id, e.subject_type, e.subject_id, case when e.subject_type = 'ingredient' then "
                    . "(select coalesce(jsonb_agg(p.product_id order by p.product_id), '[]'::jsonb) from product_ingredients p where p.ingredient_id = e.subject_id and p.is_critical) end, "
                    . "(e.reason is null or (lower(e.reason) ~ ? and lower(e.reason) !~ ?)), "
                    . "coalesce(e.created_at, e.updated_at, ?::timestamp), e.until", [self::RAN_OUT, self::TIME_ENDED, now()->utc()->format('Y-m-d H:i:s')])
                ->orderBy('e.id'),
        ));
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('stop_list_history'));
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
