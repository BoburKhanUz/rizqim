<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    // Built and dropped CONCURRENTLY
    public $withinTransaction = false;

    private const NAME = 'payments_refund_by_hand_index';

    /**
     * L wave: payments whose refund by hand was decided and not settled yet (App\Services\Payment\StoreOwnRefund::openByHand,
     * the same condition): the till's list of cash to give back and RIZQIM's list of refunds still owed. Few rows at a time.
     */
    public function up(): void
    {
        ConcurrentIndex::create(self::NAME, 'payments', ['store_id', 'order_id'], "status = 'paid' AND (payload->>'manual_refund_required' = 'true' OR payload->>'manual_refund_approved' IS NOT NULL) AND payload->>'manual_refund_settled' IS NULL");
    }

    public function down(): void
    {
        ConcurrentIndex::drop(self::NAME, 'payments');
    }
};
