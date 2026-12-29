<?php

namespace App\Domain\CustomerApp\Identity;

use App\Models\User;
use App\Support\RedisAway\StandIn;
use Illuminate\Support\Facades\Cache;

/**
 * Phase 9, C0-S1 (plan 3.1, H2d): "this phone holds an account opened in <month>: mine / not mine". The app gets a
 * `claim_token` (256 random bits; only the SHA-256 is kept) and the month the account was opened, nothing else about
 * it. The token is bound to the account, the phone and the install of the sign-in it came from, lives
 * customer_app.claim.ttl seconds and is spent by its first use, whatever the answer.
 */
class AccountClaim
{
    /**
     * @param  bool  $approved the account's holder approved this sign-in in the Telegram bot (set by the server only)
     * @return array{claim_token: string, opened_month: string, expires_in: int}
     */
    public function issue(User $user, string $phone, DeviceInfo $device, bool $approved = false): array
    {
        $ttl = max(60, (int) config('customer_app.claim.ttl', 600));
        $token = Tokens::secret();

        StandIn::memory()->put(self::key($token), Tokens::sealed(['user_id' => (int) $user->id, 'phone' => $phone, 'device' => $device->toArray(), 'approved' => $approved]), $ttl);

        return ['claim_token' => $token, 'opened_month' => self::openedMonth($user), 'expires_in' => $ttl];
    }

    /**
     * Spends the token.
     *
     * @return array{user_id: int, phone: string, device: DeviceInfo, approved: bool}
     *
     * @throws IdentityRefusal 410 claim_expired (expired, unknown or used)
     */
    public function redeem(string $token): array
    {
        // Read and forget under a lock: two requests with one token get one entry
        $key = self::key($token);
        $entry = Tokens::opened(Cache::lock($key . ':redeem', 10)->block(5, fn () => StandIn::memory()->pull($key)));

        if ($entry === null) {
            throw new IdentityRefusal('claim_expired', 410);
        }

        return ['user_id' => (int) $entry['user_id'], 'phone' => (string) $entry['phone'], 'device' => DeviceInfo::fromArray((array) $entry['device']),
            'approved' => ($entry['approved'] ?? false) === true];
    }

    /**
     * The month the account was opened, Tashkent time: all the app is told about an account it is not signed in to.
     */
    public static function openedMonth(User $user): string
    {
        return ($user->created_at ?? now())->copy()->setTimezone('Asia/Tashkent')->format('Y-m');
    }

    private static function key(string $token): string
    {
        return 'auth:claim:' . Tokens::hash($token);
    }
}
