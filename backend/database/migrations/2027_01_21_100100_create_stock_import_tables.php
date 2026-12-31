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
     * Entering a stock receipt from a photo (App\Domain\StockPhoto, docs/STOCK_PHOTO.md): an import, its photos, and what a
     * store calls its goods on paper. A store's rows: NOT NULL store_id, under the policy `tenant` (TenantRls::TABLES), every
     * key ON DELETE NO ACTION.
     *
     * Three new tables; the foreign keys take a brief SHARE ROW EXCLUSIVE lock on the tables they point to, waited for at most
     * half of deadlock_timeout and tried again. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('stock_imports')) {
            $this->locked(function () {
                Schema::create('stock_imports', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->constrained()->noActionOnDelete();
                    // The bozorlik expense it was started from
                    $table->foreignId('cash_movement_id')->nullable()->constrained('cash_movements')->noActionOnDelete();
                    // What applying it made
                    $table->foreignId('stock_receipt_id')->nullable()->constrained('stock_receipts')->noActionOnDelete();
                    $table->foreignId('created_by')->nullable()->constrained('users')->noActionOnDelete();
                    // null: open; applied | discarded. Reading, ready and failed follow from the photos
                    $table->string('closed', 16)->nullable();
                    $table->timestamp('closed_at')->nullable();
                    $table->jsonb('result')->nullable();
                    $table->timestamps();

                    // The day's limits: of the store, and of the platform
                    $table->index(['store_id', 'created_at']);
                    $table->index('created_at');
                    $table->index('branch_id');
                    $table->index('cash_movement_id');
                    $table->index('stock_receipt_id');
                });
                // A person's own list: one who left a paper unfinished stops nobody else in the branch
                DB::statement('CREATE UNIQUE INDEX stock_imports_one_open ON stock_imports (branch_id, created_by) WHERE closed IS NULL');
                DB::statement("ALTER TABLE stock_imports ADD CONSTRAINT stock_imports_closed_check CHECK (closed IN ('applied', 'discarded') AND closed_at IS NOT NULL OR closed IS NULL AND closed_at IS NULL)");
            });
        }

        if (!Schema::hasTable('stock_import_photos')) {
            $this->locked(function () {
                Schema::create('stock_import_photos', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('stock_import_id')->constrained()->noActionOnDelete();
                    $table->unsignedSmallInteger('n');
                    $table->string('status', 16)->default('reading');
                    $table->string('reason', 16)->nullable();
                    // null: the picture is deleted
                    $table->string('path')->nullable();
                    // SHA-256 of the picture: the same one twice is the same paper twice
                    $table->char('picture_hash', 64);
                    $table->unsignedInteger('width');
                    $table->unsignedInteger('height');
                    $table->jsonb('paper')->nullable();
                    $table->jsonb('usage')->nullable();
                    $table->timestamp('started_at')->nullable();
                    $table->timestamp('finished_at')->nullable();
                    // Replaced by another photo of the same n, or left out
                    $table->timestamp('left_at')->nullable();
                    $table->timestamps();

                    $table->index(['store_id', 'picture_hash']);
                    $table->index('stock_import_id');
                });
                DB::statement('CREATE UNIQUE INDEX stock_import_photos_place ON stock_import_photos (stock_import_id, n) WHERE left_at IS NULL');
                // The last start on the platform: whether the line of photos moves (App\Domain\Ai\PhotoLine)
                DB::statement('CREATE INDEX stock_import_photos_started ON stock_import_photos (started_at) WHERE started_at IS NOT NULL');
                // The daily removal of old pictures
                DB::statement('CREATE INDEX stock_import_photos_kept ON stock_import_photos (created_at) WHERE path IS NOT NULL');
            });
        }

        if (!Schema::hasTable('stock_paper_names')) {
            $this->locked(function () {
                Schema::create('stock_paper_names', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    // NameKey of the name as printed
                    $table->string('name_key');
                    $table->foreignId('ingredient_id')->constrained()->noActionOnDelete();
                    // What it was counted in: kg | l | piece | bunch
                    $table->string('unit', 8);
                    // Base units in one sack or box, and which of them: a sack of 25 kg says nothing about a box
                    $table->decimal('pack_each', 16, 6)->nullable();
                    $table->string('pack_unit', 8)->nullable();
                    // Kilograms (litres) in one piece or bunch, and which of the two
                    $table->decimal('piece_each', 16, 6)->nullable();
                    $table->string('piece_unit', 8)->nullable();
                    $table->timestamps();

                    $table->unique(['store_id', 'name_key']);
                    $table->index('ingredient_id');
                });
                DB::statement('ALTER TABLE stock_paper_names ADD CONSTRAINT stock_paper_names_each_check CHECK ((pack_each IS NULL OR pack_each > 0) AND (piece_each IS NULL OR piece_each > 0) '
                    . 'AND (pack_each IS NULL) = (pack_unit IS NULL) AND (piece_each IS NULL) = (piece_unit IS NULL))');
            });
        }

        $this->locked(function () {
            foreach (['stock_imports', 'stock_import_photos', 'stock_paper_names'] as $table) {
                if (!(bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_policy WHERE polrelid = ?::regclass AND polname = 'tenant')", [$table])) {
                    DB::statement("CREATE POLICY tenant ON {$table} USING (" . self::POLICY . ')');
                }
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            }
        });
    }

    public function down(): void
    {
        foreach (['stock_paper_names', 'stock_import_photos', 'stock_imports'] as $table) {
            $this->locked(fn () => Schema::dropIfExists($table));
        }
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
