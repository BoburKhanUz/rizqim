<?php

namespace App\Jobs;

use App\Domain\Courier\Notify\CashNotices;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Phase 7, K2-FN: looks again at the open notices about the couriers' cash of a store: a till that opened takes the money
 * itself, and where none is open any more the button is back (CashAsks). Queued by the opening and the closing of a shift
 * (CourierServiceProvider). Tried once: the hourly sweep makes up for one that failed.
 */
class ReviewCashNotices implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $storeId) {}

    public function handle(CashNotices $notices): void
    {
        $notices->accountChanged($this->storeId);
    }
}
