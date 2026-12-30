<?php

namespace App\Domain\Fleet\Chain;

use App\Models\Order;

/**
 * Somebody who may bring an order of a store that chose RIZQIM: DeliveryChain asks them in turn. Another one (a delivery service of
 * a third party) is a class of this kind and a line in DeliveryChain::PROVIDERS, nothing else.
 *
 * What they were asked, and what came of it, is the order's one row in `deliveries`.
 */
interface DeliveryProvider
{
    /** deliveries.current_provider */
    public const RIZQIM = 'rizqim';

    public const STORE = 'store';

    public function name(): string;

    /** Why they are not to be asked for this order, or null. Under the order's lock: our own database alone. */
    public function refuses(Order $order): ?ChainReason;

    /** How long they may take to find somebody; null: nobody is looked for, the order is theirs. */
    public function seconds(): ?int;

    /**
     * It is their turn, or still is: called after the commit of that and again whenever the clock or a refusal says so, with no lock
     * held (this is where another service is called). Whoever cannot find anybody says so with DeliveryChain::pass().
     */
    public function request(Order $order): void;

    /** Takes back what somebody of theirs has accepted and not picked up; the order passes on. False: there is nothing to take back. */
    public function cancel(Order $order): bool;
}
