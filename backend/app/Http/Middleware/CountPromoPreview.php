<?php

namespace App\Http\Middleware;

use App\Support\RedisAway\StandIn;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Review of audit au4: POST /orders/preview prices a cart with its `promo_code`, so it also says whether a code is
 * valid, and it may be asked 60 times a minute (the cart asks again on every change) while POST /promo/validate
 * allows 20. A preview that checks a code therefore counts against the SAME limit as /promo/validate (the `promo`
 * rate limiter, its very counter).
 *
 * What counts is a preview that brings another code than the caller's last one. The cart's own traffic is one applied
 * code sent again and again with every change of the lines: that is one check (two with the /promo/validate that
 * applied it), however often it is asked. Guessing is a new code each time: every request counts.
 *
 * Over the limit the preview is not priced with the code: it is refused on the `promo_code` field (422), the answer
 * the cart already handles by dropping the code and saying why, after which its preview without a code works. The
 * answer is the same for a valid and an invalid code. A preview without a code is never touched.
 */
class CountPromoPreview
{
    /** The named limiter of POST /promo/validate (AppServiceProvider) */
    private const LIMITER = 'promo';

    /** How long the caller's last code is remembered: longer than a cart is left open between two changes */
    private const REMEMBER_SECONDS = 3600;

    public function handle(Request $request, Closure $next): Response
    {
        $code = $request->input('promo_code');
        $code = is_string($code) ? mb_strtoupper(trim($code)) : '';
        if ($code === '') {
            return $next($request);
        }

        $limit = $this->limit($request);
        if ($limit === null) {
            return $next($request);
        }

        $lastKey = 'promo-preview-last:' . sha1($limit->key);
        $fingerprint = sha1($code);
        if (StandIn::memory()->get($lastKey) === $fingerprint) {
            StandIn::memory()->put($lastKey, $fingerprint, self::REMEMBER_SECONDS);

            return $next($request);
        }

        // The key ThrottleRequests itself uses for a named limiter: one counter for both endpoints
        $counter = md5(self::LIMITER . $limit->key);
        if (RateLimiter::tooManyAttempts($counter, $limit->maxAttempts)) {
            throw ValidationException::withMessages([
                'promo_code' => "Promokod juda ko'p marta tekshirildi. Bir daqiqadan so'ng qayta kiriting.",
            ]);
        }
        RateLimiter::hit($counter, $limit->decaySeconds);
        StandIn::memory()->put($lastKey, $fingerprint, self::REMEMBER_SECONDS);

        return $next($request);
    }

    private function limit(Request $request): ?Limit
    {
        $limiter = RateLimiter::limiter(self::LIMITER);
        $limit = $limiter === null ? null : $limiter($request);

        return $limit instanceof Limit ? $limit : null;
    }
}
