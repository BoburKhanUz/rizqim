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
     * Phase 9, C0-S1 (plan 3.1 and 5). Both tables are platform-level: no store_id, not under row-level security;
     * RevisionMap: NONE. They hold nothing but the account's own sign-in bookkeeping and go with the users row.
     *
     * device_account_links: the app installs an account has signed in from ("known devices"): the SHA-256 of the
     * install's `device.uuid`, never the uuid. A sign-in from a known device is not asked to confirm again;
     * revoked_at: forgotten ("this was not me", a phone change).
     *
     * sign_in_notices: "your account was signed in to from a new device" (30 days, customer-app:prune). public_id
     * (16 random bytes, base64url) is what the app and the bot button carry; telegram_message_id: the bot message
     * that is edited once the notice is answered.
     *
     * New, empty tables: the only lock on an existing table is the foreign keys' brief one on users and devices,
     * taken under a short lock_timeout and tried again.
     */
    public function up(): void
    {
        if (!Schema::hasTable('device_account_links')) {
            $this->locked(function () {
                Schema::create('device_account_links', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                    $table->char('device_uuid_hash', 64);
                    // The devices row of the session that install was given (a phone change keeps the caller's install)
                    $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
                    $table->timestamp('first_seen_at');
                    $table->timestamp('last_seen_at');
                    $table->timestamp('revoked_at')->nullable();
                    $table->unique(['user_id', 'device_uuid_hash']);
                    // A session that ends forgets its install by the devices row; deleting a devices row looks for it here
                    $table->index('device_id');
                });
            });
        }

        if (!Schema::hasTable('sign_in_notices')) {
            $this->locked(function () {
                Schema::create('sign_in_notices', function (Blueprint $table) {
                    $table->id();
                    $table->char('public_id', 22)->unique();
                    $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                    $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
                    $table->string('device_name', 100)->nullable();
                    $table->string('platform', 32)->nullable();
                    $table->bigInteger('telegram_message_id')->nullable();
                    $table->timestamp('created_at');
                    $table->timestamp('answered_at')->nullable();
                    $table->string('answer', 8)->nullable();
                    $table->index(['user_id', 'answered_at']);
                    // Deleting a devices row (ON DELETE SET NULL) looks for it here
                    $table->index('device_id');
                });
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_in_notices');
        Schema::dropIfExists('device_account_links');
    }

    /**
     * One step under a short lock_timeout, tried again on a lock timeout (55P03) for up to a minute in all.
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
