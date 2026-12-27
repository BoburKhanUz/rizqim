<?php

namespace App\Domain\Courier\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 7, K1-S0: `courier.envelope`, the first middleware of /courier/* and /dispatch/*. The API's common refusals
 * (the permission middleware's 403, the rate limit's 429) carry `data: []`; on these routes an empty `data` of a
 * refusal is the object `{}`, as every other refusal's `data` is an object: a typed client (Dart) reads one kind.
 * A success is left alone (GET /dispatch/couriers/live answers a list).
 */
class CourierEnvelope
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($response instanceof JsonResponse && $response->getStatusCode() >= 400) {
            $body = $response->getData();
            if ($body instanceof \stdClass && ($body->data ?? null) === []) {
                $body->data = new \stdClass();
                $response->setData($body);
            }
        }

        return $response;
    }
}
