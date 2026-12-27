<?php

namespace App\Services\Order;

use App\Support\Money;

/**
 * Audit au4 F5: POST /orders was sent with the total the customer confirmed (`expected_total`), and the server prices
 * the order differently now (a price, the packaging, the promo code or the delivery fee changed since the preview).
 * Nothing is placed: a 422 with `code` and `data.reason` total_changed and the current total in `data.total`.
 */
class OrderTotalChangedException extends \RuntimeException
{
    public const CODE = 'total_changed';

    public function __construct(public readonly Money $total)
    {
        parent::__construct("Buyurtma summasi o'zgardi. Yangi summani tekshirib, buyurtmani qayta tasdiqlang.");
    }
}
