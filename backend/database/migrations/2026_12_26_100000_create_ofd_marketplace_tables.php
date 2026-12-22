<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The tables are created in a short transaction of their own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /** As TenantRls::POLICY when this migration was written (a migration does not follow later changes of the code) */
    private const POLICY = "store_id = nullif(current_setting('app.store_id', true), '')::bigint";

    private ?float $retryUntil = null;

    /**
     * Wave F step A (docs/fiscal/ofd, design 5.3): RIZQIM's own marketplace receipts sent straight to the OFD
     * (App\Domain\Fiscal\Ofd). Off by default (OFD_MARKETPLACE_ENABLED).
     *
     * - ofd_terminals (platform): one row per virtual fiscal module (VFM) certificate. `terminal_id` is the VFM serial
     *   (the certificate's CN), `key_name` the file name of its private key in OFD_MARKETPLACE_KEY_DIR (the key itself
     *   is never in the database), `last_receipt_seq` the last ReceiptSeq handed out. At most one `active` row per
     *   environment (partial unique index). No store data, not under the tenant policy.
     * - ofd_marketplace_receipts (tenant): the send journal, one row per receipt and number: what was signed
     *   (`request_json`, byte for byte), the OFD's answer, and the tiyin totals the daily report adds up.
     *   UNIQUE (terminal_id, receipt_seq): a number is never handed out twice; at most one `allocated` row per receipt
     *   (partial unique index). store_id NOT NULL, under the policy
     *   `tenant` (TenantRls::TABLES). `request_json` may hold the buyer's phone (ExtraInfo.PhoneNumber): it is the
     *   fiscal document as sent and is kept as long as the receipt.
     * - ofd_daily_reports (platform): one row per VFM and Tashkent day (DReportInfo).
     *
     * New, empty tables with no foreign key (the journal names its receipt by uuid: fiscal_receipts is partitioned by
     * month): no lock is taken on any existing table. The creates still run with the usual short lock wait and retry.
     * Can be run again (a table that exists is left alone).
     */
    public function up(): void
    {
        if (!Schema::hasTable('ofd_terminals')) {
            $this->locked(function () {
                Schema::create('ofd_terminals', function (Blueprint $table) {
                    $table->id();
                    $table->string('environment', 16);
                    $table->string('terminal_id', 32)->unique();
                    $table->text('certificate_pem');
                    $table->string('fingerprint', 64)->unique();
                    $table->string('key_name', 64);
                    $table->timestamp('not_before');
                    $table->timestamp('not_after');
                    $table->unsignedBigInteger('last_receipt_seq')->default(0);
                    $table->string('status', 16)->default('standby');
                    $table->timestamp('activated_at')->nullable();
                    $table->timestamp('retired_at')->nullable();
                    // The OFD answered code 5 (signature / certificate refused) for this VFM; cleared by the next accepted receipt
                    $table->timestamp('signature_rejected_at')->nullable();
                    $table->timestamps();
                });

                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("CREATE UNIQUE INDEX ofd_terminals_one_active_index ON ofd_terminals (environment) WHERE status = 'active'");
                }
            });
        }

        if (!Schema::hasTable('ofd_marketplace_receipts')) {
            $this->locked(function () {
                Schema::create('ofd_marketplace_receipts', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('store_id');
                    $table->uuid('fiscal_receipt_uuid');
                    $table->string('terminal_id', 32);
                    $table->unsignedBigInteger('receipt_seq');
                    $table->timestamp('receipt_time');
                    // ReceiptType: 0 sale / refund, 1 advance, 2 credit
                    $table->smallInteger('kind')->default(0);
                    $table->boolean('is_refund')->default(false);
                    $table->unsignedBigInteger('cash')->default(0);
                    $table->unsignedBigInteger('card')->default(0);
                    $table->unsignedBigInteger('vat')->default(0);
                    $table->text('request_json');
                    $table->jsonb('response')->nullable();
                    $table->string('status', 16)->default('allocated');
                    $table->unsignedInteger('sends')->default(0);
                    // A send whose outcome is unknown (set when the request leaves, cleared by its answer): the OFD may
                    // hold this number already
                    $table->boolean('uncertain')->default(false);
                    // Sticky: a send of this number once got no usable answer and no acceptance followed. Stays
                    // through a later refusal (status `rejected`, `uncertain` false): the OFD may hold the number, so
                    // the row is only ever sent again as it is and its sale is never built again
                    $table->boolean('may_be_registered')->default(false);
                    $table->timestamps();

                    $table->unique(['terminal_id', 'receipt_seq']);
                    $table->index(['store_id', 'fiscal_receipt_uuid']);
                    // The daily report: a VFM's accepted receipts of one day
                    $table->index(['terminal_id', 'status', 'receipt_time']);
                });

                if (DB::getDriverName() === 'pgsql') {
                    // One receipt holds at most one open number (two workers on one receipt cannot both take one)
                    DB::statement("CREATE UNIQUE INDEX ofd_marketplace_receipts_one_open_index ON ofd_marketplace_receipts (fiscal_receipt_uuid) WHERE status = 'allocated'");
                    DB::statement('CREATE POLICY tenant ON ofd_marketplace_receipts USING (' . self::POLICY . ')');
                    DB::statement('ALTER TABLE ofd_marketplace_receipts ENABLE ROW LEVEL SECURITY');
                }
            });
        }

        if (!Schema::hasTable('ofd_daily_reports')) {
            $this->locked(function () {
                Schema::create('ofd_daily_reports', function (Blueprint $table) {
                    $table->id();
                    $table->string('terminal_id', 32);
                    $table->date('report_date');
                    $table->jsonb('totals');
                    $table->string('status', 16)->default('pending');
                    $table->jsonb('response')->nullable();
                    $table->unsignedInteger('attempts')->default(0);
                    $table->timestamp('sent_at')->nullable();
                    $table->timestamps();

                    $table->unique(['terminal_id', 'report_date']);
                });
            });
        }
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('ofd_daily_reports'));
        $this->locked(fn () => Schema::dropIfExists('ofd_marketplace_receipts'));
        $this->locked(fn () => Schema::dropIfExists('ofd_terminals'));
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
