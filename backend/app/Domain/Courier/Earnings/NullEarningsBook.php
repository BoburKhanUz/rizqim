<?php

namespace App\Domain\Courier\Earnings;

use App\Domain\Courier\Contracts\CourierEarningsBook;
use App\Domain\Courier\Models\Delivery;
use App\Models\Order;

/**
 * Phase 7, K2-S0: no delivery earns anything yet (wave K1).
 */
final class NullEarningsBook implements CourierEarningsBook
{
    public function delivered(Order $order, Delivery $delivery): ?string
    {
        return null;
    }
}
