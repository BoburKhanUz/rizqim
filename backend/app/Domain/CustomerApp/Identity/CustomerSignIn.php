<?php

namespace App\Domain\CustomerApp\Identity;

use App\Enums\DeviceType;
use App\Models\User;
use App\Services\Auth\AccountBlockedException;
use App\Services\Auth\AccountLinkingService;
use App\Services\Auth\DeviceService;
use App\Services\Auth\PlatformAccountSignInException;
use App\Services\Auth\TokenService;
use App\Services\Sms\SmsDriver;
use App\Support\RedisAway\StandIn;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9, C0-S1 (PHASE9 plan 3.1, 6.1): signing a customer in to the mobile app by phone, after the SMS code was
 * checked. An SMS code proves who holds the number now, not whose account it is, so a session is given only when:
 *
 * - no customer account holds the phone's proof: a new, empty customer (H2a);
 * - one does, this install signed in to it before and nobody ended that session since (it ran out): that account,
 *   and its holder is told (H2b; KnownDevices);
 * - one does, with Telegram, and the install is new: nothing until its holder confirms in Telegram (H2c, 202
 *   approval_required), and then the question below;
 * - one does and the install is new: "an account opened in <month> holds this phone: mine / not mine" (H2d, 202
 *   existing_account). "Mine" signs in and tells the account's Telegram and other installs; "not mine" (and
 *   "I cannot reach Telegram") opens a new, empty account that takes the phone's proof, leaving the old one as it was;
 * That new account is empty but not clean: the running cash ban and the promo uses of the one before it come along
 * under the phone's hash; the debt stays with the old account (AccountLinkingService::startAfresh, ErasedAccountMarkers).
 *
 * A code the Telegram bot sent to the account (signInByBotCode, H3a) is the holder's own word: the session at once.
 *
 * - several do: the app lists them by the month they were opened and the chosen one goes through the same (H2e, 409).
 *
 * Until a session is given the answers carry nothing of the account but that month. Staff and platform rows are
 * never signed in to here.
 */
class CustomerSignIn
{
    public const SIGNED_IN = 'Authenticated successfully.';

    public function __construct(
        protected AccountLinkingService $linking,
        protected KnownDevices $known,
        protected SignInApproval $approvals,
        protected AccountClaim $claims,
        protected SignInNotices $notices,
        protected DeviceService $devices,
        protected TokenService $tokens,
        protected BotMessages $bot,
        protected PhoneProofReturn $returns,
        protected BotCode $botCode,
    ) {}

    /**
     * The SMS code for $phone was correct.
     *
     * @throws PlatformAccountSignInException
     * @throws AccountBlockedException
     */
    public function signIn(string $phone, DeviceInfo $device): JsonResponse
    {
        return $this->linking->withPhoneLock($phone, function () use ($phone, $device) {
            $candidates = $this->linking->candidates($phone);

            if ($candidates->isEmpty()) {
                return $this->enter($this->linking->newCustomer($phone), $phone, $device, true);
            }

            if ($candidates->count() > 1) {
                return $this->offerSelection($candidates->all(), $phone, $device);
            }

            $user = $candidates->first();
            try {
                return $this->proceed($user, $phone, $device, $this->botCode->takeUnreachable($user, $phone));
            } catch (AccountErasedMeanwhile) {
                // The night's job erased the only candidate between the read and the lock: nobody holds the phone's
                // proof now, as if the code had come a moment later (H2a)
                return $this->enter($this->linking->newCustomer($phone), $phone, $device, true);
            }
        });
    }

    /**
     * H3a: a code that the bot sent to the Telegram of the phone's one account (BotCode). Whoever has it had it from the
     * account's holder, so nothing more is asked; the holder is told, as of every sign-in (H4). It says nothing of who
     * has the phone now: no account is opened or found by it, and the phone's proof is not renewed (open()).
     *
     * Null: refused (wrong, spent, over, or the phone is no longer that account's alone).
     *
     * @throws AccountBlockedException
     */
    public function signInByBotCode(string $phone, string $code, DeviceInfo $device): ?JsonResponse
    {
        return $this->linking->withPhoneLock($phone, function () use ($phone, $code, $device) {
            $user = $this->botCode->addressee($phone);
            if (!$this->botCode->fits($user, $phone, $code) || $user === null) {
                return null;
            }

            try {
                return $this->enter($user, $phone, $device, false, notify: true, botChat: (string) $user->telegram_id);
            } catch (AccountErasedMeanwhile) {
                return null;
            }
        });
    }

