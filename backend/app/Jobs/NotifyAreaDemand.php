<?php

namespace App\Jobs;

use App\Domain\AreaDemand\AreaDemandNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Wave X7: a store's delivery area may have grown (a branch created, moved, widened or resumed; the store went
 * live): the customers waiting for a store at a point it now covers are told once (AreaDemandNotifier::forStore).
 *
 * Queued by App\Domain\AreaDemand\AreaDemandServiceProvider after commit, only while somebody waits (a cache flag).
 * One pending job per store (a form saved several times queues one); the lock is released when the job starts, so a
 * change made while it runs queues the next one. Idempotent: a request is claimed before its message is sent.
 * Whatever this misses (a bulk update without model events, a lost queue or flag) the nightly `area-demand:sweep`
 * finds.
 */
class NotifyAreaDemand implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public int $uniqueFor = 600;

    public function __construct(public int $storeId) {}

    public function uniqueId(): string
    {
        return (string) $this->storeId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(AreaDemandNotifier $notifier): void
    {
        $notifier->forStore($this->storeId);
    }
}
