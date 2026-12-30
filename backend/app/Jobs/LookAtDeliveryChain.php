<?php

namespace App\Jobs;

use App\Domain\Fleet\Chain\DeliveryChain;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Looks at one order a RIZQIM courier is looked for, or waited for, at the second something is due of it (DeliveryChain): the
 * minute of `fleet:tick` is too coarse for an offer of 40 seconds. Says nothing of what is due: the row does. Run twice, late or
 * never, it changes nothing that the row does not say.
 */
class LookAtDeliveryChain implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** `fleet:tick` is the second try */
    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public int $storeId, public int $orderId) {}

    public function handle(DeliveryChain $chain): void
    {
        $chain->look($this->storeId, $this->orderId);
    }
}
