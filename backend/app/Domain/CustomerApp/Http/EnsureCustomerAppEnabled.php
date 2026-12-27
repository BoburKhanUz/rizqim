<?php

namespace App\Domain\CustomerApp\Http;

use App\Domain\CustomerApp\CustomerAppServiceProvider;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 9, C0-F (PHASE9 plan 6.1): `customer-app`, on every new route of the customer app but GET /app/config.
 * While `customer_app.enabled` is off the route answers 403 with `data.reason` `customer_app_off`. It is the first
 * middleware of its routes: a closed route looks at no token, counts no limit and reads no body.
 */
class EnsureCustomerAppEnabled
{
    public const REASON = 'customer_app_off';

    public const MESSAGE = 'Ilova orqali kirish hozircha yoqilmagan.';

    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!CustomerAppServiceProvider::enabled()) {
            return self::refusal();
        }

        return $next($request);
    }

    public static function refusal(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => self::MESSAGE, 'data' => ['reason' => self::REASON]], 403);
    }
}
