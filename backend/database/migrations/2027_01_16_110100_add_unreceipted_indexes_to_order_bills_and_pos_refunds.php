<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    // Built and dropped CONCURRENTLY
    public $withinTransaction = false;

    private const BILLS = 'order_bills_unreceipted_index';

    private const REFUNDS = 'pos_refunds_unreceipted_index';

    /**
     * The few bills and refunds whose receipt was never asked of the provider (App\Domain\Pos\Billing\MissingReceipts, the
     * same conditions): read by a schedule and, every minute, by RIZQIM's fiscal failures check.
     */
    public function up(): void
    {
        ConcurrentIndex::create(self::BILLS, 'order_bills', ['id'], "status in ('open', 'printed') and fiscal_status in ('pending', 'failed') and fiscal_receipt_uuid is null");
        ConcurrentIndex::create(self::REFUNDS, 'pos_refunds', ['id'], "fiscal_receipt_uuid is null and bill_id is not null and coalesce(fiscal_status, 'pending') in ('pending', 'failed')");
    }

    public function down(): void
    {
        ConcurrentIndex::drop(self::REFUNDS, 'pos_refunds');
        ConcurrentIndex::drop(self::BILLS, 'order_bills');
    }
};
