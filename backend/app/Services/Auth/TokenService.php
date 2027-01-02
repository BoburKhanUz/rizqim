<?php

namespace App\Services\Auth;

use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Device-bound sessions of the native apps: a short-lived Sanctum access token plus a rotating refresh token.
 *
 * Every refresh spends the presented refresh token and issues the next one in the same family. Presenting a spent
 * (or revoked) token again, or a token from another device, means it leaked: the whole family and its access tokens
 * are revoked, so both the thief and the real app have to sign in again. Only SHA-256 hashes are stored.
 *
 * One exception: the answer to a refresh got lost on the way and the app repeats the token it just spent
 * (unclaimedSuccessor).
 *
 * The Telegram Mini App does not use this (it re-authenticates with initData on a 401).
 */
class TokenService
{
    public const ACCESS_TOKEN_NAME = 'device-access';
    public const STAFF_SESSION_NAME = 'staff-session';
    // The only ability of a staff PIN session token: routes behind the `not-staff-session` middleware refuse it
    public const STAFF_SESSION_ABILITY = 'staff-session';
    public const TERMINAL_TOKEN_NAME = 'terminal';

    /** A person's own phone app: may repeat a spent refresh token for days (unclaimedSuccessor). Not a web session */
    private const PHONE_APPS = [DeviceType::CUSTOMER_MOBILE, DeviceType::COURIER, DeviceType::PARTNER_MOBILE];

    // The pause of refresh() after an attempt that met somebody's lock: the first and the longest, in ms (it doubles)
    private const FIRST_PAUSE = 15;
    private const LONGEST_PAUSE = 500;

    public function issuePair(User $user, Device $device, ?string $familyId = null): IssuedTokens
    {
        return DB::transaction(function () use ($user, $device, $familyId) {
            // A new sign-in on the device ends its older sessions: their refresh tokens stop working too. Refresh
            // tokens before access tokens, as everywhere here: two that end the same session never wait for each other
            if ($familyId === null) {
                self::revokeRefreshTokens(RefreshToken::where('user_id', $user->id)->where('device_id', $device->id));
            }

            // One live access token per user and device
            $this->deviceTokens($user, $device)->where('name', self::ACCESS_TOKEN_NAME)->delete();

            $accessExpiresAt = now()->addMinutes(max(1, (int) config('auth.tokens.access_ttl', 15)));
            $access = $this->createDeviceToken($user, $device, self::ACCESS_TOKEN_NAME, ['*'], $accessExpiresAt);

            $refreshPlain = 'rt_' . Str::random(64);
            $refreshExpiresAt = now()->addDays(max(1, (int) config('auth.tokens.refresh_ttl_days', 30)));

            $refresh = RefreshToken::create([
                'user_id' => $user->id,
                'device_id' => $device->id,
                'family_id' => $familyId ?? (string) Str::uuid(),
                'token_hash' => self::hash($refreshPlain),
                'access_token_id' => $access->accessToken->getKey(),
                'expires_at' => $refreshExpiresAt,
            ]);

            return new IssuedTokens($access->plainTextToken, $accessExpiresAt, $refreshPlain, $refreshExpiresAt, $device, (int) $refresh->getKey());
        });
    }

    /**
     * Spend a refresh token and issue the next pair.
     *
     * @throws AuthTokenException
     */
    public function refresh(string $refreshToken, string $deviceUuid): IssuedTokens
    {
        // It gives way to whoever holds a row it needs until this time is over, however long one attempt takes (a
        // lock_timeout, a slow machine). Every attempt is an ERROR line in PostgreSQL's log: the pauses grow, about 12
        // attempts in all
        $giveUpAt = hrtime(true) + 1_000_000 * (int) config('auth.tokens.refresh_lock_wait_ms', 2500);

        // The rejection is thrown after the transaction commits, so a family revoked for reuse stays revoked
        for ($pause = self::FIRST_PAUSE; ; $pause = min(2 * $pause, self::LONGEST_PAUSE)) {
            try {
                $result = DB::transaction(fn () => $this->spend($refreshToken, $deviceUuid));
                break;
            } catch (QueryException $e) {
                if ((string) $e->getCode() !== '55P03') { // lock_not_available (NOWAIT, or a lock_timeout)
                    throw $e;
                }
                $left = intdiv($giveUpAt - hrtime(true), 1000);
                if ($left <= 0) {
                    // The wording Laravel and App\Support\ConcurrencyFailure know: answered 503 server_busy, nothing spent
                    throw new DeadlockException('Lock wait timeout exceeded; try restarting transaction', 0, $e);
                }
                usleep(min($left, 1000 * random_int(intdiv($pause, 2), $pause)));
            }
        }

        if ($result instanceof IssuedTokens) {
            return $result;
        }

        throw new AuthTokenException(
            $result === 'reused'
                ? "Xavfsizlik uchun hisobingizdan chiqarildingiz. Qaytadan kiring."
                : "Kirish vaqti tugadi. Qaytadan kiring.",
            "refresh_{$result}",
        );
    }