    /**
     * The account picked out of several (POST /auth/phone/select-account with `ref`).
     *
     * @throws IdentityRefusal 422 selection_invalid
     */
    public function select(string $selectionToken, string $ref): JsonResponse
    {
        // Spent whatever the outcome: a wrong guess does not leave it usable
        $key = self::selectionKey($selectionToken);
        $entry = Tokens::opened(Cache::lock($key . ':redeem', 10)->block(5, fn () => StandIn::memory()->pull($key)));
        $userId = $entry !== null ? ($entry['refs'][$ref] ?? null) : null;

        if ($entry === null || !is_int($userId)) {
            throw new IdentityRefusal('selection_invalid', 422);
        }

        $phone = (string) $entry['phone'];
        $device = DeviceInfo::fromArray((array) $entry['device']);

        return $this->linking->withPhoneLock($phone, function () use ($phone, $device, $userId) {
            // Still an account this phone signs in to (the proof may have moved meanwhile)
            $user = $this->linking->candidates($phone)->firstWhere('id', $userId);
            if (!$user) {
                throw new IdentityRefusal('selection_invalid', 422);
            }

            try {
                return $this->proceed($user, $phone, $device);
            } catch (AccountErasedMeanwhile) {
                throw new IdentityRefusal('selection_invalid', 422);
            }
        });
    }

    /**
     * POST /auth/phone/approval: the state of the Telegram confirmation. Approved: the "mine / not mine" question,
     * handed out once.
     *
     * @throws IdentityRefusal 410 approval_denied, approval_expired
     */
    public function approval(string $approvalToken): JsonResponse
    {
        ['state' => $state, 'entry' => $entry] = $this->approvals->read($approvalToken);

        if ($state !== SignInApproval::APPROVED) {
            return self::answer(['state' => 'pending']);
        }

        $user = User::find($entry['user_id']);
        if (!$user) {
            throw new IdentityRefusal('approval_expired', 410);
        }

        return self::answer(['state' => 'approved'] + $this->claims->issue($user, (string) $entry['phone'], DeviceInfo::fromArray((array) $entry['device']), approved: true));
    }

    /**
     * POST /auth/phone/approval/decline ("Telegram'ga kira olmayman"): at once, a new empty account.
     *
     * @throws IdentityRefusal 410 approval_denied, approval_expired
     */
    public function decline(string $approvalToken): JsonResponse
    {
        $entry = $this->approvals->giveUp($approvalToken);

        return $this->afresh((string) $entry['phone'], User::find($entry['user_id']), DeviceInfo::fromArray((array) $entry['device']), 'approval_expired');
    }

    /**
     * POST /auth/phone/claim.
     *
     * @throws IdentityRefusal 410 claim_expired
     */
    public function claim(string $claimToken, string $answer): JsonResponse
    {
        ['user_id' => $userId, 'phone' => $phone, 'device' => $device, 'approved' => $approved] = $this->claims->redeem($claimToken);

        if ($answer !== 'mine') {
            return $this->afresh($phone, User::find($userId), $device, 'claim_expired');
        }

        return $this->linking->withPhoneLock($phone, function () use ($phone, $device, $userId, $approved) {
            // The account must still hold the phone's proof: it may have moved since the token was issued
            $user = $this->linking->candidates($phone)->firstWhere('id', $userId);
            if (!$user) {
                throw new IdentityRefusal('claim_expired', 410);
            }

            return $this->enter($user, $phone, $device, false, notify: true, approved: $approved);
        });
    }

    /**
     * The store reviewers' account: no confirmation steps.
     */
    public function enterReview(User $user, string $phone, DeviceInfo $device, bool $created): JsonResponse
    {
        return $this->enter($user, $phone, $device, $created, review: true);
    }

