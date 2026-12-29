<?php

namespace App\Services\Auth;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\RedisAway\StandIn;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Staff PINs and PIN sign-in on a paired terminal.
 *
 * - An owner (or a manager, for staff of their branch ranked below them) sets a 4-6 digit PIN; only a bcrypt hash is
 *   kept and trivially guessable PINs (0000, 1234, 2580, ...) are refused.
 * - On a terminal, POST /devices/{device}/staff-session with the staff id (or staff code) and PIN returns a short-lived
 *   staff session token bound to that terminal. A new session on the terminal ends the previous one; revoking the
 *   terminal or changing the PIN ends them all.
 * - Failures are counted per terminal and person (AUTH_PIN_MAX_ATTEMPTS) and per person on all terminals
 *   (AUTH_PIN_MAX_ATTEMPTS_PER_USER); reaching either locks with a doubling delay. A failure counts for
 *   AUTH_PIN_FAILURE_WINDOW_SECONDS (an hour) and a success does not clear it (audit S7); the count is of one PIN, so a
 *   PIN set by the owner or a manager starts a clean one. Attempts for one person run one at
 *   a time under a cache lock, so parallel requests cannot share one count. Wrong PIN, unknown person, another
 *   store's person and a person without a PIN all get the same answer and the same bcrypt work, so the terminal
 *   cannot be used to find out who exists.
 */
class StaffPinService
{
    // Keypad patterns and other PINs people pick first
    private const WEAK = ['2580', '0852', '1379', '1397', '2468', '1357', '1122', '1212', '6969', '1004', '2000',
        '2020', '2021', '2022', '2023', '2024', '2025', '2026', '7777', '121212', '112233', '123123', '159753',
        '147258', '258369', '654321', '696969', '102030', '111222'];

    // A hash with the configured cost, checked when there is no real one so every attempt costs the same
    private static ?string $dummyHash = null;

    public function __construct(
        protected PermissionService $permissions,
        protected TokenService $tokens,
        protected AuditLogger $audit,
    ) {}

    /**
     * Why a PIN is not acceptable (Uzbek message), or null when it is.
     */
    public static function weakness(string $pin): ?string
    {
        if (!preg_match('/^\d{4,6}$/', $pin)) {
            return "PIN 4 tadan 6 tagacha raqamdan iborat bo'lishi kerak.";
        }

        $digits = array_map('intval', str_split($pin));
        $steps = array_unique(array_map(fn (int $i) => ($digits[$i + 1] - $digits[$i] + 10) % 10, range(0, count($digits) - 2)));

        // 0000, 1234, 9876, 7890 (constant step of 0, +1 or -1, wrapping)
        if (count($steps) === 1 && in_array($steps[0], [0, 1, 9], true)) {
            return "PIN juda oddiy (masalan 0000 yoki 1234). Boshqa PIN tanlang.";
        }

        // 1212, 123123, 4545: a short block repeated
        foreach ([1, 2, 3] as $size) {
            if (strlen($pin) % $size === 0 && strlen($pin) > $size && str_repeat(substr($pin, 0, $size), intdiv(strlen($pin), $size)) === $pin) {
                return "PIN juda oddiy (takrorlanuvchi raqamlar). Boshqa PIN tanlang.";
            }
        }

        if (in_array($pin, self::WEAK, true)) {
            return "PIN juda ko'p ishlatiladigan kodlardan. Boshqa PIN tanlang.";
        }

        return null;
    }

    /**
     * Whether $actor may set or reset $target's PIN: same store, a terminal role, ranked below the actor (or the
     * actor themselves; an owner manages everyone in the store), inside the actor's branch when they are tied to one.
     */
    public function canManagePin(User $actor, User $target): bool
    {
        if (!in_array($target->role, UserRole::terminalRoles(), true)) {
            return false;
        }

        if ($actor->role === UserRole::SUPER_ADMIN) {
            return $target->store_id !== null;
        }

        if (!$this->permissions->allows($actor, Permission::STAFF_PIN, $target)) {
            return false;
        }

        return $actor->is($target)
            || $actor->role === UserRole::OWNER
            || $target->role->rank() < $actor->role->rank();
    }

