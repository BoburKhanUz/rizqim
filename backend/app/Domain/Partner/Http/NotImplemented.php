<?php

namespace App\Domain\Partner\Http;

use Illuminate\Http\JsonResponse;

/**
 * Phase 8, H2-S0: what a route of the frozen contract answers until H2-S3 builds it: 501 `not_implemented`, after the
 * route's guards and the body's validation. H2-I checks that no route answers it any more (NOT_BUILT of
 * tests/Feature/Partner/ContractRoutesTest must be empty by then).
 */
final class NotImplemented
{
    public static function response(): JsonResponse
    {
        return PartnerAnswer::refuse(501, 'not_implemented', "Bu yo'l hali qurilmagan.");
    }
}