    /**
     * One account holds the phone: a known install signs in, a new one is asked first.
     *
     * @param  bool  $unreachable Telegram said that the bot cannot write to the holder (BotCode::takeUnreachable): the
     *                            confirmation would never come, so the account is asked about as one without Telegram
     */
    private function proceed(User $user, string $phone, DeviceInfo $device, bool $unreachable = false): JsonResponse
    {
        // P4-31: as every sign-in answers a blocked account (and no bot message, no new account for its phone)
        AccountBlockedException::guard($user);

        // A session that ran out on this install: given again, and the holder is told (Telegram, other installs)
        if ($this->known->knows($user, $device->uuidHash)) {
            return $this->enter($user, $phone, $device, false, notify: true);
        }

        if (AccountLinkingService::hasTelegram($user) && !$unreachable) {
            $request = $this->approvals->open($user, $phone, $device);

            return self::answer([
                'reason' => 'approval_required',
                'approval_token' => $request['token'],
                'match_code' => $request['match_code'],
                'expires_in' => $request['expires_in'],
            ], 'Telegram orqali tasdiqlang.', 202);
        }

        return self::answer(['reason' => 'existing_account'] + $this->claims->issue($user, $phone, $device), 'Bu raqamda oldin ochilgan hisob bor.', 202);
    }

    /**
     * @param  array<int, User>  $candidates
     */
    private function offerSelection(array $candidates, string $phone, DeviceInfo $device): JsonResponse
    {
        $ttl = max(60, (int) config('customer_app.selection.ttl', 300));
        $token = 'sel_' . Tokens::secret();
        $refs = [];
        $accounts = [];

        foreach ($candidates as $candidate) {
            $ref = Tokens::publicId();
            $refs[$ref] = (int) $candidate->id;
            // Nothing that names the holder: only when the account was opened
            $accounts[] = ['ref' => $ref, 'opened_month' => AccountClaim::openedMonth($candidate)];
        }

        StandIn::memory()->put(self::selectionKey($token), Tokens::sealed(['phone' => $phone, 'device' => $device->toArray(), 'refs' => $refs]), $ttl);

        return response()->json([
            'success' => false,
            'message' => 'Bu raqam bir nechta hisobga biriktirilgan. Qaysi biriga kirishni tanlang.',
            'data' => ['reason' => 'account_selection_required', 'selection_token' => $token, 'selection_expires_in' => $ttl, 'accounts' => $accounts],
        ], 409);
    }

    /**
     * "Not mine" / "I cannot reach Telegram": a new, empty account takes the phone's proof; the old account stays as
     * it is without it, its Telegram is told, and for 30 days it can take the proof back (PhoneProofReturn).
     *
     * @param  string  $stale the refusal when the old account no longer holds the proof: the question the token
     *                        answered is over (two tokens of one account both answered "not mine" open one account)
     *
     * @throws IdentityRefusal 410 $stale, 429 new_account_limit
     */
    private function afresh(string $phone, ?User $previous, DeviceInfo $device, string $stale): JsonResponse
    {
        return $this->linking->withPhoneLock($phone, function () use ($phone, $previous, $device, $stale) {
            if (!$previous) {
                throw new IdentityRefusal($stale, 410);
            }
            AccountBlockedException::guard($previous);
            // At most three new accounts in 30 days for one previous account (and the accounts it lost the proof to)
            $chain = $this->returns->chain($previous);
            $this->returns->guardLimit($chain);
            $user = $this->linking->startAfresh($phone, $previous);
            if (!$user) {
                throw new IdentityRefusal($stale, 410);
            }

            // The new taker replaces the proof of the earlier takers that hold nothing (no order, address or balance)
            // and no Telegram, so the phone does not gather a row of empty accounts that all hold its proof
            foreach (User::whereIn('id', $chain->pluck('taken_by_user_id')->all())->whereKeyNot($previous->id)->where('phone', $phone)
                ->whereNotNull('phone_verified_at')->limit(20)->get() as $earlier) {
                if (!AccountLinkingService::hasTelegram($earlier) && $this->linking->isEmpty($earlier)) {
                    $earlier->forceFill(['phone_verified_at' => null])->save();
                }
            }

            $this->returns->record($previous, $user);
            if (AccountLinkingService::hasTelegram($previous)) {
                $this->bot->send((string) $previous->telegram_id, BotMessages::proofMoved($phone));
            }

            return $this->enter($user, $phone, $device, true);
        });
    }

