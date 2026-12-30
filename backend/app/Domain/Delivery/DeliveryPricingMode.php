<?php

namespace App\Domain\Delivery;

/**
 * How a store prices its own deliveries (`stores.delivery_pricing_mode`, docs/ZONES.md "Narx usuli"). Which of them is in
 * force for a store is DeliveryPricing::modeOf's answer alone, never the column's.
 */
enum DeliveryPricingMode: string
{
    /** One fee for the whole store (payment_settings.delivery_fee), within the branches' radius */
    case SINGLE = 'single';
    /** The drawn zones, each with its own price */
    case ZONES = 'zones';
    /** By the kilometre: the tariff of the branch that cooks (DistanceFee), within the branches' radius */
    case DISTANCE = 'distance';
}