    /**
     * One attempt of refresh(), in its transaction: the next pair, or why there is none.
     *
     * Locks: two repeats of one token wait for each other on its row, the first lock taken. Every later one is taken
     * with NOWAIT: a sign-out, a revoked device or a block may hold it and be waiting for the first (they update the
     * account's tokens in no set order), so the attempt is rolled back and made again rather than deadlock. The
     * account's and the device's rows are read under a lock too: a block or a revocation either is seen here, or
     * begins after this commit and finds the new pair.
     */
    private function spend(string $refreshToken, string $deviceUuid): IssuedTokens|string
    {
        $current = RefreshToken::where('token_hash', self::hash($refreshToken))->lockForUpdate()->first();

        if (!$current) {
            return 'invalid';
        }

        $user = User::whereKey($current->user_id)->lock('for share nowait')->first();
        $device = Device::whereKey($current->device_id)->lock('for no key update nowait')->first();
        // The answer carries the device's signed-in user (Device::toPublicArray shows it only when loaded): a web
        // client restoring its session from the refresh cookie learns who is signed in from it
        if ($device && $user && (int) $device->user_id === (int) $user->id) {
            $device->setRelation('user', $user);
        }
        $rightDevice = $device && !$device->isRevoked() && hash_equals($device->uuid, $deviceUuid)
            && (int) $device->user_id === (int) $current->user_id;

        // The answer to a refresh got lost on the way (network drop) and the app retries with the token it just
        // spent: rotate once more, ending the pair the app never received, instead of logging it out
        if ($current->used_at !== null && $current->revoked_at === null && $device && $rightDevice && $user
            && !$this->holdsNoAppSession($user)
            && ($successor = $this->unclaimedSuccessor($current, $device)) !== null) {
            $this->revokeToken($successor);
            $current->forceFill(['grace_used_at' => now(), 'grace_uses' => $current->grace_uses + 1])->save();
            $next = $this->issuePair($user, $device, $current->family_id);
            $current->forceFill(['replaced_by_id' => $next->refreshTokenId])->save();

            return $next;
        }

        // Spent before: somebody else holds a copy of it. A logged-out (revoked) one is simply dead
        if ($current->used_at !== null || $current->revoked_at !== null) {
            $this->endFamily($current->family_id, $device);

            return $current->used_at !== null ? 'reused' : 'invalid';
        }

        if (!$device || !$rightDevice) {
            $this->endFamily($current->family_id, $device);

            return 'invalid';
        }

        if ($current->expires_at->isPast() || !$user) {
            $current->forceFill(['revoked_at' => now()])->save();
            $this->sessionEnded($device);

            return 'expired';
        }

        // A refresh token such an account got earlier mints nothing
        if ($this->holdsNoAppSession($user)) {
            $this->endFamily($current->family_id, $device);

            return 'invalid';
        }

        $current->forceFill(['used_at' => now()])->save();
        if ($current->access_token_id) {
            PersonalAccessToken::whereKey($current->access_token_id)->delete();
        }

        $device->forceFill(['last_seen_at' => now()])->save();

        $next = $this->issuePair($user, $device, $current->family_id);
        $current->forceFill(['replaced_by_id' => $next->refreshTokenId])->save();

        return $next;
    }

    /**
     * P4-25: a superadmin / platform account; and the store reviewers' once the review is over (StaffReview); and a RIZQIM
     * courier who was blocked, or while RIZQIM's couriers are switched off, unless they still have food to bring, or may have (Fleet::mayFinish). A
     * RIZQIM agent never: their session is one launch of the Mini App, without a refresh token (docs/AGENTS.md).
     */
    private function holdsNoAppSession(User $user): bool
    {
        return $user->isPlatformAccount() || $user->role === \App\Enums\UserRole::AGENT || app(StaffReview::class)->isClosed($user)
            || ($user->role === \App\Enums\UserRole::FLEET_COURIER && !app(\App\Domain\Fleet\FleetCouriers::class)->maySignIn((int) $user->id)
                && !\App\Domain\Fleet\Fleet::mayFinish((int) $user->id));
    }

