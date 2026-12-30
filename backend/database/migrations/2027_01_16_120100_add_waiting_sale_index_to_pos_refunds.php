<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    // Built and dropped CONCURRENTLY
    public $withinTransaction = false;

    private const WAITING = 'pos_refunds_waiting_sale_index';

    /** The few refunds whose receipt waits for their sale's (App\Domain\Pos\Billing\MissingReceipts, the same condition). */
    public function up(): void
    {
        ConcurrentIndex::create(self::WAITING, 'pos_refunds', ['bill_id'], "fiscal_status = 'waiting_sale'");
    }

    public function down(): void
    {
        ConcurrentIndex::drop(self::WAITING, 'pos_refunds');
    }
};
