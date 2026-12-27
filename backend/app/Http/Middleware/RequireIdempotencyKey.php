<?php

namespace App\Http\Middleware;

use App\Services\Idempotency\IdempotencyService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 7 (docs/PHASE7_PLAN.md 7, finding S-M4): `idempotency.required[:scope]`, after the auth middleware, on a
 * writing route whose repeat would do harm (the courier and dispatch routes: money, hand-overs). A request without an
 * Idempotency-Key is refused with 400 `idempotency_key_required`: EnsureIdempotency lets such a request through
 * unprotected. With a key it is EnsureIdempotency (IdempotencyService: a repeat replays the first answer, the same key
 * with another body is a 409), so a route lists this middleware alone. The scope is the one keys are unique in
 * (defaults to the route's method and URI). The API document marks the header required (App\OpenApi\
 * IdempotencyKeyHeader).
 */
class RequireIdempotencyKey
{
    public const ALIAS = 'idempotency.required';

    public const REASON = 'idempotency_key_required';

    public function __construct(
        protected IdempotencyService $idempotency,
    ) {}

    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        $key = $request->headers->get(IdempotencyService::HEADER);
        if ($key === null || trim($key) === '') {
            return response()->json([
                'success' => false,
                'message' => "Idempotency-Key sarlavhasi shart: har amal uchun yangi UUID, qayta yuborishda o'sha kalit.",
                'data' => ['reason' => self::REASON],
            ], 400);
        }

        // Without a caller IdempotencyService lets the request through unprotected (keys are per caller): never here.
        // The middleware is sorted after the auth middleware (bootstrap/app.php), so this is a route without one
        if (!$request->user() && !$request->user('device')) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.', 'data' => null], 401);
        }

        $scope ??= $request->getMethod() . ' ' . ($request->route()?->uri() ?? $request->path());

        return $this->idempotency->handle($request, mb_substr($scope, 0, 64), $next);
    }
}