    /**
     * Gives the session: the proof is renewed (H5: an SMS code was just checked), the install is registered and
     * becomes known, and the sign-in answer of every other login is returned, plus `deletion`.
     *
     * One transaction, under the account's lock (the first lock of the eraser, a deletion request and the markers
     * too): the row is read again, and an account erased since it was found gets nothing written to it, no phone, no
     * device and no session.
     *
     * @param  string|null  $botChat the Telegram account whose code from the bot signs in here (no SMS code was checked):
     *                               the row must still be the phone's one account with that Telegram
     *
     * @throws AccountErasedMeanwhile
     */
    private function enter(User $user, string $phone, DeviceInfo $device, bool $created, bool $notify = false, bool $review = false, bool $approved = false, ?string $botChat = null): JsonResponse
    {
        [$user, $issued] = DB::transaction(function () use ($user, $phone, $device, $created, $notify, $review, $approved, $botChat) {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();
            if (!$locked || $locked->getAttribute('erased_at') !== null) {
                throw new AccountErasedMeanwhile();
            }
            if ($botChat !== null) {
                $now = $this->botCode->addressee($phone);
                if ($now === null || (int) $now->id !== (int) $locked->id || (string) $now->telegram_id !== $botChat) {
                    throw new AccountErasedMeanwhile();
                }
            }
            // A row created in this request goes on as it was written (the answer below)
            $account = $created ? $user : $locked;

            return [$account, $this->open($account, $phone, $device, $created, $notify, $review, $approved, $botChat)];
        });

        return self::answer([
            'token' => $issued['token'],
            'token_expires_at' => $issued['token_expires_at'],
            'refresh_token' => $issued['refresh_token'],
            'refresh_token_expires_at' => $issued['refresh_token_expires_at'],
            // A row created in this request carries what was written; a row read from the table carries it all
            'user' => $created ? $user : $user->fresh(),
            'store' => null,
            'sms_verification_required' => SmsDriver::verificationRequired(),
            'is_new_user' => $created,
            'device' => $issued['device'],
            // Null, or the state of the account's pending deletion (contract 6.1)
            'deletion' => app(\App\Domain\Account\Deletion\AccountDeletion::class)->signInState($user),
        ], self::SIGNED_IN);
    }

    /**
     * What enter() writes, inside its transaction.
     *
     * @return array<string, mixed>
     */
    private function open(User $user, string $phone, DeviceInfo $device, bool $created, bool $notify, bool $review, bool $approved, ?string $botChat): array
    {
        AccountBlockedException::guard($user);

        if (!$created && !$review && $botChat === null) {
            $this->linking->proveBySms($user, $phone);
        }
        if ($botChat !== null) {
            // The bot's code proved the Telegram account and not the phone: H5's proof stays as it is, and only what is
            // kept under this Telegram id comes back, as at a sign-in by Telegram
            app(\App\Domain\Account\Deletion\ErasedAccountMarkers::class)->applyTo($user, telegramId: $botChat);
        } elseif (!$review) {
            // C0-I1: what an erased account of this phone left behind (a debt, a cash ban, promo uses) comes back
            // to the account the phone's SMS code opens, a new one first of all
            app(\App\Domain\Account\Deletion\ErasedAccountMarkers::class)->applyTo($user, $phone);
        }

        // The install's own devices row when it is a known install; a new row otherwise. What the app sent as its
        // uuid is never looked up among devices.uuid: that value is readable (GET /devices, the control centre), and
        // whoever sent it would take the row and end its sessions
        $row = $this->devices->register($user, array_filter([
            'type' => DeviceType::CUSTOMER_MOBILE->value,
            'uuid' => $this->known->deviceOf($user, $device->uuidHash)?->uuid,
            'name' => $device->name,
            'platform' => $device->platform,
            'app_version' => $device->appVersion,
            'push_token' => $device->pushToken,
        ], fn ($value) => $value !== null));
        $tokens = $this->tokens->issuePair($user, $row);

        // Known by what the app itself sent, and by nothing the server ever shows. A code from the bot does not vouch for
        // the install, unlike the approval: the holder saw no device with it, and a code can be talked out of somebody
        $this->known->remember($user, $row, $device->uuidHash, vouched: $created || $approved);

        if ($notify) {
            $this->notices->record($user, $row, $device, $approved);
        }

        return $tokens->toArray();
    }

    private static function selectionKey(string $token): string
    {
        return 'auth:select:' . Tokens::hash($token);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function answer(array $data, string $message = '', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data === [] ? new \stdClass() : $data], $status);
    }
}
