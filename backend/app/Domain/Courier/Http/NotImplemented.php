<?php

namespace App\Domain\Courier\Http;

use Illuminate\Http\JsonResponse;

/**
 * Phase 7, K1-S0: what a route of the frozen contract answers until its owner builds it (K1-S1: /courier/*, K1-S2:
 * /dispatch/*; K2-S3, S3T and S4: the couriers' cash and earnings): 501 `not_implemented`, after the route's guards and
 * the body's validation. K1-I and K2-I check that no route answers it any more (NOT_BUILT of
 * tests/Feature/Courier/ContractRoutesTest and of CashTillContractTest must be empty by then).
 */
final class NotImplemented
{
    public const REASON = 'not_implemented';

    public const MESSAGE = "Bu yo'l hali qurilmagan.";

    public static function response(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => self::MESSAGE,
            'data' => ['reason' => self::REASON],
        ], 501);
    }
}
