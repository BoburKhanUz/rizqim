<?php

namespace App\Http\Controllers\Api\V1\Auth;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use App\Actions\Auth\GenerateAuthTokenAction;
use App\Domain\CustomerApp\CustomerAppServiceProvider;
use App\Domain\CustomerApp\Http\EnsureCustomerAppEnabled;
use App\Domain\CustomerApp\Identity\BotCode;
use App\Domain\CustomerApp\Identity\CustomerSignIn;
use App\Domain\CustomerApp\Identity\DeviceInfo;
use App\Domain\CustomerApp\Identity\IdentityRefusal;
use App\Domain\CustomerApp\Identity\ReviewAccount;
use App\Domain\CustomerApp\Identity\UnknownPhoneSms;
use App\Domain\Fleet\FleetCouriers;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use App\Models\Store;
use App\Services\Auth\AccountBlockedException;
use App\Services\Auth\AccountLinkingService;
use App\Services\Auth\DeviceService;
use App\Services\Auth\OtpSendLimits;
use App\Services\Auth\PhoneOtpService;
use App\Services\Auth\PlatformAccountSignInException;
use App\Services\Auth\SmsSessionProof;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Auth\StaffReview;
use App\Services\Audit\AuditLogger;
use App\Enums\DeviceType;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Signing in by phone and SMS code, for clients without Telegram (the mobile apps). The customer with that verified
 * phone signs in (the same account they use in the Mini App, once they verified the phone there); a new customer is
 * created for an unknown phone. The answer looks like the Telegram login's; with a `device` the refresh token fields
 * are added (DeviceRequest::rules).
 *
 * `account: staff` (P1-36; the partner panel and the staff apps) signs in to the store staff account holding that
 * verified phone instead (StaffPhoneLoginService): never a customer account, never a new one.
 */
