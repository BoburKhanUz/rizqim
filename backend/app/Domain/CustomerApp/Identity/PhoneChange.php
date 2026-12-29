<?php

namespace App\Domain\CustomerApp\Identity;

use App\Enums\UserRole;
use App\Models\Device;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditRedactor;
use App\Services\Auth\AccountLinkingService;
use App\Services\Auth\PhoneOtpService;
use App\Support\RedisAway\StandIn;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9, C0-S1 (plan 3.1, "Raqamni o'zgartirish"): changing the account's phone from an app session. A session
 * alone is not enough (a stolen one must not carry the account away): first the caller proves the account is theirs,
 * in Telegram when the account has it (picking the number, as a sign-in on a new device), else with an SMS code sent
 * to the OLD phone; then the new phone with an SMS code. On success the phone and its proof change, the account's
 * other app sessions end and its other installs are forgotten, and its Telegram is told.
 *
 * The `change_token` (256 random bits, only the SHA-256 kept, customer_app.phone_change.ttl seconds) is bound to the
 * account and the install that started the change.
 */
class PhoneChange
{
    public const OLD_PHONE = 'old_phone';
    public const TELEGRAM = 'telegram';

    public function __construct(
        protected PhoneOtpService $otp,
        protected SignInApproval $approvals,
        protected AccountLinkingService $linking,
        protected KnownDevices $known,
        protected BotMessages $bot,
        protected AuditLogger $audit,
    ) {}

    /**
     * @return array{change_token: string, method: string, match_code?: string, expires_in: int}
     *
     * @throws IdentityRefusal 403 not_app_session, 422 same_phone
     */
    public function start(User $user, ?Device $device, string $newPhone): array
    {
        // Only a customer's own app session: never the Mini App's token, a staff or a platform account
        if ($device === null || $user->role !== UserRole::CUSTOMER || $user->isPlatformAccount()) {
            throw new IdentityRefusal('not_app_session', 403);
        }
        // The store reviewers' account keeps its configured number (and that number is never texted)
        if ($user->is_app_review) {
            throw new IdentityRefusal('review_account', 409);
        }
        if ($user->phone === $newPhone) {
            throw new IdentityRefusal('same_phone', 422);
        }

        $ttl = max(60, (int) config('customer_app.phone_change.ttl', 900));
        $token = Tokens::secret();
        $entry = [
            'user_id' => (int) $user->id,
            'device_id' => (int) $device->id,
            'old_phone' => $user->phone,
            'new_phone' => $newPhone,
            'proved' => false,
            'approval_id' => null,
            'expires_at' => now()->getTimestamp() + $ttl,
        ];

        if (AccountLinkingService::hasTelegram($user)) {
            $info = new DeviceInfo(DeviceInfo::hash((string) $device->uuid), $device->name, $device->platform);
            $request = $this->approvals->open($user, (string) $user->phone, $info, SignInApproval::PHONE_CHANGE, $newPhone, $ttl);
            $this->put($token, ['method' => self::TELEGRAM, 'approval_id' => $request['id']] + $entry);

            return ['change_token' => $token, 'method' => self::TELEGRAM, 'match_code' => $request['match_code'], 'expires_in' => $ttl];
        }

        if (blank($user->phone)) {
            // No Telegram and no phone to send the code to: nothing proves the account from here (support does)
            throw new IdentityRefusal('not_app_session', 403);
        }

        $this->sms((string) $user->phone);
        $this->put($token, ['method' => self::OLD_PHONE] + $entry);

        return ['change_token' => $token, 'method' => self::OLD_PHONE, 'expires_in' => $ttl];
    }

    /**
     * @return 'pending'|'proved'
     *
     * @throws IdentityRefusal 422 code_invalid, 410 change_denied, change_expired
     */
    public function prove(User $user, ?Device $device, string $token, ?string $code): string
    {
        return $this->locked($token, function () use ($user, $device, $token, $code) {
            $entry = $this->entry($user, $device, $token);

            if ($entry['proved']) {
                return 'proved';
            }

            if ($entry['method'] === self::TELEGRAM) {
                $state = $this->approvals->state((string) $entry['approval_id']);
                if ($state === SignInApproval::PENDING) {
                    return 'pending';
                }
                if ($state !== SignInApproval::APPROVED) {
                    StandIn::memory()->forget(self::key($token));
                    throw new IdentityRefusal($state === SignInApproval::DENIED ? 'change_denied' : 'change_expired', 410);
                }
            } elseif ($code === null || $this->otp->verify((string) $entry['old_phone'], $code) !== null) {
                throw new IdentityRefusal('code_invalid', 422);
            }

            // Proved: the code for the new phone goes out now
            $this->sms((string) $entry['new_phone']);
            $this->put($token, ['proved' => true] + $entry);

            return 'proved';
        });
    }

