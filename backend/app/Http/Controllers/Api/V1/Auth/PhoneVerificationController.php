<?php

namespace App\Http\Controllers\Api\V1\Auth;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use App\Domain\CustomerApp\CustomerAppServiceProvider;
use App\Domain\CustomerApp\Identity\AppSessions;
use App\Domain\CustomerApp\Identity\IdentityRefusal;
use App\Domain\CustomerApp\Identity\KnownDevices;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use App\Services\Auth\AccountLinkConflictException;
use App\Services\Auth\AccountLinkingService;
use App\Services\Auth\PhoneOtpService;
use App\Services\Auth\StaffReview;
use App\Services\Auth\TokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Proving a phone number for the signed-in user (the Mini App's profile). Signing in by phone is PhoneLoginController.
 */
#[Group('Auth')]
class PhoneVerificationController extends Controller
{
    public function __construct(
        protected PhoneOtpService $otp,
        protected AccountLinkingService $linking,
    ) {}

    public function sendCode(Request $request): JsonResponse
    {
        $request->validate([
            'phone' => 'required|string|regex:/^\+998\d{9}$/',
        ]);

        // Phase 9 (C0-S1): the store reviewers' account sends no SMS, to its configured number or to any other (the
        // number is not theirs to receive at); the answer is that of a sent code
        $caller = $request->user();
        $sent = $caller instanceof \App\Models\User && $caller->is_app_review
            ? $this->otp->answerWithoutSms((string) $request->phone) + ['sent' => true]
            : $this->otp->send($request->phone);

        // Review 17 M3: the gateway's own limit answers like ours (429, "Juda ko'p urinish...")
        if ($sent['rate_limited']) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 60]);
        }

        if (!$sent['sent']) {
            return response()->json([
                'success' => false,
                'message' => 'SMS sending failed.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Verification code sent.',
            'code' => PhoneOtpService::exposeCode($sent['code']),
        ]);
    }

    #[ApiDocResponse(403, 'A customer-app session changes its phone with POST /me/phone-change (reason: use_phone_change)', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function verifyCode(Request $request): JsonResponse
    {
        $request->validate([
            'phone' => 'required|string|regex:/^\+998\d{9}$/',
            'code' => 'required|string|size:6',
        ]);

        $phone = $request->phone;

        // Phase 9 (C0-S1, plan 3.1 "Raqamni o'zgartirish"): a customer app session proves again the phone the account
        // has; another phone goes through POST /me/phone-change, which first asks who holds the account (a stolen
        // session must not carry it away). Refused before the code is looked at. The Mini App's session is as before
        $appDevice = CustomerAppServiceProvider::enabled() && $request->user() ? AppSessions::device($request) : null;
        if ($appDevice !== null && $request->user()->phone !== $phone) {
            throw new IdentityRefusal('use_phone_change', 403);
        }

        // The store reviewers' staff account keeps the phone the store gave it: with another one (a code its holder got for
        // themselves would do) it would open by SMS long after the review
        if ($request->user() instanceof \App\Models\User && StaffReview::isMarked($request->user())) {
            return response()->json(['success' => false, 'message' => PhoneOtpService::WRONG_CODE], 422);
        }

        if ($error = $this->otp->verify($phone, $request->code)) {
            return response()->json([
                'success' => false,
                'message' => $error,
            ], 422);
        }

        // Store the verified phone; a customer whose phone already belongs to another customer is linked to that
        // account when nothing can be lost, else refused with 409 (AccountLinkingService)
        $user = $request->user();
        $linked = false;
        if ($user) {
            $previous = $user->phone;
            try {
                ['user' => $user, 'linked' => $linked] = $this->linking->attachVerifiedPhone($user, $phone);
            } catch (AccountLinkConflictException $e) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'data' => ['reason' => 'phone_linked_to_another_account'],
                ], 409);
            }

            // Phase 9 (C0-I1): what an erased account of this phone left behind comes back to the account that just
            // proved it (after a merge: the account the caller continues with)
            app(\App\Domain\Account\Deletion\ErasedAccountMarkers::class)->applyTo($user, $phone);

            // Phase 9: the account's phone changed from the Mini App (a session Telegram vouches for): its customer
            // app sessions end and its installs are forgotten, so the app signs in again with the new phone
            if (CustomerAppServiceProvider::enabled() && $appDevice === null && $previous !== $phone && $user->role === UserRole::CUSTOMER) {
                app(TokenService::class)->revokeAppSessions($user);
                app(KnownDevices::class)->forgetAll($user);
            }
        }

        return response()->json(array_merge([
            'success' => true,
            'message' => $linked
                ? 'Telefon raqamingiz tasdiqlandi va hisoblaringiz birlashtirildi.'
                : 'Telefon raqamingiz muvaffaqiyatli tasdiqlandi.',
            'user' => $user,
        ], $linked ? ['account_linked' => true] : []));
    }
}
