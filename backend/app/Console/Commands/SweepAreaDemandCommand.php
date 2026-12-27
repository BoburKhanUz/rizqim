<?php

namespace App\Console\Commands;

use App\Domain\AreaDemand\AreaDemandNotifier;
use Illuminate\Console\Command;

/**
 * Wave X7: the nightly safety net of "Do'kon ochilsa xabar bering": every open request is tested against the store
 * list of its point, and a customer whose point is served now is told (once). The usual path is the NotifyAreaDemand
 * job a branch or store change queues; this finds what that missed.
 */
class SweepAreaDemandCommand extends Command
{
    protected $signature = 'area-demand:sweep';

    protected $description = 'Tell the customers waiting for a store at a point that a store delivers to now';

    public function handle(AreaDemandNotifier $notifier): int
    {
        $closed = $notifier->sweep();
        $this->info("Area demand requests closed: {$closed}");

        return self::SUCCESS;
    }
}