    /**
     * @throws IdentityRefusal 409 not_proved, phone_taken; 422 code_invalid; 410 change_expired
     */
    public function finish(User $user, ?Device $device, string $token, string $code): User
    {
        return $this->locked($token, function () use ($user, $device, $token, $code) {
            $entry = $this->entry($user, $device, $token);
            $newPhone = (string) $entry['new_phone'];
            if ($device === null) {
                throw new IdentityRefusal('change_expired', 410);
            }

            if (!$entry['proved']) {
                throw new IdentityRefusal('not_proved', 409);
            }
            if ($this->otp->verify($newPhone, $code) !== null) {
                throw new IdentityRefusal('code_invalid', 422);
            }

            // Spent with the code, whatever follows
            StandIn::memory()->forget(self::key($token));

            return $this->linking->withPhoneLock($newPhone, fn () => DB::transaction(function () use ($user, $device, $newPhone) {
                $fresh = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

                // Said only here, to somebody who holds the new phone's SMS code: another customer holds its proof
                if ($this->linking->candidates($newPhone)->contains(fn (User $holder) => (int) $holder->id !== (int) $fresh->id)
                    || $this->linking->platformAccountHoldsPhone($newPhone)) {
                    throw new IdentityRefusal('phone_taken', 409);
                }

                $before = $fresh->phone;
                $this->linking->proveBySms($fresh, $newPhone);
                // C0-I1: a debtor does not shed the marker of the new phone by changing to it
                app(\App\Domain\Account\Deletion\ErasedAccountMarkers::class)->applyTo($fresh, $newPhone);

                AppSessions::closeOthers($fresh, $device);
                $this->known->forgetAll($fresh, $device);

                $this->audit->record('customer.phone_changed', $fresh, ['phone' => AuditRedactor::maskPhone($before)], ['phone' => AuditRedactor::maskPhone($newPhone)], [
                    'via' => 'app',
                ], ['actor' => $fresh, 'device' => $device, 'store_id' => null, 'branch_id' => null]);

                if (AccountLinkingService::hasTelegram($fresh)) {
                    $this->bot->send((string) $fresh->telegram_id, BotMessages::phoneChanged($newPhone));
                }

                return $fresh->fresh();
            }));
        });
    }

    /**
     * An SMS code, handed to the gateway after the response; 429 while the platform's SMS budget is used up.
     */
    private function sms(string $phone): void
    {
        if ($this->otp->sendAfterResponse($phone)['rate_limited']) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 60]);
        }
    }

    /**
     * The change this token names, for this account and this install only.
     *
     * @return array<string, mixed>
     *
     * @throws IdentityRefusal 410 change_expired
     */
    private function entry(User $user, ?Device $device, string $token): array
    {
        $entry = Tokens::opened(StandIn::memory()->get(self::key($token)), ['old_phone', 'new_phone']);

        if ($entry === null || ($entry['expires_at'] ?? 0) <= now()->getTimestamp() || $device === null
            || (int) $entry['user_id'] !== (int) $user->id || (int) $entry['device_id'] !== (int) $device->id) {
            throw new IdentityRefusal('change_expired', 410);
        }

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function put(string $token, array $entry): void
    {
        StandIn::memory()->put(self::key($token), Tokens::sealed($entry, ['old_phone', 'new_phone']), max(1, (int) $entry['expires_at'] - now()->getTimestamp()));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function locked(string $token, callable $callback): mixed
    {
        return Cache::lock(self::key($token) . ':lock', 10)->block(5, $callback);
    }

    private static function key(string $token): string
    {
        return 'auth:phone-change:' . Tokens::hash($token);
    }
}
