<?php

namespace App\Domain\CustomerApp\Identity\Http;

use App\Domain\ClientErrors\ClientErrorLimits;
use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 9, C0-S1: the limit of the sign-in steps that carry a one-time token and no session (the approval poll,
 * decline, claim). Counted by the token: many phones share one address (a carrier's NAT, an office), and a limit by
 * address alone lets one of them hold the others back, or lets one token be hammered from many addresses. The
 * address keeps a wide ceiling of its own, so that junk tokens from one place still end somewhere.
 *
 * A minute's limits: `poll` 40 a token (the app asks every two or three seconds), 600 an address; `step` 10 a token,
 * 120 an address. Answered as any limit is: 429 with Retry-After.
 */
class LimitSignInSteps
{
    private const LIMITS = ['poll' => [40, 600], 'step' => [10, 120]];

    public function handle(Request $request, Closure $next, string $kind = 'step'): Response
    {
        [$perToken, $perAddress] = self::LIMITS[$kind] ?? self::LIMITS['step'];

        $this->count("sign-in-{$kind}:address:" . ClientErrorLimits::ipKey((string) $request->ip()), $perAddress);

        $token = $request->input('approval_token') ?? $request->input('claim_token');
        if (is_string($token) && $token !== '') {
            $this->count("sign-in-{$kind}:token:" . hash('sha256', $token), $perToken);
        }

        return $next($request);
    }

    /**
     * @throws ThrottleRequestsException
     */
    private function count(string $key, int $max): void
    {
        // Counted with an atomic increment, so parallel requests cannot go past the limit
        if (RateLimiter::hit($key, 60) > $max) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => max(1, RateLimiter::availableIn($key))]);
        }
    }
}
