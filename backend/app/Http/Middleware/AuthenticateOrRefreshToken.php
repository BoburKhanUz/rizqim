<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /auth/logout: a signed-in caller as under `auth:sanctum`, or, when the bearer is missing or no longer valid, a
 * caller that sends the session's `refresh_token` in the body (an app whose access token ran out must still be able to
 * sign out: TokenController::logout). With neither, the 401 of `auth:sanctum`.
 */
class AuthenticateOrRefreshToken
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     *
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (auth('sanctum')->check()) {
            // As `auth:sanctum` does: the rest of the request reads the user from this guard
            auth()->shouldUse('sanctum');

            return $next($request);
        }

        $refresh = $request->input('refresh_token');
        if (!is_string($refresh) || $refresh === '' || strlen($refresh) > 200) {
            throw new AuthenticationException('Unauthenticated.', ['sanctum']);
        }

        return $next($request);
    }
}