    /**
     * @throws \InvalidArgumentException with an Uzbek message for a weak PIN
     */
    public function setPin(User $target, string $pin, ?User $actor): void
    {
        if ($reason = self::weakness($pin)) {
            throw new \InvalidArgumentException($reason);
        }

        $hadPin = $target->hasPin();
        $staffCode = $target->staff_code;

        // A new staff code can collide with one given to somebody else at the same moment (unique per store): the
        // whole change is retried with a fresh code a few times
        for ($try = 1; ; $try++) {
            try {
                DB::transaction(function () use ($target, $pin, $actor, $hadPin, $staffCode) {
                    $target->forceFill([
                        'pin_hash' => Hash::make($pin),
                        'pin_set_at' => now(),
                        'staff_code' => $staffCode ?? $this->newStaffCode((int) $target->store_id),
                    ])->saveQuietly();

                    $this->endSessionsOf($target);

                    $this->audit->record($hadPin ? 'staff.pin_changed' : 'staff.pin_set', $target, [], [], [
                        'staff_name' => $target->name,
                        'role' => $target->role->value,
                    ], ['actor' => $actor, 'store_id' => $target->store_id, 'branch_id' => $target->branch_id]);
                });

                return;
            } catch (UniqueConstraintViolationException $e) {
                if ($staffCode !== null || $try >= 5) {
                    throw $e;
                }
            }
        }
    }

    public function resetPin(User $target, ?User $actor): void
    {
        DB::transaction(function () use ($target, $actor) {
            $target->forceFill(['pin_hash' => null, 'pin_set_at' => null])->saveQuietly();
            $this->endSessionsOf($target);

            $this->audit->record('staff.pin_reset', $target, [], [], [
                'staff_name' => $target->name,
                'role' => $target->role->value,
            ], ['actor' => $actor, 'store_id' => $target->store_id, 'branch_id' => $target->branch_id]);
        });
    }

    /**
     * Staff who can sign in on this terminal: its store, its branch (or store-wide staff), a terminal role, a PIN, not
     * blocked (review W3 S#1: a blocked person's PIN signs in nowhere and approves nothing, and they are not on the
     * terminal's staff list; to the terminal they look like a wrong PIN, as an unknown person does).
     *
     * @return \Illuminate\Database\Eloquent\Builder<User>
     */
    public function eligibleStaff(Device $device): \Illuminate\Database\Eloquent\Builder
    {
        return User::query()
            ->where('store_id', $device->store_id)
            ->whereIn('role', array_map(fn (UserRole $role) => $role->value, UserRole::terminalRoles()))
            ->whereNotNull('pin_hash')
            ->whereNull('blocked_at')
            ->when($device->branch_id, fn ($query, $branchId) => $query->where(
                fn ($query) => $query->where('branch_id', $branchId)->orWhereNull('branch_id')
            ));
    }

    /**
     * @return array{token: string, expires_at: Carbon, user: User}
     *
     * @throws AuthTokenException
     */
    public function startSession(Device $device, ?int $userId, ?string $staffCode, string $pin): array
    {
        $candidate = $this->verify($device, $userId, $staffCode, $pin);

        return DB::transaction(function () use ($device, $candidate) {
            // Switching staff: whoever was signed in on this terminal is signed out
            PersonalAccessToken::where('device_id', $device->id)->where('name', TokenService::STAFF_SESSION_NAME)->delete();

            $expiresAt = now()->addMinutes(max(1, (int) config('auth.tokens.staff_session_ttl', 720)));
            $token = $this->tokens->createDeviceToken($candidate, $device, TokenService::STAFF_SESSION_NAME, [TokenService::STAFF_SESSION_ABILITY], $expiresAt);

            $this->audit->record('staff.session_started', $candidate, [], [], [
                'staff_name' => $candidate->name,
                'role' => $candidate->role->value,
            ], ['actor' => $candidate, 'device' => $device, 'store_id' => $device->store_id, 'branch_id' => $device->branch_id]);

            return ['token' => $token->plainTextToken, 'expires_at' => $expiresAt, 'user' => $candidate];
        });
    }

