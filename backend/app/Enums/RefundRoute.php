<?php

namespace App\Enums;

/**
 * How the money of a cancelled order goes back to the customer (App\Services\Payment\RefundPlan), the one that asks
 * least of the store first.
 */
enum RefundRoute: string
{
    /** Nothing was paid, or nothing of it is left. */
    case NONE = 'none';
    /** Keshbek: back on the customer's balance at once. */
    case BALANCE = 'balance';
    /** The provider gives it back by itself (Paylov's payment/cancel). */
    case PROVIDER_AUTO = 'provider_auto';
    /** Somebody has to give it back by hand. */
    case MANUAL = 'manual';
    /** By hand too, and from the store's own provider account: RIZQIM holds none of it (StoreOwnRefund). */
    case STORE_OWN = 'store_own';

    /** The one of the two that asks more of the store. */
    public function heavier(self $other): self
    {
        $order = self::cases();

        return array_search($other, $order, true) > array_search($this, $order, true) ? $other : $this;
    }
}
