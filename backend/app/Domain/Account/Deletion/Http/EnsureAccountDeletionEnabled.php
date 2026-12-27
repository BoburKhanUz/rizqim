<?php

namespace App\Domain\Account\Deletion\Http;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 9, C0-I1: around the /me/deletion routes (routes/api.php). While `account_deletion.enabled` is off nobody can
 * ASK for a deletion: POST /me/deletion and POST /me/deletion/code answer a signed-in caller 403
 * `account_deletion_off` (Laravel sorts the token check ahead of it: no token is 401 as on every route), before
 * the controller runs: no SMS is sent, no code is looked at, nothing is written.
 *
 * Reading the state (GET) and taking a request back (POST …/cancel) are never closed: switching the setting off
 * must not strand an account that already waits. Nothing else of account deletion depends on the setting either
 * (the write refusal of a waiting account, the daily job, the markers at sign-in).
 */
class EnsureAccountDeletionEnabled
{
    public const REASON = 'account_deletion_off';

    public const MESSAGE = "Hisobni o'chirish hozircha yoqilmagan. Yordam xizmatiga murojaat qiling.";

    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!self::enabled() && !$request->isMethodSafe() && !$request->is('*/me/deletion/cancel')) {
            return self::refusal();
        }

        return $next($request);
    }

    public static function enabled(): bool
    {
        return config('account_deletion.enabled') === true;
    }

    public static function refusal(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => self::MESSAGE, 'data' => ['reason' => self::REASON]], 403);
    }
}
