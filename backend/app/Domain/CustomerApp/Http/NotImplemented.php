<?php

namespace App\Domain\CustomerApp\Http;

use App\Domain\CustomerApp\Http\Requests\ApprovalRequest;
use App\Domain\CustomerApp\Http\Requests\ClaimRequest;
use App\Domain\CustomerApp\Http\Requests\PhoneChangeFinishRequest;
use App\Domain\CustomerApp\Http\Requests\PhoneChangeProveRequest;
use App\Domain\CustomerApp\Http\Requests\PhoneChangeRequest;
use App\Domain\CustomerApp\Http\Requests\SignInNoticeAnswerRequest;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;

/**
 * Phase 9, C0-F: the frozen routes of the customer app that are not written yet (PHASE9 plan 6.1, routes 2 to 10).
 * Each validates its request and answers 501 `not_implemented`; the answers they will give are the fixtures of
 * packages/api-spec/fixtures/customer. C0-S1 (routes 2 to 9) and C0-S2 (route 10) replace the action of a route in
 * routes/api_customer.php, never its path or guards.
 */
#[Group('Customer app')]
class NotImplemented extends Controller
{
    public const REASON = 'not_implemented';

    public const MESSAGE = 'Bu imkoniyat hali ishga tushmagan.';

    /**
     * Sign-in approval: state
     *
     * Asked by the app while the holder confirms the sign-in in Telegram. `state`: `pending`, or once `approved` with
     * `claim_token`, `opened_month` and `expires_in` (the next call is a 410). 410 `approval_denied`,
     * `approval_expired` (expired, unknown or used).
     *
     * @unauthenticated
     */
    #[ApiDocResponse(501, 'Not implemented yet', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function approval(ApprovalRequest $request): JsonResponse
    {
        return self::answer();
    }

    /**
     * Sign-in approval: "this is not my account"
     *
     * Ends the approval at once and signs in to a new, empty account of this phone (the sign-in answer,
     * `is_new_user: true`). 410 as POST /auth/phone/approval.
     *
     * @unauthenticated
     */
    #[ApiDocResponse(501, 'Not implemented yet', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function decline(ApprovalRequest $request): JsonResponse
    {
        return self::answer();
    }

    /**
     * Claim the existing account or start a new one
     *
     * The sign-in answer: `mine` signs in to the account that holds the phone (`is_new_user: false`), `not_mine` to a
     * new, empty one (`is_new_user: true`). 410 `claim_expired` (expired, unknown or used).
     *
     * @unauthenticated
     */
    #[ApiDocResponse(501, 'Not implemented yet', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function claim(ClaimRequest $request): JsonResponse
    {
        return self::answer();
    }

    /**
     * Sign-in notice
     *
     * `notice`: the latest unanswered "signed in on a new device" notice of the account that is not about the
     * caller's own device (`id`, `device_name`, `platform`, `signed_in_at`), or null.
     */
    #[ApiDocResponse(501, 'Not implemented yet', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function signInNotice(): JsonResponse
    {
        return self::answer();
    }

    /**
     * Answer a sign-in notice
     *
     * `not_me` ends every app session of the account (the caller's too) and forgets every device. 404 `not_found`
     * (another account's or none), 409 `already_answered`.
     */
    #[ApiDocResponse(501, 'Not implemented yet', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function answerSignInNotice(SignInNoticeAnswerRequest $request, string $id): JsonResponse
    {
        return self::answer();
    }

    /**
     * Phone change: start
     *
     * `change_token`, `method` (`old_phone`: an SMS code goes to the old phone; `telegram`: the bot asks to pick
     * `match_code`) and `expires_in`. 403 `not_app_session`, 422 `same_phone`, 409 `deletion_pending`.
     */
    #[ApiDocResponse(501, 'Not implemented yet', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function phoneChange(PhoneChangeRequest $request): JsonResponse
    {
        return self::answer();
    }

    /**
     * Phone change: prove the account is yours
     *
     * `state`: `pending` (the bot's answer is awaited) or `proved` (an SMS code then goes to the new phone).
     * 422 `code_invalid`, 410 `change_denied`, `change_expired`.
     */
    #[ApiDocResponse(501, 'Not implemented yet', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function provePhoneChange(PhoneChangeProveRequest $request): JsonResponse
    {
        return self::answer();
    }

    /**
     * Phone change: finish
     *
     * `user` with the new phone, proved by SMS now; the account's other app sessions end. 409 `not_proved`,
     * `phone_taken`; 422 `code_invalid`; 410 `change_expired`.
     */
    #[ApiDocResponse(501, 'Not implemented yet', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function finishPhoneChange(PhoneChangeFinishRequest $request): JsonResponse
    {
        return self::answer();
    }

    /**
     * Checkout attempt
     *
     * What became of the caller's POST /orders with this Idempotency-Key (asked after a lost answer or a return from
     * the payment page): `state` `placed` with `order_uuid`, `order_number`, `status` and, for an unpaid online
     * order, `payment_url` and `payment_expires_at`; or `in_progress`. 404 `not_found`: nothing was placed with this
     * key by this caller.
     */
    #[ApiDocResponse(501, 'Not implemented yet', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function checkoutAttempt(string $key): JsonResponse
    {
        return self::answer();
    }

    public static function answer(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => self::MESSAGE, 'data' => ['reason' => self::REASON]], 501);
    }
}
