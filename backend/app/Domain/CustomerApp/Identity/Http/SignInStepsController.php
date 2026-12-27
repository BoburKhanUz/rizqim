<?php

namespace App\Domain\CustomerApp\Identity\Http;

use App\Domain\CustomerApp\Http\Requests\ApprovalRequest;
use App\Domain\CustomerApp\Http\Requests\ClaimRequest;
use App\Domain\CustomerApp\Identity\CustomerSignIn;
use App\Http\Controllers\Controller;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;

/**
 * Phase 9, C0-S1 (PHASE9 plan 6.1, routes 2 to 4): the steps of the customer app's sign-in after
 * POST /auth/phone/verify answered 202. No token yet: the one-time token in the body is the credential.
 */
#[Group('Customer app')]
class SignInStepsController extends Controller
{
    public function __construct(
        protected CustomerSignIn $signIn,
    ) {}

    /**
     * Sign-in approval: state
     *
     * Asked by the app while the holder confirms the sign-in in Telegram. `state`: `pending`, or once `approved` with
     * `claim_token`, `opened_month` and `expires_in` (the next call is a 410). 410 `approval_denied`,
     * `approval_expired` (expired, unknown or used).
     *
     * @unauthenticated
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{state: string, claim_token?: string, opened_month?: string, expires_in?: int}}')]
    #[ApiDocResponse(410, 'approval_denied, approval_expired', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function approval(ApprovalRequest $request): JsonResponse
    {
        return $this->signIn->approval((string) $request->validated('approval_token'));
    }

    /**
     * Sign-in approval: "I cannot reach Telegram"
     *
     * Ends the approval at once and signs in to a new, empty account of this phone (the sign-in answer,
     * `is_new_user: true`). 410 as POST /auth/phone/approval. 429 `new_account_limit`: too many new accounts were
     * opened on this phone lately; `retry_after_days` (and the message) says in how many days it works again.
     *
     * @unauthenticated
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{token: string, token_expires_at: string, refresh_token: string, refresh_token_expires_at: string, user: User, store: null, sms_verification_required: bool, is_new_user: bool, device: array{uuid: string, type: string, name: string, platform: string|null, app_version: string|null, store_id: int|null, branch_id: int|null, user: null, has_push_token: bool, last_seen_at: string|null, revoked_at: string|null, created_at: string|null}, deletion: array{state: string, execute_after?: string, held_reason?: string}|null}}')]
    #[ApiDocResponse(410, 'approval_denied, approval_expired', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(429, 'new_account_limit (with retry_after_days and the Retry-After header), or too many requests', type: 'array{success: false, message: string, data: array{reason?: string, retry_after_days?: int}}')]
    public function decline(ApprovalRequest $request): JsonResponse
    {
        return $this->signIn->decline((string) $request->validated('approval_token'));
    }

    /**
     * Claim the existing account or start a new one
     *
     * The sign-in answer: `mine` signs in to the account that holds the phone (`is_new_user: false`), `not_mine` to a
     * new, empty one (`is_new_user: true`). 410 `claim_expired` (expired, unknown or used). 429 `new_account_limit`:
     * `not_mine` was answered too often on this phone lately; `mine` still works with a new sign-in.
     *
     * @unauthenticated
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{token: string, token_expires_at: string, refresh_token: string, refresh_token_expires_at: string, user: User, store: null, sms_verification_required: bool, is_new_user: bool, device: array{uuid: string, type: string, name: string, platform: string|null, app_version: string|null, store_id: int|null, branch_id: int|null, user: null, has_push_token: bool, last_seen_at: string|null, revoked_at: string|null, created_at: string|null}, deletion: array{state: string, execute_after?: string, held_reason?: string}|null}}')]
    #[ApiDocResponse(410, 'claim_expired', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(429, 'new_account_limit (with retry_after_days and the Retry-After header), or too many requests', type: 'array{success: false, message: string, data: array{reason?: string, retry_after_days?: int}}')]
    public function claim(ClaimRequest $request): JsonResponse
    {
        return $this->signIn->claim((string) $request->validated('claim_token'), (string) $request->validated('answer'));
    }
}
