<?php

namespace App\Domain\Account\Deletion\Http;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Http\Controllers\Controller;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Phase 9, C0-S3: the customer's own account deletion (contract 6.1). Not tenant routes: a customer is not bound to
 * a store. Refusals are AccountDeletionException: {success: false, message, data: {reason}}.
 */
#[Group('Account', "Mijoz hisobini o'chirish: so'rov, 14 kunlik kutish, bekor qilish.")]
class AccountDeletionController extends Controller
{
    /**
     * Deletion state
     *
     * `state`: `none`, `pending` or `held`. While pending: `execute_after` (ISO 8601, UTC: the account is erased by
     * the daily job after this time). `held`: the day has passed and the erasure is held back; there is no
     * `execute_after`, and `held_reason` says why in general: `refund_due` (money is still to be returned to the
     * customer), `open_order`, `open_complaint`, or `new_date_pending` (nothing holds it any more: the new day,
     * two days ahead, is fixed the coming night and announced in Telegram). A former courier (from wave K2 on):
     * `courier_credit` (a store owes them: held until it is paid), `courier_debt` (they owe a store: held for 30 days
     * at most; the one held reason that may carry `execute_after`, the day the hold ends). Pending and held both carry
     * `keshbek_at_stake` (the keshbek that will be lost with the account, a decimal string), and both can be taken
     * back with POST /me/deletion/cancel.
     *
     * @response array{success: true, message: string, data: array{state: string, execute_after?: string, held_reason?: string, keshbek_at_stake?: string}}
     */
    public function show(Request $request): JsonResponse
    {
        return $this->answer(app(AccountDeletion::class)->state($this->caller($request)));
    }

    /**
     * Send the confirmation code
     *
     * An SMS code to the phone the account proved. 409 `active_orders` (an unfinished order, or money still to be
     * given back to the customer: the message says which), `staff_account`; 422 `phone_not_verified` (a Telegram account without a proved phone needs no code: it confirms
     * POST /me/deletion with a sign-in of the last 5 minutes); 429.
     *
     * @response array{success: true, message: string, data: array{}}
     */
    #[ApiDocResponse(403, 'Asking for a deletion is switched off (reason: account_deletion_off)', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(409, 'reason: active_orders or staff_account', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(422, 'reason: phone_not_verified', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(503, 'reason: sms_failed', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function code(Request $request): JsonResponse
    {
        app(AccountDeletion::class)->sendCode($this->caller($request));

        return $this->answer([], 'Tasdiqlash kodi yuborildi.');
    }

    /**
     * Ask for the account to be deleted
     *
     * `code`: the SMS code (an account with a proved phone). `forfeit_keshbek: true` is required while the account
     * holds keshbek: it is lost when the account is erased, 14 days from now. Every session of the account ends at
     * once; signing in again during the wait works and shows the pending state. A repeated request answers the same
     * pending state.
     *
     * 422 `code_invalid`, `keshbek_confirmation_required` (+ `balance`); 403 `reauth_required` (a Telegram account
     * whose sign-in is older than 5 minutes); 409 `active_orders`, `staff_account`.
     *
     * @response array{success: true, message: string, data: array{state: string, execute_after?: string, held_reason?: string}}
     */
    #[ApiDocResponse(403, 'Asking for a deletion is switched off (reason: account_deletion_off); an account without a phone must sign in again first (reason: reauth_required)', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(409, 'reason: active_orders or staff_account', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(422, 'reason: code_invalid, or keshbek_confirmation_required with keshbek_at_stake', type: 'array{success: false, message: string, data: array{reason: string, keshbek_at_stake?: string}}')]
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => 'sometimes|nullable|string|max:12',
            'forfeit_keshbek' => 'sometimes|boolean',
        ]);
        $token = $request->user()?->currentAccessToken();

        $deletion = app(AccountDeletion::class)->request(
            $this->caller($request),
            $data['code'] ?? null,
            (bool) ($data['forfeit_keshbek'] ?? false),
            $token instanceof PersonalAccessToken ? $token : null,
        );

        // A repeated request answers the request that stands: with its day, or as `held` (GET /me/deletion)
        return $this->answer(AccountDeletion::shown($deletion), "Hisobni o'chirish so'rovi qabul qilindi.");
    }

    /**
     * Take the request back
     *
     * 409 `not_requested`.
     *
     * @response array{success: true, message: string, data: array{state: string}}
     */
    #[ApiDocResponse(409, 'reason: not_requested', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function cancel(Request $request): JsonResponse
    {
        app(AccountDeletion::class)->cancel($this->caller($request));

        return $this->answer(['state' => 'none'], "Hisobni o'chirish bekor qilindi.");
    }

    private function caller(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function answer(array $data, string $message = ''): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data === [] ? new \stdClass() : $data]);
    }
}
