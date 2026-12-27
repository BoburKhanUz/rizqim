<?php

namespace App\Domain\Account\Deletion\Http;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Account\Deletion\AccountDeletionException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 9, C0-S3 (contract 6.1, "Kutish holatidagi hisob"): on the customer's write routes that tie something new
 * to the account (POST /orders, /addresses*, /user/profile, /promo/validate, /me/phone-change*; the integrator's
 * list is in the C0-S3 report). Not on POST /orders/quote: a quote writes nothing. While the caller's account waits for its deletion the
 * request is refused with 409 `deletion_pending` (+ execute_after, or held_reason while the erasure is held), so nothing new is tied to an account that is
 * about to go, and no keshbek is spent or earned during the wait. Reads, the payment link and the cancellation of an
 * order, and /me/deletion* are not behind it.
 *
 * It reads the authenticated caller, so it is listed after `auth:sanctum` in the route's middleware. The pending mark
 * is a column of the caller's own row (already loaded): no query unless the request is refused. A token that outlived
 * an erasure (minted while the erasure ran) is refused here as well, 401 `account_erased`.
 */
class RefuseWhilePendingDeletion
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User) {
            if ($user->getAttribute('erased_at') !== null) {
                throw AccountDeletionException::accountErased();
            }
            if ($user->getAttribute('deletion_requested_at') !== null) {
                $state = app(AccountDeletion::class)->signInState($user);
                if ($state !== null) {
                    throw AccountDeletionException::deletionPending($state['execute_after'] ?? null, $state['held_reason'] ?? null);
                }
            }
        }

        return $next($request);
    }
}