    /**
     * The staff member whose PIN this is, on this terminal (eligibleStaff), with the same lockout, attempt lock and
     * uniform answers as a sign-in; nothing else happens (no session). P3-18: a manager's PIN approving one action on
     * a terminal (POST /pos/approvals) goes through here, so approvals and sign-ins share one failure count.
     *
     * @throws AuthTokenException
     */
    public function verify(Device $device, ?int $userId, ?string $staffCode, string $pin): User
    {
        $candidate = $device->store_id === null ? null : $this->eligibleStaff($device)
            ->when($userId !== null, fn ($query) => $query->whereKey($userId))
            ->when($userId === null, fn ($query) => $query->where('staff_code', (string) $staffCode))
            ->first();

        // Keyed on the person when they exist, else on what was typed, so both cases lock out alike
        $who = $candidate ? 'u' . $candidate->id : 'x' . sha1($device->store_id . '|' . ($userId ?? '') . '|' . ($staffCode ?? ''));

        // Review of S7: the failures are counted on the PIN they were made on (its generation: users.pin_set_at, which
        // only setPin moves, i.e. the owner or a manager who may manage this person's PIN, signed in themselves). A
        // new PIN so starts a clean count: without this, failures that no success clears any more kept a person
        // locked, or one slip from the next lockout, after their PIN was replaced. Nothing a guesser can do moves the
        // generation: the id and the staff code are the same person and PIN, a success changes nothing
        $counted = $candidate ? $who . ':g' . ($candidate->pin_set_at?->getTimestamp() ?? 0) : $who;

        // One attempt per person at a time, on every terminal: the lockout check, the bcrypt check and the failure
        // count happen as one step, so parallel requests are counted one by one instead of all reading the same count
        try {
            Cache::lock('pin-attempt:' . $who, 30)->block(
                max(1, (int) config('auth.pin.attempt_wait_seconds', 10)),
                fn () => $this->attempt($candidate, $pin, 'pin-lock:' . $device->id . ':' . $counted, 'pin-lock:any:' . $counted),
            );
        } catch (LockTimeoutException) {
            throw $this->lockedOut(5);
        }

        // attempt() only returns for the right PIN of a real person
        if ($candidate === null) {
            throw new AuthTokenException("Xodim yoki PIN noto'g'ri.", 'pin_invalid', 422);
        }

        return $candidate;
    }

    public function endSessionsOn(Device $device): int
    {
        return PersonalAccessToken::where('device_id', $device->id)->where('name', TokenService::STAFF_SESSION_NAME)->delete();
    }

    private function endSessionsOf(User $user): void
    {
        $user->tokens()->where('name', TokenService::STAFF_SESSION_NAME)->delete();
    }

    /**
     * Check the PIN unless the person is locked out, on this terminal (AUTH_PIN_MAX_ATTEMPTS) or across all terminals
     * of the store (auth.pin.max_attempts_per_user, so moving to another terminal does not start over). Failures
     * count on both. Runs under the person's attempt lock.
     *
     * Audit S7: a success clears NOTHING. The count is of everybody's attempts on this person's PIN, so clearing it
     * when the person themselves signs in handed whoever was guessing a fresh set of tries after each of the person's
     * successes. A failure leaves the count only by getting old (auth.pin.failure_window_seconds); a lockout runs
     * its time. Both counters are of the person's current PIN (verify(): the keys carry its generation), so they
     * start empty for a PIN the owner or a manager has just set.
     *
     * @throws AuthTokenException
     */
    private function attempt(?User $candidate, string $pin, string $deviceKey, string $personKey): void
    {
        $limits = [
            $deviceKey => max(1, (int) config('auth.pin.max_attempts', 5)),
            $personKey => max(1, (int) config('auth.pin.max_attempts_per_user', 10)),
        ];
        $states = [];
        foreach (array_keys($limits) as $key) {
            $states[$key] = $this->state($key);
        }

        $this->ensureNotLocked($states);

        // Always one bcrypt check, whether or not the person exists
        $valid = Hash::check($pin, $candidate->pin_hash ?? (self::$dummyHash ??= Hash::make(\Illuminate\Support\Str::random(32))))
            && $candidate !== null;

        if ($valid) {
            return;
        }

        foreach ($limits as $key => $max) {
            $states[$key] = $this->recordFailure($key, $states[$key], $max);
        }

        $this->ensureNotLocked($states);

        throw new AuthTokenException("Xodim yoki PIN noto'g'ri.", 'pin_invalid', 422);
    }

