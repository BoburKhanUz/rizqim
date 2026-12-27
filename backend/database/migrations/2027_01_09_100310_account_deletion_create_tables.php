<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Each table is created in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    /**
     * Phase 9, C0-S3 (account deletion, plan 3.1 and 5). Both tables are platform-level: no store_id, not under
     * row-level security (TenantRlsInventoryTest lists only tables with a store_id); RevisionMap: NONE.
     *
     * account_deletion_requests — one row per request, kept for good, without personal data: who (the users row's
     * id, which stays after the erasure; phone_hmac, a keyed hash, only while it is pending), through what (`app`, `miniapp`, `admin`), when, and how it ended: `pending`
     * → `canceled` (taken back, or the person became staff) or `done` (erased at done_at). keshbek_forfeited is
     * filled at the execution: the sum of the forfeit records (keshbek_transfers, reason `forfeit`) of this request,
     * later ones included (keshbek that reached the erased row afterwards). One pending row per account (the partial
     * unique index): two requests at once cannot both be stored.
     *
     * erased_account_markers — what must outlive an erased account so that deleting and signing up again does not
     * wash it out (owner decision; "not mine" in the customer app leaves one too, without the debt): a debt (a negative keshbek balance), a ban from paying cash and the uses of
     * promo codes limited per customer. Found by either of two keyed hashes (HMAC-SHA256 under a key kept outside
     * the database, ACCOUNT_DELETION_MARKER_KEY): phone_hmac — of the phone the account had PROVED, telegram_hmac —
     * of its Telegram id. Each is nullable and unique, and a row has a key or is bound to an account (the CHECK); neither the number nor
     * the id is stored in plain; a row bound to an account may be left without a key when its key went on to
     * another account's row (the account keeps its ban and promo memory until the row expires). A later erasure of an account with the same key takes the earlier marker in
     * (ErasedAccountMarkers::leaveFor), so a key names one marker. debt_user_id — the erased users row that still
     * carries the debt (it is moved from there when the phone or the Telegram account comes back, and the column is
     * cleared then); applied_user_id — the new account the ban and the promo uses are bound to since.
     * expires_at: the ban's own end when the ban is all it holds, else 12 months (the period is the lawyer's to
     * confirm); the daily job deletes the row then.
     *
     * New, empty tables: the only lock on an existing table is the foreign keys' brief one on users, taken under a
     * short lock_timeout and tried again. The foreign keys are NO ACTION: a users row that a request or a marker
     * names is never hard-deleted (User::deleteOrRetire retires it instead).
     */
    public function up(): void
    {
        if (!Schema::hasTable('account_deletion_requests')) {
            $this->locked(function () {
                Schema::create('account_deletion_requests', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('user_id')->constrained('users');
                    $table->string('via', 16);
                    $table->string('state', 16)->default('pending');
                    $table->timestamp('requested_at');
                    $table->timestamp('execute_after');
                    $table->timestamp('canceled_at')->nullable();
                    $table->timestamp('done_at')->nullable();
                    // When the person was reminded in Telegram that the day is near (once per request)
                    $table->timestamp('reminded_at')->nullable();
                    // A due erasure that was held back (an open or owed order, a refund request, a complaint): the
                    // day it was first due. The 30-day limit of a hold and the "held too long" attention row count
                    // from it; execute_after then becomes the real day once it is fixed
                    $table->timestamp('postponed_from')->nullable();
                    // When the real day of a held erasure was fixed (execute_after) and announced to the person,
                    // two days ahead; cleared when it is held again
                    $table->timestamp('final_notice_at')->nullable();
                    // While pending: the marker's key (HMAC) of the phone the account proved, kept because the proof
                    // may move to another account during the wait; cleared when the request ends
                    $table->char('phone_hmac', 64)->nullable();
                    $table->decimal('keshbek_forfeited', 12, 2)->nullable();
                    $table->timestamps();

                    // The daily job: the pending requests that are due; the done ones of the last days
                    $table->index(['state', 'execute_after']);
                    $table->index(['state', 'done_at']);
                    $table->index('user_id');
                });
                DB::statement("CREATE UNIQUE INDEX account_deletion_requests_pending_unique ON account_deletion_requests (user_id) WHERE state = 'pending'");
            });
        }

        if (!Schema::hasTable('erased_account_markers')) {
            $this->locked(function () {
                Schema::create('erased_account_markers', function (Blueprint $table) {
                    $table->id();
                    $table->char('phone_hmac', 64)->nullable()->unique();
                    $table->char('telegram_hmac', 64)->nullable()->unique();
                    $table->decimal('debt', 12, 2)->default(0);
                    $table->foreignId('debt_user_id')->nullable()->constrained('users');
                    $table->timestamp('cash_ban_until')->nullable();
                    $table->jsonb('promo_ids')->nullable();
                    $table->foreignId('applied_user_id')->nullable()->constrained('users');
                    $table->timestamp('applied_at')->nullable();
                    // By which key the account it is bound to came: phone | telegram | both (support's clear-marker
                    // lifts the binding only when the key it clears is the one the account came by)
                    $table->string('applied_by', 8)->nullable();
                    // The debt this marker moved onto applied_user_id's balance (what clear-marker may take off)
                    $table->decimal('carried', 12, 2)->default(0);
                    // applied_user_id's balance as the carried debt left it (less every later carry onto this row):
                    // with the keshbek records since applied_at it tells clear-marker how much of that debt still stands
                    $table->decimal('balance_after', 12, 2)->nullable();
                    // The marker this row was split from (null: itself). The rows of one origin are one person's
                    // memory: an account holds at most one of them. (Promo uses are told apart by the erased account
                    // that made them, inside promo_ids: {"u<users.id>": {"<promo id>": uses}}.)
                    $table->unsignedBigInteger('origin_id')->nullable();
                    $table->timestamp('expires_at');
                    $table->timestamps();

                    // The daily purge; the checkout's "is this account under a carried ban"
                    $table->index('expires_at');
                    $table->index('applied_user_id');
                });
                DB::statement('ALTER TABLE erased_account_markers ADD CONSTRAINT erased_account_markers_key_check CHECK (phone_hmac IS NOT NULL OR telegram_hmac IS NOT NULL OR applied_user_id IS NOT NULL)');
            });
        }
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('erased_account_markers'));
        $this->locked(fn () => Schema::dropIfExists('account_deletion_requests'));
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS in all, then it fails the migration.
     */
    private function locked(callable $step): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $step();

            return;
        }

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
                $this->retryUntil ??= microtime(true) + self::LOCK_RETRY_SECONDS;
                if ($e->getCode() !== '55P03' || microtime(true) >= $this->retryUntil) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
