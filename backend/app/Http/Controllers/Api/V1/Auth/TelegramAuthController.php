<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Analytics\Attribution\AttributionRecorder;
use App\Domain\Analytics\StartKind;
use App\Domain\Analytics\StartParam;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Traits\ApiResponse;
use App\Models\Store;
use App\Actions\Auth\ValidateTelegramInitDataAction;
use App\Actions\Auth\AuthenticateTelegramUserAction;
use App\Actions\Auth\GenerateAuthTokenAction;
use App\Services\Auth\InviteRefusedException;
use App\Services\Auth\PlatformAccountSignInException;

#[Group('Auth', "Kirish: Telegram, SMS kod, refresh token, chiqish, ruxsatlar (docs/AUTH.md).")]
class TelegramAuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected ValidateTelegramInitDataAction $validateAction,
        protected AuthenticateTelegramUserAction $authenticateAction,
        protected GenerateAuthTokenAction $generateTokenAction,
        protected \App\Services\Auth\DeviceService $devices,
    ) {}

    #[ApiDocResponse(403, 'Superadmin yoki RIZQIM jamoasi hisobi: Telegram orqali kirish yopiq (`reason: platform_account`), yoki bu bot orqali kirib bo\'lmaydi', type: 'array{success: false, message: string, data: array{reason?: string}}')]
    #[ApiDocResponse(409, 'Xodim taklifi (`invite_…`) qabul qilinmadi, hech narsa o\'zgarmadi: bu Telegram hisobi boshqa restoranda ega yoki xodim (`reason: invite_account_in_another_store`), shu restoranning egasi (`reason: invite_owner_account`), yoki shu restoranning qo\'lida yakunlanmagan yetkazishi bor kuryeri, taklif esa boshqa rolga (`reason: invite_courier_has_deliveries`)', type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(200, description: '`device` yuborilganda `token` qisqa muddatli bo\'ladi va refresh maydonlari qo\'shiladi. `deletion` faqat hisobni o\'chirish so\'rovi kutayotgan hisobda keladi (`state`: `pending` + `execute_after`, yoki `held` + `held_reason`). `start`: ilova qaysi havola bilan ochilgani (Telegram imzolagan `start_param` bo\'yicha; so\'rov tanasidagi qiymat emas). `store_uuid` — restoran havolasi (`s_<uuid>`) yoki restoran kampaniyasi bo\'lsa, mijoz ilovasi shu restoran sahifasini ochadi; aks holda null.', type: 'array{success: true, message: string, data: array{token: string, user: User, store: Store|null, sms_verification_required: bool, start: array{kind: StartKind, store_uuid: string|null}, deletion?: array{state: string, execute_after?: string, held_reason?: string}, token_expires_at?: string, refresh_token?: string, refresh_token_expires_at?: string, device?: array{uuid: string, type: string, name: string, platform: string|null, app_version: string|null, store_id: int|null, branch_id: int|null, user: array{id: int, name: string, role: string}|null, has_push_token: bool, last_seen_at: string|null, revoked_at: string|null, created_at: string|null}}}')]
    /**
     * Telegram sign-in (Mini App)
     *
     * `start_param` in the body is the legacy carrier of a staff invite, a friend's referral link and the
     * `store_<uuid>` store context, used only when the signed initData has none. Campaign and store-link attribution
     * (`c_<code>`, `s_<uuid>`) never reads it: only the `start_param` Telegram signed inside `initData` counts.
     *
     * A staff invite is never applied to somebody who is the owner or staff of another store, or the owner of the
     * inviting store, nor to a courier of it whose food is not delivered or brought back yet, when it gives another role: 409
     * with `data.reason` `invite_account_in_another_store` / `invite_owner_account` / `invite_courier_has_deliveries`, nothing is
     * changed. The client then repeats the call with `skip_invite: true` to sign in as the account the person has.
     */
    public function authenticate(Request $request): JsonResponse
    {
        $request->validate([
            'initData' => 'required|string',
            'bot_username' => 'required|string',
            // No length rule: a value longer than Telegram's own 512 is no link of ours (StartParam::parse: unknown),
            // never a refused sign-in
            'start_param' => 'nullable|string',
            // Audit S1: sign in as the account the person already has, leaving a staff invite of this launch out (the
            // Mini App sends it after a 409 `invite_…`: the link stays in the launch's signed data). It only ever
            // takes the invite away, so it is trusted from the body
            'skip_invite' => 'sometimes|boolean',
        ] + DeviceRegistrationRules::rules()); // optional `device`: opt-in refresh tokens (the Mini App sends none)

        $globalBotUsername = config('services.telegram.bot_username');
        $isGlobalBot = $request->bot_username === $globalBotUsername;

        // 1. Determine Bot Token
        $botToken = null;
        $store = null;
        $botStore = null;

        if ($isGlobalBot) {
            $botToken = config('services.telegram.bot_token');
        } else {
            $store = Store::where('telegram_bot_username', $request->bot_username)
                ->where('is_active', true)
                ->first();
            $botToken = $store->telegram_bot_token ?? config('services.telegram.bot_token');

            // The store owner holds this token and could sign initData for any Telegram id
            if ($store && filled($store->telegram_bot_token) && $store->telegram_bot_token !== config('services.telegram.bot_token')) {
                $botStore = $store;
            }
        }

        if (empty($botToken)) {
            return $this->error('Bot token is not configured.', [], 404);
        }

        // 2. Validate InitData first
        $verified = $this->validateAction->verified(
            $request->initData, 
            $botToken
        );

        if (!$verified) {
            return $this->error('Invalid Telegram authentication data.', [], 401);
        }
        $telegramUser = $verified['user'];

        // T3 step 4. Two values, never mixed:
        // - $signedStart: the launch's start_param as Telegram SIGNED it. The only input of campaign / store-link
        //   attribution and of `data.start`. A store's own bot is not trusted with it (its owner holds the token).
        // - $startParam: what the invite, referral and `store_<uuid>` flows have always read: the signed value when
        //   the launch has one, else the request body (unsigned; it grants nothing a crafted link would not).
        $signedStart = $botStore === null ? StartParam::parse($verified['start_param']) : null;
        $startParam = $verified['start_param'] ?? $request->start_param;

        if ($isGlobalBot && $startParam && str_starts_with($startParam, 'store_')) {
            $uuid = str_replace('store_', '', $startParam);
            $store = Store::where('uuid', $uuid)->where('is_active', true)->first();
        }

        // 3. Store bots keep their legacy single-tenant fallback; the global marketplace bot needs no store: a customer
        // is global (users.store_id stays null) and the Mini App lists the stores itself. Staff get their own store below
        if (!$store && !$isGlobalBot) {
            $store = Store::where('is_active', true)->first();

            // A store bot (or an unknown bot username) without an active store; an inactive or unknown `store_<uuid>`
            // on the global bot just signs in without a store, so the answer does not tell whether that store exists
            if (!$store) {
                return $this->error('Store not found or bot not configured.', [], 404);
            }
        }

        // 4. Find or Create User
        try {
            $user = $this->authenticateAction->execute($telegramUser, $store, $startParam, $botStore, $signedStart, $request->boolean('skip_invite'));
        } catch (PlatformAccountSignInException $e) {
            // P4-25: superadmin and platform accounts sign in through the control center only
            return $this->error($e->getMessage(), ['reason' => PlatformAccountSignInException::REASON], 403);
        } catch (InviteRefusedException $e) {
            // Audit S1: the invite is not applied and no account is touched; an ordinary launch signs in as before
            return $this->error($e->getMessage(), $e->data(), 409);
        }

        if (!$user) {
            return $this->error("Bu bot orqali tizimga kirib bo'lmaydi. Iltimos, asosiy bot orqali kiring.", [], 403);
        }

        // Staff of a deactivated store stay refused (404) on either bot, decided on the account this sign-in returns
        // (not on another row of the same Telegram id, and whichever store link or bot it came through)
        if ($user->store_id !== null && !Store::where('id', $user->store_id)->where('is_active', true)->exists()) {
            return $this->error('Store not found or bot not configured.', [], 404);
        }

        // 5. Generate Token: a client that registers its device gets a short-lived access token and a refresh token
        $deviceTokens = $request->filled('device')
            ? $this->devices->signIn($user, $request->input('device'))
            : null;
        $token = $deviceTokens !== null ? $deviceTokens->accessToken : $this->generateTokenAction->execute($user);

        // 6. Resolve Actual Store (if user is attached to a different store e.g. via invite link)
        // A customer on the global bot without an active `store_<uuid>` link gets `store: null`
        $resolvedStore = $user->store_id ? Store::with('branches')->find($user->store_id) : $store?->load('branches');

        // 7. Return Response
        return $this->success(array_merge([
            'token' => $token,
            'user' => $user,
            'store' => $resolvedStore,
            'sms_verification_required' => \App\Services\Sms\SmsDriver::verificationRequired(),
            // T3 step 4: what the launch was (signed start_param only) and, for a store link, the store to open.
            // An ordinary sign-in reads nothing for it
            'start' => app(AttributionRecorder::class)->launch($user, $signedStart),
            // Phase 9 (plan 2.6): `deletion` {state, execute_after | held_reason}, ONLY for an account whose deletion is
            // waiting; every other answer keeps the exact shape existing clients know (no key at all)
        ], self::deletionOf($user), $deviceTokens?->toArray() ?? []), 'Authenticated successfully.');
    }

    /**
     * The `deletion` key of an answer to an existing client (the Mini App's sign-in, GET /user): present only while
     * the account's deletion is waiting. No query for an account that is not marked.
     *
     * @return array{deletion?: array{state: string, execute_after?: string, held_reason?: string}}
     */
    public static function deletionOf(\App\Models\User $user): array
    {
        $state = app(\App\Domain\Account\Deletion\AccountDeletion::class)->signInState($user);

        return $state === null ? [] : ['deletion' => $state];
    }
}
