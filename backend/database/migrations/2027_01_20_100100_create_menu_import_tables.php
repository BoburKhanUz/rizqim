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
     * Entering a menu from photos (App\Domain\MenuPhoto, docs/MENU_PHOTO.md): an import and its photos. A store's rows:
     * NOT NULL store_id, under the policy `tenant` (TenantRls::TABLES), every key ON DELETE NO ACTION.
     *
     * Two new tables; the foreign keys take a brief SHARE ROW EXCLUSIVE lock on stores, waited for at most half of
     * deadlock_timeout and tried again. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('menu_imports')) {
            $this->locked(function () {
                Schema::create('menu_imports', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    // null: open; applied | discarded. Reading, ready and failed follow from the photos
                    $table->string('closed', 16)->nullable();
                    $table->timestamp('closed_at')->nullable();
                    $table->jsonb('result')->nullable();
                    $table->timestamps();

                    // The day's limits: of the store, and of the platform
                    $table->index(['store_id', 'created_at']);
                    $table->index('created_at');
                });
                DB::statement('CREATE UNIQUE INDEX menu_imports_one_open ON menu_imports (store_id) WHERE closed IS NULL');
                DB::statement("ALTER TABLE menu_imports ADD CONSTRAINT menu_imports_closed_check CHECK (closed IN ('applied', 'discarded') AND closed_at IS NOT NULL OR closed IS NULL AND closed_at IS NULL)");
            });
        }

        if (!Schema::hasTable('menu_import_photos')) {
            $this->locked(function () {
                Schema::create('menu_import_photos', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('menu_import_id')->constrained()->noActionOnDelete();
                    $table->unsignedSmallInteger('n');
                    $table->string('status', 16)->default('reading');
                    $table->string('reason', 16)->nullable();
                    // null: the picture is deleted
                    $table->string('path')->nullable();
                    $table->unsignedInteger('width');
                    $table->unsignedInteger('height');
                    $table->jsonb('dishes')->nullable();
                    $table->jsonb('usage')->nullable();
                    $table->timestamp('started_at')->nullable();
                    $table->timestamp('finished_at')->nullable();
                    // Replaced by another photo of the same n, or left out
                    $table->timestamp('left_at')->nullable();
                    $table->timestamps();

                    $table->index('store_id');
                    $table->index('menu_import_id');
                });
                DB::statement('CREATE UNIQUE INDEX menu_import_photos_place ON menu_import_photos (menu_import_id, n) WHERE left_at IS NULL');
                // The last start on the platform: whether the line of photos moves (App\Domain\Ai\PhotoLine)
                DB::statement('CREATE INDEX menu_import_photos_started ON menu_import_photos (started_at) WHERE started_at IS NOT NULL');
                // The daily removal of old pictures
                DB::statement('CREATE INDEX menu_import_photos_kept ON menu_import_photos (created_at) WHERE path IS NOT NULL');
            });
        }

        $this->locked(function () {
            foreach (['menu_imports', 'menu_import_photos'] as $table) {
                if (!(bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_policy WHERE polrelid = ?::regclass AND polname = 'tenant')", [$table])) {
                    DB::statement("CREATE POLICY tenant ON {$table} USING (" . self::POLICY . ')');
                }
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            }
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('menu_import_photos'));
        $this->locked(fn () => Schema::dropIfExists('menu_imports'));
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