    /**
     * The pair issued when $spent was spent, if the app has evidently not received it. Anything else presenting a
     * spent token is a replay.
     *
     * - A person's phone app (PHONE_APPS): use shows whether the answer arrived, not time. A phone repeats when it is
     *   back in coverage or awake, hours later. Neither token of the pair was ever used, $spent was spent in the last
     *   auth.tokens.refresh_repeat_days (3; 0 = the rule below) and repeated fewer than refresh_repeat_max times, and
     *   neither it nor the pair has run out. Use of the access token is its last_used_at: the first request that
     *   authenticates with it writes it at once, before the request is answered or refused (only later writes are
     *   throttled: App\Auth\ThrottlesLastUsedAt). A row that is gone proves nothing, so it counts as used;
     *   auth:prune-tokens keeps the never used ones for this.
     * - Everything else (web sessions): $spent was spent within auth.tokens.refresh_grace_seconds, no repeat has used
     *   the grace yet, and the refresh token of the pair is unused.
     */
    private function unclaimedSuccessor(RefreshToken $spent, Device $device): ?RefreshToken
    {
        if ($spent->used_at === null || $spent->replaced_by_id === null) {
            return null;
        }

        $grace = min(60, (int) config('auth.tokens.refresh_grace_seconds', 30));
        $inGrace = $grace > 0 && $spent->used_at->gte(now()->subSeconds($grace));
        $days = (int) config('auth.tokens.refresh_repeat_days', 3);
        // Without Sanctum's record of use (sanctum.last_used_at off) nothing shows whether the pair arrived
        $byUse = $days > 0 && config('sanctum.last_used_at', true) && in_array($device->type, self::PHONE_APPS, true);

        $allowed = $byUse
            ? $spent->grace_uses < (int) config('auth.tokens.refresh_repeat_max', 10)
                && ($inGrace || ($spent->used_at->gte(now()->subDays($days)) && $spent->expires_at->isFuture()))
            : $inGrace && $spent->grace_used_at === null;
        if (!$allowed) {
            return null;
        }

        $successor = RefreshToken::whereKey($spent->replaced_by_id)
            ->where('family_id', $spent->family_id)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->lock('for update nowait')
            ->first();
        if (!$successor || !$byUse) {
            return $successor;
        }

        $neverUsed = $successor->expires_at->isFuture() && PersonalAccessToken::whereKey($successor->access_token_id)
            ->whereNull('last_used_at')->lock('for update nowait')->first(['id']) !== null;

        return $neverUsed ? $successor : null;
    }

    /**
     * Revoke one refresh token and the access token issued with it.
     */
    private function revokeToken(RefreshToken $token): void
    {
        $token->forceFill(['revoked_at' => now()])->save();
        if ($token->access_token_id) {
            PersonalAccessToken::whereKey($token->access_token_id)->delete();
        }
    }

    /**
     * Log one device out: its refresh tokens and every token of the user bound to it.
     */
    public function revokeUserDevice(User $user, Device $device): void
    {
        self::revokeRefreshTokens(RefreshToken::where('user_id', $user->id)->where('device_id', $device->id));
        $this->deviceTokens($user, $device)->delete();
        // Signed out: this install must not keep receiving the person's pushes (P1-22)
        $device->forceFill(['push_token' => null])->save();
        $this->sessionEnded($device);
    }

    /**
     * Log a user out everywhere: every token (Mini App, apps, staff PIN sessions) and refresh token. $storeId: the store
     * they worked in, when their row no longer says it. $ownDoing: the person asked for it themself (CourierSignOut::account).
     */
    public function revokeAllForUser(User $user, ?int $storeId = null, bool $ownDoing = false): void
    {
        self::revokeRefreshTokens(RefreshToken::where('user_id', $user->id));
        $user->tokens()->delete();
        // Phase 7 (K1): signed out everywhere, a courier's shift ends too, or waits for the staff (food on the way)
        app(\App\Domain\Courier\Shifts\CourierSignOut::class)->account($user, $storeId, $ownDoing);
        Device::where('user_id', $user->id)->whereNotNull('push_token')->update(['push_token' => null]);
    }

