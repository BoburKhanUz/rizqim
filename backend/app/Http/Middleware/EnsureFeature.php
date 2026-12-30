<?php

namespace App\Http\Middleware;

use App\Features\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 7 (docs/PHASE7_PLAN.md 4, 7): `feature:<flag>` (a name of App\Features\Features), after the auth middleware:
 * the caller's store (the user's, or the paired terminal's) has the flag on, else 403 with `data.reason`
 * `<flag>_off` (`feature:courier_app` answers `courier_app_off`). A caller without a store gets the flag's default.
 *
 * The check only reads (Features::enabledFor): a store whose flag nobody touched gets no row for asking.
 */
class EnsureFeature
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string $flag): Response
    {
        if (!array_key_exists($flag, Features::FLAGS)) {
            throw new \InvalidArgumentException("Unknown feature flag [{$flag}] on a route.");
        }

        $caller = $request->user() ?? $request->user('device');
        // The store BindTenant binds for the caller: a staff member's or a terminal's, never a customer's row that
        // still carries a store id
        $storeId = BindTenant::storeOf($caller);

        if (!Features::enabledFor($flag, $storeId)) {
            return response()->json([
                'success' => false,
                'message' => "Bu imkoniyat restoraningiz uchun yoqilmagan.",
                'data' => ['reason' => self::reason($flag)],
            ], 403);
        }

        return $next($request);
    }

    public static function reason(string $flag): string
    {
        return str_replace('-', '_', $flag) . '_off';
    }
}
