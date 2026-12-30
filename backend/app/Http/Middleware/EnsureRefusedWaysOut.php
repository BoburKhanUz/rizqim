<?php

namespace App\Http\Middleware;

use App\Domain\Fiscal\RefusedWaysOut;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A route that exists only with config('fiscal.refused_ways_out') on: off, it answers as an unknown path does (404).
 * Listed after the auth and permission middleware and before the Idempotency-Key's, so a key is neither asked for nor
 * used by a path that is not there.
 */
class EnsureRefusedWaysOut
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!RefusedWaysOut::on()) {
            throw new NotFoundHttpException("The route {$request->path()} could not be found.");
        }

        return $next($request);
    }
}