    /** How long a failure counts, in seconds */
    private function failureWindow(): int
    {
        return max(60, (int) config('auth.pin.failure_window_seconds', 3600));
    }

    /**
     * The failures still counted (their times, oldest first) and the lockout of a counter.
     *
     * @return array{failures: list<int>, locked_until: int}
     */
    private function state(string $key): array
    {
        $stored = StandIn::memory()->get($key);
        $failures = is_array($stored) ? ($stored['failures'] ?? []) : [];
        $now = now()->getTimestamp();
        // A count kept before the window existed (a plain number): its failures count as just made
        if (is_int($failures)) {
            $failures = array_fill(0, min(64, max(0, $failures)), $now);
        }
        $oldest = $now - $this->failureWindow();

        return [
            'failures' => array_values(array_filter(is_array($failures) ? $failures : [], fn ($at) => is_int($at) && $at > $oldest)),
            'locked_until' => is_array($stored) ? (int) ($stored['locked_until'] ?? 0) : 0,
        ];
    }

    /**
     * @param  array<string, array{failures: list<int>, locked_until: int}>  $states
     *
     * @throws AuthTokenException
     */
    private function ensureNotLocked(array $states): void
    {
        $wait = max(array_column($states, 'locked_until')) - now()->getTimestamp();
        if ($wait > 0) {
            throw $this->lockedOut($wait);
        }
    }

    /**
     * @param  array{failures: list<int>, locked_until: int}  $state
     * @return array{failures: list<int>, locked_until: int}
     */
    private function recordFailure(string $key, array $state, int $max): array
    {
        $now = now()->getTimestamp();
        // Bounded: the doubling below stops at 2^10 anyway
        $failures = array_slice([...$state['failures'], $now], -($max + 16));
        $lockedUntil = $state['locked_until'];
        $maxLockout = (int) config('auth.pin.max_lockout_seconds', 3600);

        if (count($failures) >= $max) {
            // 1st lockout: the base delay, then doubling with every further failure inside the window, capped
            $seconds = min(
                $maxLockout,
                (int) config('auth.pin.lockout_seconds', 60) * (2 ** min(10, count($failures) - $max)),
            );
            $lockedUntil = max($lockedUntil, $now + max(1, $seconds));
        }

        $state = ['failures' => $failures, 'locked_until' => $lockedUntil];
        StandIn::memory()->put($key, $state, now()->addSeconds(max($this->failureWindow(), $maxLockout) + 60));

        return $state;
    }

    private function lockedOut(int $seconds): AuthTokenException
    {
        $wait = $seconds >= 60 ? (int) ceil($seconds / 60) . ' daqiqadan' : $seconds . ' soniyadan';

        return new AuthTokenException("Juda ko'p noto'g'ri urinish. Iltimos, {$wait} so'ng qayta urinib ko'ring.", 'pin_locked', 429, max(1, $seconds));
    }

    private function newStaffCode(int $storeId): string
    {
        do {
            $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } while (User::where('store_id', $storeId)->where('staff_code', $code)->exists());

        return $code;
    }
}
