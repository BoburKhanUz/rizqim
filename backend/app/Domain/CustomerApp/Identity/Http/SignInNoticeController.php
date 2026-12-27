<?php

namespace App\Domain\CustomerApp\Identity\Http;

use App\Domain\CustomerApp\Http\Requests\SignInNoticeAnswerRequest;
use App\Domain\CustomerApp\Identity\AppSessions;
use App\Domain\CustomerApp\Identity\CustomerSignIn;
use App\Domain\CustomerApp\Identity\SignInNotices;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 9, C0-S1 (PHASE9 plan 6.1, routes 5 and 6): "your account was signed in to from a new device".
 */
#[Group('Customer app')]
class SignInNoticeController extends Controller
{
    public function __construct(
        protected SignInNotices $notices,
    ) {}

    /**
     * Sign-in notice
     *
     * `notice`: the latest unanswered "signed in on a new device" notice of the account about a sign-in later than
     * the caller's own (`id`, `device_name`, `platform`, `signed_in_at`), or null.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{notice: array{id: string, device_name: string|null, platform: string|null, signed_in_at: string}|null}}')]
    public function show(Request $request): JsonResponse
    {
        $notice = $this->notices->current($request->user(), AppSessions::device($request));

        return CustomerSignIn::answer(['notice' => $notice ? [
            'id' => $notice->public_id,
            'device_name' => $notice->device_name,
            'platform' => $notice->platform,
            'signed_in_at' => $notice->created_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
        ] : null]);
    }

    /**
     * Answer a sign-in notice
     *
     * `not_me` ends every app session of the account (the caller's too) and forgets every device. 404 `not_found`
     * (another account's, a sign-in that is not later than the caller's own, or none), 409 `already_answered`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: object}')]
    #[ApiDocResponse(404, 'not_found', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(409, 'already_answered', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function answer(SignInNoticeAnswerRequest $request, string $id): JsonResponse
    {
        $this->notices->answer($request->user(), AppSessions::device($request), $id, (string) $request->validated('answer'));

        return CustomerSignIn::answer([]);
    }
}