#[Group('Auth')]
class PhoneLoginController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected PhoneOtpService $otp,
        protected AccountLinkingService $linking,
        protected DeviceService $devices,
        protected GenerateAuthTokenAction $generateToken,
        protected StaffPhoneLoginService $staff,
        protected AuditLogger $audit,
        protected StaffReview $staffReview,
    ) {}

    /**
     * `client: customer_mobile` (the customer app, while `customer_app.enabled` is on): a phone that holds no account
     * yet is texted too, out of a budget of its own, and past that budget it is answered the same 200 without an SMS:
     * the answer never says whether the phone holds an account. Without `client` nothing changes.
     *
     * `channel` (with `client` only) says how the code should come, and the answer then says how it came, in `channel`.
     * `auto`: through the Telegram bot when the phone has exactly one customer account, with a Telegram that takes the
     * message (`telegram`, with `bot_url`, the bot's link or null: POST /auth/phone/verify then takes the code with
     * `channel: telegram`); otherwise by SMS (`sms`). `sms`: by SMS. Without `channel` the code goes by SMS and the answer
     * has only `code`. A phone gets one SMS a minute and one code of the bot a minute: after `telegram` the SMS can be asked
     * for at once.
     */
    #[ApiDocResponse(200, type: "array{success: true, message: string, data: array{code: string|null, channel?: 'telegram'|'sms', bot_url?: string|null}}")]
    public function sendCode(Request $request): JsonResponse
    {
        $request->validate([
            'phone' => 'required|string|regex:/^\+998\d{9}$/',
            'client' => 'sometimes|string|in:customer_mobile',
            // Through the Telegram bot when it can be (auto), or by SMS; the customer app only
            'channel' => 'sometimes|string|in:auto,sms|prohibited_unless:client,customer_mobile',
        ]);

        // H3a: the bot first, when the app asks for it; whatever keeps the bot from it, the code goes by SMS as ever (a
        // reviewers' phone holds no account the bot could write to). The minute of the phone: OtpSendLimits
        if ($request->input('channel') === 'auto') {
            OtpSendLimits::takeBotMinute((string) $request->phone);
            if (app(BotCode::class)->send((string) $request->phone)) {
                return $this->codeSent($request, null, BotCode::TELEGRAM);
            }
        }
        if ($request->has('channel')) {
            OtpSendLimits::takeSmsMinute((string) $request->phone, afterBot: $request->input('channel') === 'auto');
        }

        // The store reviewers of the staff apps: nobody reads an SMS there, whoever asks and in every mode below
        if ($this->staffReview->appOf($request->phone) !== null) {
            if ($this->otp->answerWithoutSms($request->phone)['rate_limited']) {
                throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 60]);
            }

            return $this->codeSent($request, null);
        }

        // A customer app that signs new people up by phone (auth.phone_login.sms_to_unknown_phones): every phone gets
        // an SMS, so the gateway's answer says nothing about who is registered and the caller hears it
        if (config('auth.phone_login.sms_to_unknown_phones')) {
            $sent = $this->otp->send($request->phone);

            // Review 17 M3: the gateway's own limit answers like ours (429, "Juda ko'p urinish...")
            if ($sent['rate_limited']) {
                throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 60]);
            }

            if (!$sent['sent']) {
                return $this->error("SMS yuborib bo'lmadi. Birozdan so'ng qayta urinib ko'ring.", [], 500);
            }

            return $this->codeSent($request, PhoneOtpService::exposeCode($sent['code']));
        }

        $app = $request->input('client') === 'customer_mobile' && CustomerAppServiceProvider::enabled();

        // Audit S3: no SMS to a phone that holds no account (anybody could make the platform text any +998 number,
        // on its budget). The answer must not tell who is registered. Wave X round 2 (R4): so the SMS goes to the
        // gateway after the response (its latency, limit or failure are not in the answer), and a used-up platform
        // budget refuses both kinds of phone.
        // Phase 9 (C0-S1): the customer app signs new people up, so there a phone without an account is texted the
        // same way while the budget for such phones lasts (UnknownPhoneSms), and answered without an SMS past it;
        // the store reviewers' phone is never texted
        $withinShare = $app && app(UnknownPhoneSms::class)->countAddress($request);
        $sent = match (true) {
            $app && app(ReviewAccount::class)->appliesTo($request->phone) => $this->otp->answerWithoutSms($request->phone),
            $this->holdsAnAccount($request->phone, $app) => $this->otp->sendAfterResponse($request->phone),
            $app && app(UnknownPhoneSms::class)->take($request->phone, $withinShare) => $this->otp->sendAfterResponse($request->phone),
            default => $this->otp->answerWithoutSms($request->phone),
        };

        if ($sent['rate_limited']) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 60]);
        }

        return $this->codeSent($request, PhoneOtpService::exposeCode($sent['code']));
    }

    /**
     * The one answer of sendCode. How the code went is told only to a caller who sent `channel`; `sms` says nothing about
     * the phone (also when no SMS goes), `telegram` says that it is linked to the bot (accepted by the owner, H3a).
     */
    private function codeSent(Request $request, ?string $code, string $channel = BotCode::SMS): JsonResponse
    {
        $data = ['code' => $code];
        if ($request->has('channel')) {
            $data['channel'] = $channel;
            if ($channel === BotCode::TELEGRAM) {
                $data['bot_url'] = CustomerAppServiceProvider::botUrl();
            } else {
                app(BotCode::class)->smsGoes((string) $request->phone);
            }
        }

        return $this->success($data, 'Tasdiqlash kodi yuborildi.');
    }

    /**
     * Whether somebody proved $phone as theirs: a customer's verified phone, a staff login phone, or a platform
     * account's (its holder gets the code and then the 403 that sends them to the control centre). A phone proved
     * only by a Telegram contact (Phase 9, H1) signs in to the customer app alone: it counts for $app only.
     */
    private function holdsAnAccount(string $phone, bool $app = false): bool
    {
        return User::where('phone', $phone)->whereNotNull('phone_verified_at')
            ->when(!$app, fn ($query) => $query->where(fn ($query) => $query->whereNull('phone_verified_via')->orWhere('phone_verified_via', '!=', User::PHONE_VIA_TELEGRAM)))
            ->where('is_app_review', false)
            ->exists();
    }

    /**
     * Check the SMS code and sign in.
     *
     * Without `account` (or with `account: customer`) the customer holding the phone signs in (created when there is
     * none). With `account: staff` the store staff account holding it as its login phone does, and a `device` of type
     * `web`, `partner_mobile` or `courier` is required: 403 `staff_account_not_found` when there is none; 409
     * `account_selection_required` with `selection_token` and `accounts` when the phone holds several (the same person
     * in two stores), and the client then calls POST /auth/phone/select-account.
     *
     * P4-25: a phone that only a superadmin / RIZQIM team account holds never signs in here, in either mode: 403
     * `platform_account` ("Boshqaruv markazidan kiring"). A customer or staff account with the same phone signs in as usual.
     * A blocked account is told so after the right code only: 403 `account_blocked`.
     *
     * Phase 9 (C0-S1): a customer signs in by phone only from the customer app: a `device` of type `customer_mobile`
     * with its `uuid` (else 422 `device_required`), and only while the app is switched on (else 403
     * `customer_app_off`; the code is not spent by either). The answer is the session (200), or 202
     * `approval_required` / `existing_account` when an account already holds the phone and this install is new to it
     * (the app goes on with POST /auth/phone/approval or /auth/phone/claim), or 409 `account_selection_required`
     * with `accounts` of `ref` and `opened_month` (POST /auth/phone/select-account with `ref`). A refused code is 422
     * with `reason`: `code_invalid`, or `code_expired` when it can fit no more (ask for a new one); the message is the
     * same. With `account: staff` that 422 carries no reason.
     *
     * `channel: telegram` (customer app only): `code` is the one the Telegram bot sent (POST /auth/phone/send-code
     * answered `channel: telegram`). A right one is answered with the session (200) at once: no 202, no 409. A code from an
     * SMS is refused here, and the bot's code without `channel`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{token: string, user: User, store: Store|null, sms_verification_required: bool, is_new_user: bool, token_expires_at?: string, refresh_token?: string, refresh_token_expires_at?: string, device?: array{uuid: string, type: string, name: string, platform: string|null, app_version: string|null, store_id: int|null, branch_id: int|null, user: array{id: int, name: string, role: string}|null, has_push_token: bool, last_seen_at: string|null, revoked_at: string|null, created_at: string|null}, deletion?: array{state: string, execute_after?: string, held_reason?: string}|null}}')]
    #[ApiDocResponse(202, 'Customer app: the sign-in goes on (reason: approval_required with approval_token and match_code, or existing_account with claim_token and opened_month)', type: 'array{success: true, message: string, data: array{reason: string, approval_token?: string, match_code?: string, claim_token?: string, opened_month?: string, expires_in: int}}')]
    #[ApiDocResponse(403, 'No store staff account holds this phone (account: staff), only a superadmin / platform account does (reason: platform_account), the account is blocked (reason: account_blocked), or the customer app is switched off (reason: customer_app_off)', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(409, 'Several accounts to pick from with POST /auth/phone/select-account: customer accounts (ref, opened_month) or, with account: staff, staff accounts', type: 'array{success: false, message: string, data: array{reason: string, selection_token?: string, selection_expires_in?: int, accounts?: list<array{ref?: string, opened_month?: string, user_id?: int, name?: string, role?: string, role_label?: string, store?: array{id: int, name: string}|null, branch?: array{id: int, name: string}|null}>}}')]
    public function verify(Request $request): JsonResponse
    {
        $staff = $request->input('account') === 'staff';
        $request->validate(array_merge(DeviceRegistrationRules::rules(), [
            'phone' => 'required|string|regex:/^\+998\d{9}$/',
            'code' => 'required|string|size:6',
            // P1-36: which kind of account the code signs in to; staff sessions are always device-bound (refreshable,
            // listed and revocable under the store's devices)
            'account' => 'sometimes|string|in:customer,staff',
            // The courier app that knows of RIZQIM's couriers: with `account: staff` such an account of the phone signs in too
            // (docs/FLEET_API.md); `store` is then null
            'fleet' => 'sometimes|boolean',
            // The code came through the Telegram bot (the customer app)
            'channel' => 'sometimes|string|in:telegram|prohibited_if:account,staff',
        ], $staff ? self::staffDeviceRules() : []));

        if (!$staff) {
            return $this->customerSignIn($request);
        }

        // The store reviewers' phone: its configured code, in its own app, to the one account made for it
        $review = $this->staffReview->appOf($request->phone);
        if ($review !== null) {
            $account = $this->staffReview->signIn($review, $request->phone, $request->code, $request->input('device.type'));

            return $account !== null
                ? $this->staffSignedIn($account, $request, review: true)
                : $this->error(config('auth.phone_login.sms_to_unknown_phones') ? PhoneOtpService::WRONG_CODE : PhoneOtpService::SIGN_IN_REFUSAL, [], 422);
        }

        if ($error = $this->otp->verify($request->phone, $request->code)) {
            // Round 2 (R4): one refusal for every reason while only phones that hold an account are sent a code
            // (a "wrong code" as opposed to "no code" would say the phone holds one)
            return $this->error(config('auth.phone_login.sms_to_unknown_phones') ? $error : PhoneOtpService::SIGN_IN_REFUSAL, [], 422);
        }

        return $this->staffSignIn($request);
    }

    /**
     * Phase 9 (C0-S1, PHASE9 plan 3.1): a customer signs in by phone from the customer app only. Refused in this
     * order, the first two without spending the code: no customer app install (422 device_required), the app
     * switched off (403 customer_app_off), a wrong code (422, one text for every reason), a platform account's phone
     * (403). What follows a correct code is CustomerSignIn.
     */
    protected function customerSignIn(Request $request): JsonResponse
    {
        $device = DeviceInfo::fromInput($request->input('device'));
        if ($device === null) {
            throw new IdentityRefusal('device_required', 422);
        }

        if (!CustomerAppServiceProvider::enabled()) {
            return EnsureCustomerAppEnabled::refusal();
        }

        $phone = (string) $request->phone;
        $signIn = app(CustomerSignIn::class);

        if ($request->input('channel') === BotCode::TELEGRAM) {
            return $signIn->signInByBotCode($phone, (string) $request->code, $device)
                ?? $this->codeRefused(app(BotCode::class)->refusalReason($phone));
        }

        try {
            // The store reviewers' phone: its configured code and their own account, never anybody else's
            $review = app(ReviewAccount::class);
            if ($review->appliesTo($phone)) {
                $account = $review->signIn($phone, (string) $request->code);

                if ($account) {
                    return $signIn->enterReview($account['user'], $phone, $device, $account['created']);
                }
                $this->otp->countRefusal($phone);

                return $this->codeRefused($this->otp->refusalReason($phone));
            }

            if ($this->otp->verify($phone, (string) $request->code) !== null) {
                return $this->codeRefused($this->otp->refusalReason($phone));
            }

            return $signIn->signIn($phone, $device);
        } catch (PlatformAccountSignInException $e) {
            return $this->error($e->getMessage(), ['reason' => PlatformAccountSignInException::REASON], 403);
        }
    }

    /**
     * The one refusal text of a code, with the reason the app's screen goes by (PhoneOtpService::refusalReason).
     */
    private function codeRefused(string $reason): JsonResponse
    {
        return $this->error(PhoneOtpService::SIGN_IN_REFUSAL, ['reason' => $reason], 422);
    }

    /**
     * Finish a staff sign-in when the phone holds several staff accounts: the `selection_token` the verify call
     * answered with (single use, 5 minutes) and the chosen `user_id` from its `accounts`. A wrong, used or expired
     * token, or an account that was not offered, is 422 `selection_invalid` (sign in again with a new code).
     *
     * Phase 9 (C0-S1): the customer app sends `selection_token` and the chosen account's `ref` (no `user_id`, no
     * `device`: the install is the one of the verify call) and is answered like POST /auth/phone/verify (200 or 202).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{token: string, user: User, store: Store|null, sms_verification_required: bool, is_new_user: bool, token_expires_at: string, refresh_token: string, refresh_token_expires_at: string, device: array{uuid: string, type: string, name: string, platform: string|null, app_version: string|null, store_id: int|null, branch_id: int|null, user: array{id: int, name: string, role: string}|null, has_push_token: bool, last_seen_at: string|null, revoked_at: string|null, created_at: string|null}, deletion?: array{state: string, execute_after?: string, held_reason?: string}|null}}')]
    #[ApiDocResponse(202, 'Customer app: the sign-in goes on, as after POST /auth/phone/verify (reason: approval_required with approval_token and match_code, or existing_account with claim_token and opened_month)', type: 'array{success: true, message: string, data: array{reason: string, approval_token?: string, match_code?: string, claim_token?: string, opened_month?: string, expires_in: int}}')]
    #[ApiDocResponse(403, 'The chosen account is a superadmin / platform account (reason: platform_account), or the customer app is switched off (reason: customer_app_off)', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(422, 'The selection token is unknown, expired or used, or the account was not offered', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function selectAccount(Request $request): JsonResponse
    {
        if ($request->has('ref')) {
            return $this->selectCustomerAccount($request);
        }

        $request->validate(array_merge(DeviceRegistrationRules::rules(), [
            'selection_token' => 'required|string|max:100',
            'user_id' => 'required|integer|min:1',
            // As in verify with account: staff (staffDeviceRules)
            'device' => 'required|array',
            'device.type' => ['required', 'string', Rule::in(['web', 'partner_mobile', 'courier'])],
        ]));

        $user = $this->staff->redeemTicket((string) $request->input('selection_token'), (int) $request->input('user_id'));

        // A RIZQIM courier's session is one of the courier app
        if (!$user || ($user->role === UserRole::FLEET_COURIER && $request->input('device.type') !== DeviceType::COURIER->value)) {
            return $this->error("Tanlov muddati tugagan yoki noto'g'ri. Iltimos, qaytadan kiring.", ['reason' => 'selection_invalid'], 422);
        }

        return $this->staffSignedIn($user, $request);
    }

    /**
     * Phase 9 (C0-S1): the customer account chosen out of several by its `ref` (CustomerSignIn::select).
     */
    protected function selectCustomerAccount(Request $request): JsonResponse
    {
        $request->validate([
            'selection_token' => 'required|string|max:100',
            'ref' => 'required|string|max:64',
        ]);

        if (!CustomerAppServiceProvider::enabled()) {
            return EnsureCustomerAppEnabled::refusal();
        }

        return app(CustomerSignIn::class)->select((string) $request->input('selection_token'), (string) $request->input('ref'));
    }

    protected function staffSignIn(Request $request): JsonResponse
    {
        $fleet = $request->boolean('fleet') && $request->input('device.type') === DeviceType::COURIER->value;
        $accounts = $this->staff->accountsFor($request->phone, $fleet);

        if ($accounts->isEmpty()) {
            // P4-25: a superadmin / platform number is no staff account either; it signs in through the control center
            if ($this->linking->platformAccountHoldsPhone($request->phone)) {
                return $this->error((new PlatformAccountSignInException())->getMessage(), ['reason' => PlatformAccountSignInException::REASON], 403);
            }
            // The code was right: a blocked RIZQIM courier hears why, not that nobody knows them
            if ($fleet && app(FleetCouriers::class)->isBlockedOn($request->phone)) {
                throw new AccountBlockedException();
            }

            return $this->error("Bu raqam hech qaysi restoran xodimiga biriktirilmagan. Restoran egasidan raqamingizni xodimlar ro'yxatiga kiritishni so'rang.", ['reason' => 'staff_account_not_found'], 403);
        }

        if ($accounts->count() > 1) {
            return $this->error("Bu raqam bir nechta hisobga biriktirilgan. Qaysi biriga kirishni tanlang.", [
                'reason' => 'account_selection_required',
                'selection_token' => $this->staff->issueTicket($request->phone, $accounts, $fleet),
                'selection_expires_in' => 300,
                'accounts' => $this->staff->describe($accounts),
            ], 409);
        }

        return $this->staffSignedIn($accounts->first(), $request);
    }

    /**
     * A staff sign-in is written to the store's audit log (who, on which device, from where).
     */
    protected function staffSignedIn(User $user, Request $request, bool $review = false): JsonResponse
    {
        // The answer's `user` is the plain account, as in every other login (not the store/branch the lookup loaded)
        $user = $user->withoutRelations();
        // Both ways here (verify, the selection ticket) found the account by the number the code was sent to
        $proof = app(SmsSessionProof::class);
        // (not so the store reviewers: no SMS reached them, so their session proves no number)
        [$payload, $device] = $review ? $this->signIn($user, $request, false) : $this->signIn($user, $request, false,
            fn (Device $device) => $proof->record($user, $device, (string) $user->phone),
            fn () => $proof->recordOnAccount($user, (string) $user->phone));

        $this->audit->record('staff.signed_in', $user, [], [], [
            'staff_name' => $user->name,
            'role' => $user->role->value,
            'via' => $review ? 'review' : 'phone',
        ], ['actor' => $user, 'device' => $device, 'store_id' => $user->store_id, 'branch_id' => $user->branch_id]);

        return $this->success($payload, 'Authenticated successfully.');
    }

    /**
     * The login answer: the Telegram login's shape, plus the refresh token fields when a device came with it.
     *
     * @param  (\Closure(Device): mixed)|null  $with  written with the device's session (DeviceService::signIn)
     * @param  (\Closure(): mixed)|null  $first  written before it, in the same transaction
     * @return array{0: array<string, mixed>, 1: Device|null}
     */
    protected function signIn(User $user, Request $request, bool $created, ?\Closure $with = null, ?\Closure $first = null): array
    {
        $payload = [
            'token' => null,
            'user' => $user,
            'store' => $user->store_id ? Store::with('branches')->find($user->store_id) : null,
            'sms_verification_required' => \App\Services\Sms\SmsDriver::verificationRequired(),
            'is_new_user' => $created,
        ];

        $device = null;
        if ($request->filled('device')) {
            $issued = $this->devices->signIn($user, $request->input('device'), $with, $first);
            $device = $issued->device;
            $payload = array_merge($payload, $issued->toArray());
        } else {
            $payload['token'] = $this->generateToken->execute($user);
        }

        return [$payload, $device];
    }

    /**
     * Staff sign in on the partner panel or a staff app only, always with a device.
     *
     * @return array<string, mixed>
     */
    private static function staffDeviceRules(): array
    {
        return [
            'device' => 'required|array',
            'device.type' => ['required', 'string', Rule::in(self::staffDeviceTypes())],
        ];
    }

    /**
     * @return list<string>
     */
    private static function staffDeviceTypes(): array
    {
        return [DeviceType::WEB->value, DeviceType::PARTNER_MOBILE->value, DeviceType::COURIER->value];
    }
}