    /**
     * End the user's app sessions on every device (refresh token families and their access tokens), e.g. when their
     * staff login phone changes or is cleared (P1-34). The Mini App token (Telegram) and terminal PIN sessions
     * (bound to a paired terminal and the PIN, not to the phone) stay. $ownDoing: as for revokeAllForUser().
     */
    public function revokeAppSessions(User $user, bool $ownDoing = false): void
    {
        self::revokeRefreshTokens(RefreshToken::where('user_id', $user->id));
        $user->tokens()->where('name', self::ACCESS_TOKEN_NAME)->delete();
        // Phase 7 (K1): signed out everywhere, a courier's shift ends too, or waits for the staff (food on the way)
        app(\App\Domain\Courier\Shifts\CourierSignOut::class)->account($user, ownDoing: $ownDoing);
        // The apps signed out must not keep receiving the person's pushes (P1-22)
        Device::where('user_id', $user->id)->whereNotNull('push_token')->update(['push_token' => null]);
    }

    /**
     * End everything bound to a device: its own terminal token, staff sessions on it, refreshable app sessions.
     */
    public function revokeDevice(Device $device): void
    {
        self::revokeRefreshTokens(RefreshToken::where('device_id', $device->id));
        PersonalAccessToken::where('device_id', $device->id)->delete();
    }

    /** $device: the family's own (a family never leaves the device it was issued to). */
    public function revokeFamily(string $familyId, ?Device $device): void
    {
        self::revokeRefreshTokens(RefreshToken::where('family_id', $familyId));
        $accessTokens = RefreshToken::where('family_id', $familyId)->whereNotNull('access_token_id')->pluck('access_token_id');
        PersonalAccessToken::whereIn('id', $accessTokens->all())->delete();
        $this->sessionEnded($device);
    }

    /** Phase 7 (K1): a courier's shift ends with the last session of its phone, after the commit */
    private function sessionEnded(?Device $device): void
    {
        if ($device !== null) {
            app(\App\Domain\Courier\Shifts\CourierSignOut::class)->session($device);
        }
    }

    /**
     * revokeFamily() for spend(), which already holds a row of the family: the others are locked without waiting.
     */
    private function endFamily(string $familyId, ?Device $device): void
    {
        RefreshToken::where('family_id', $familyId)->whereNull('revoked_at')->lock('for update nowait')->pluck('id');
        $this->revokeFamily($familyId, $device);
    }

    /**
     * Whether a session can still go on on the device: a refresh token that is neither spent, revoked nor run out.
     */
    public static function hasLiveSession(Device $device): bool
    {
        return RefreshToken::where('device_id', $device->id)->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
    }

    /**
     * Revoke the live ones of $tokens; returns how many. Again until none is left: an UPDATE that waited for a refresh
     * in progress does not see the token that refresh has just added.
     *
     * Whatever ends sessions revokes their refresh tokens here, never with an UPDATE or DELETE of its own, and deletes
     * the access tokens after it: only then can no refresh add another one.
     *
     * @param  Builder<RefreshToken>  $tokens
     */
    public static function revokeRefreshTokens(Builder $tokens): int
    {
        $live = $tokens->clone()->whereNull('revoked_at');
        for ($revoked = 0; ($n = $live->clone()->update(['revoked_at' => now()])) > 0; $revoked += $n) {
        }

        return $revoked;
    }

    /**
     * A Sanctum token bound to a device (personal_access_tokens.device_id).
     *
     * @param  User|Device  $tokenable
     * @param  list<string>  $abilities
     */
    public function createDeviceToken($tokenable, Device $device, string $name, array $abilities, ?Carbon $expiresAt): \Laravel\Sanctum\NewAccessToken
    {
        // P4-31: a blocked account gets no app session, refresh or staff PIN session (403 account_blocked)
        AccountBlockedException::guard($tokenable);

        $token = $tokenable->createToken($name, $abilities, $expiresAt);
        $token->accessToken->forceFill(['device_id' => $device->id])->save();

        return $token;
    }

    /**
     * @return Builder<PersonalAccessToken>
     */
    private function deviceTokens(User $user, Device $device): Builder
    {
        return PersonalAccessToken::query()
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->id)
            ->where('device_id', $device->id);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
