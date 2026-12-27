<?php

namespace App\Domain\CustomerApp\Identity\Http;

use App\Domain\CustomerApp\Http\Requests\PhoneChangeFinishRequest;
use App\Domain\CustomerApp\Http\Requests\PhoneChangeProveRequest;
use App\Domain\CustomerApp\Http\Requests\PhoneChangeRequest;
use App\Domain\CustomerApp\Identity\AppSessions;
use App\Domain\CustomerApp\Identity\CustomerSignIn;
use App\Domain\CustomerApp\Identity\PhoneChange;
use App\Http\Controllers\Controller;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;

/**
 * Phase 9, C0-S1 (PHASE9 plan 6.1, routes 7 to 9): changing the account's phone from the customer app.
 */
#[Group('Customer app')]
class PhoneChangeController extends Controller
{
    public function __construct(
        protected PhoneChange $changes,
    ) {}

    /**
     * Phone change: start
     *
     * `change_token`, `method` (`old_phone`: an SMS code goes to the old phone; `telegram`: the bot asks to pick
     * `match_code`) and `expires_in`. 403 `not_app_session`, 422 `same_phone`, 409 `deletion_pending` or
     * `review_account` (the store reviewers' account keeps its phone).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{change_token: string, method: string, match_code?: string, expires_in: int}}')]
    #[ApiDocResponse(403, 'not_app_session', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(409, 'deletion_pending, review_account', type: 'array{success: false, message: string, data: array{reason: string, execute_after?: string, held_reason?: string}}')]
    public function start(PhoneChangeRequest $request): JsonResponse
    {
        return CustomerSignIn::answer($this->changes->start($request->user(), AppSessions::device($request), (string) $request->validated('new_phone')));
    }

    /**
     * Phone change: prove the account is yours
     *
     * `state`: `pending` (the bot's answer is awaited) or `proved` (an SMS code then goes to the new phone).
     * 422 `code_invalid`, 410 `change_denied`, `change_expired`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{state: string}}')]
    #[ApiDocResponse(410, 'change_denied, change_expired', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function prove(PhoneChangeProveRequest $request): JsonResponse
    {
        $code = $request->validated('code');

        return CustomerSignIn::answer(['state' => $this->changes->prove(
            $request->user(), AppSessions::device($request), (string) $request->validated('change_token'), is_string($code) ? $code : null,
        )]);
    }

    /**
     * Phone change: finish
     *
     * `user` with the new phone, proved by SMS now; the account's other app sessions end. 409 `not_proved`,
     * `phone_taken`; 422 `code_invalid`; 410 `change_expired`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{user: User}}')]
    #[ApiDocResponse(409, 'not_proved, phone_taken', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(410, 'change_expired', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function finish(PhoneChangeFinishRequest $request): JsonResponse
    {
        return CustomerSignIn::answer(['user' => $this->changes->finish(
            $request->user(), AppSessions::device($request), (string) $request->validated('change_token'), (string) $request->validated('code'),
        )]);
    }
}
