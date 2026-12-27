<?php

namespace App\Domain\Courier\Contracts;

use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Models\Delivery;
use App\Models\Order;

/**
 * Phase 7, wave K1 (docs/PHASE7_PLAN.md Z4, Z5, 7.3 "Kod"; K1-S1 implements and binds it in CourierServiceProvider):
 * the customer's hand-over code. The code is HMAC(config courier.confirmation.code_key, order uuid) mod 10^digits: it
 * is computed, never stored, never logged and never sent to the courier (no answer of /courier/* or /dispatch/*
 * carries it; no journal payload either).
 *
 * Callers: the sync handler (K1-S1, the `delivered` op), POST /orders/{uuid}/complete and the customer's order
 * answers (K1-S2: optional `code`; `delivery_code`).
 */
interface DeliveryConfirmation
{
    /** What a delivery picked up now in this store will ask for (courier_settings.confirmation). */
    public function mode(int $storeId): ConfirmationMode;

    /**
     * The code the customer is shown (`delivery_code` of their order while it is on the way), zero-padded; null
     * unless the order's delivery is in code mode (deliveries.confirm_mode, copied from the store's setting when the
     * delivery was created) and not final.
     */
    public function codeFor(Order $order): ?string;

    /**
     * Checks $code for a hand-over. Mode none: always passed. Mode code: no code is `required`; a wrong one counts
     * (deliveries.code_attempts, one counter for sync and /complete together) and is `invalid` with the tries left,
     * `locked` from the fifth on (config courier.confirmation.max_attempts) and for every later try, right or wrong;
     * a right one passes.
     *
     * Call it inside the order's lock (OrderStatusService::locked() or a tracker hook): it writes the counter on
     * $delivery and saves it, nothing else (the caller journals a CODE_REJECTED event and decides what an OFFLINE
     * wrong code means: Z5 applies it as delivered and disputed).
     */
    public function verify(Delivery $delivery, ?string $code): CodeCheck;
}
