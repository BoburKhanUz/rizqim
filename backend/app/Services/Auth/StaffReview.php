<?php

namespace App\Services\Auth;

use App\Enums\DeviceType;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The sign-in of the store reviewers of the partner and the courier app (config/staff_review.php): Google asks for one
 * without a one-time code. Narrower than the customer app's (CustomerApp\Identity\ReviewAccount), because a staff account
 * sees a store:
 *
 * - the account is not made here. The owner of the demo store adds a manager and a courier for it, with the configured
 *   phones; only they are signed in, each with its own code and in its own app;
 * - never an account a person has used (Telegram, a phone proved by SMS), an owner's, or one of another store; and when any
 *   other row at all holds the phone (a customer, an employee elsewhere, the RIZQIM team), it is off;
 * - the first sign-in marks the account (users.is_app_review). From then on no SMS code signs in to it, its permissions are
 *   what the app needs and nothing that would leave a way back (staff, PINs, devices, settings), its phone cannot be
 *   changed from inside, and with the setting off none of its tokens works (isClosed).
 *
 * The phone and the code are in no log, audit entry or message.
 */
class StaffReview
{
    public const APPS = ['partner', 'courier'];

    private const ROLES = ['partner' => UserRole::MANAGER, 'courier' => UserRole::COURIER];

    private const DEVICES = ['partner' => DeviceType::PARTNER_MOBILE, 'courier' => DeviceType::COURIER];

    /** What the screens of the partner app ask for; a courier's app has the courier's one permission */
    private const PERMISSIONS = [
        Permission::ORDERS_VIEW, Permission::ORDERS_MANAGE, Permission::ORDERS_CANCEL, Permission::ORDERS_ASSIGN_COURIER,
        Permission::KITCHEN_MANAGE, Permission::MENU_VIEW, Permission::STOPLIST_MANAGE, Permission::BRANCHES_MANAGE,
        Permission::REPORTS_VIEW, Permission::DELIVERIES_MANAGE,
    ];

    /**
     * The app whose review sign-in $phone is now, if any: such a phone gets no SMS, and only its code in that app opens
     * its account. null: a phone like every other.
     */
    public function appOf(string $phone): ?string
    {
        foreach (self::APPS as $app) {
            if ($this->isOn($app) && hash_equals((string) $this->value($app, 'phone'), $phone) && $this->account($app) !== null) {
                return $app;
            }
        }

        return null;
    }

    /**
     * The reviewers' account for the right code typed in the right app, else null. Call only with an $app of appOf().
     *
     * The code never changes, so guesses are counted as guesses at an SMS code are: per phone and day, before the look.
     * Every try costs the bcrypt a real code costs: neither the answer nor its time says that the phone is a review phone.
     */
    public function signIn(string $app, string $phone, string $code, ?string $deviceType): ?User
    {
        Hash::make($code);

        if ($deviceType !== self::DEVICES[$app]->value) {
            return null;
        }

        $attempts = RateLimiter::hit('otp-verify-day:' . PhoneOtpService::phoneKey($phone), 86400);
        if ($attempts > max(1, (int) config('auth.phone_verification.max_attempts_per_day', 30))
            || !hash_equals((string) $this->value($app, 'code'), $code)) {
            Log::warning("staff_review: a refused code for the {$app} app's review sign-in", ['guesses_today' => $attempts]);

            return null;
        }

        $account = $this->account($app);
        if ($account === null || $account->is_app_review) {
            return $account;
        }

        // Asked of the row again: the store may have changed the account since it was read
        $marked = User::query()->whereKey($account->id)->where('phone', $phone)->where('store_id', $account->store_id)
            ->where('role', self::ROLES[$app]->value)->whereNotNull('phone_verified_at')->whereNull('phone_sms_proof')->whereNull('blocked_at')
            ->update(['is_app_review' => true]);

        return $marked === 1 ? $account->refresh() : null;
    }

    /**
     * Whether $user is the reviewers' staff account while its review is off (or it is no longer the configured account):
     * no token of it works and none is issued. Asked at every request with a token: no query.
     */
    public function isClosed(User $user): bool
    {
        if (!self::isMarked($user)) {
            return false;
        }
        foreach (self::APPS as $app) {
            if ($this->isOn($app) && $user->role === self::ROLES[$app] && (int) $user->store_id === $this->storeId()
                && $user->phone_verified_at !== null && hash_equals((string) $this->value($app, 'phone'), (string) $user->phone)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The people of $query (over `users`, store staff only) without the accounts isClosed() is true of.
     *
     * @param  Builder<User>  $query
     */
    public function withoutClosed(Builder $query): void
    {
        $query->where(function (Builder $query) {
            $query->where('users.is_app_review', false);
            foreach (self::APPS as $app) {
                if ($this->isOn($app)) {
                    $query->orWhere(fn (Builder $query) => $query->where('users.role', self::ROLES[$app]->value)->where('users.store_id', $this->storeId())
                        ->whereNotNull('users.phone_verified_at')->where('users.phone', (string) $this->value($app, 'phone')));
                }
            }
        });
    }

    /**
     * Whether the account's own channel (`courier.{id}`) may hear of an order of $storeId: not once it is closed. A socket
     * that is open already is never asked again (Reverb knows no person behind it, so none can be closed for one), and the
     * number can be taken from the account while it is open. A query for the review store's events only.
     */
    public function hearsOwnChannel(int $userId, int $storeId): bool
    {
        if ($storeId !== $this->storeId()) {
            return true;
        }
        $user = User::query()->find($userId);

        return $user === null || !$this->isClosed($user);
    }

    /** A staff account the reviewers have signed in to, whatever the setting says now. */
    public static function isMarked(User $user): bool
    {
        return (bool) ($user->getAttributes()['is_app_review'] ?? false) && $user->role->isStoreStaff();
    }

    /** Nobody reads an SMS at the reviewers' number: none is sent to it, before their first sign-in either. */
    public function isTextless(User $user): bool
    {
        if (self::isMarked($user)) {
            return true;
        }
        foreach (self::APPS as $app) {
            if ($this->isOn($app) && is_string($user->phone) && hash_equals((string) $this->value($app, 'phone'), $user->phone)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<Permission>  $permissions
     * @return list<Permission>
     */
    public static function narrow(User $user, array $permissions): array
    {
        return self::isMarked($user)
            ? array_values(array_filter($permissions, fn (Permission $permission) => in_array($permission, self::PERMISSIONS, true)))
            : $permissions;
    }

    // --- app:check-production ---------------------------------------------------------------------------------------

    /**
     * The apps whose review is switched on, whether its values are right or not.
     *
     * @return list<string>
     */
    public function switchedOn(): array
    {
        return array_values(array_filter(self::APPS, fn (string $app) => $this->value($app, 'enabled') === true));
    }

    /**
     * What is wrong with the values of an app that is switched on; with any of these its sign-in is off. Names of
     * settings only, never a value.
     *
     * @return list<string>
     */
    public function problems(string $app): array
    {
        $name = strtoupper($app) . '_APP_REVIEW';
        $phone = $this->value($app, 'phone');
        $code = $this->value($app, 'code');
        $other = $app === 'partner' ? 'courier' : 'partner';

        $problems = [];
        if ($this->storeId() === null) {
            $problems[] = "STAFF_APP_REVIEW_STORE_ID bo'sh yoki raqam emas — sinov restoranining ID raqamini yozing";
        }
        if (!is_string($phone) || preg_match(StaffPhoneLoginService::PHONE_PATTERN . 'D', $phone) !== 1) {
            $problems[] = "{$name}_PHONE bo'sh yoki noto'g'ri — +998 va 9 ta raqam bo'lishi shart";
        } elseif (in_array($phone, [$this->value($other, 'phone'), config('customer_app.review.phone')], true)) {
            $problems[] = "{$name}_PHONE boshqa ilovaning tekshiruv raqami bilan bir xil — har ilovaga alohida raqam bering";
        }
        if (!is_string($code) || self::isWeak($code, is_string($phone) ? $phone : '')) {
            $problems[] = "{$name}_CODE bo'sh yoki oson topiladi — 6 ta tasodifiy raqam yozing (ketma-ket, takroriy yoki telefondagi raqamlar emas)";
        } elseif (in_array($code, [$this->value($other, 'code'), config('customer_app.review.code')], true)) {
            $problems[] = "{$name}_CODE boshqa ilovaning tekshiruv kodi bilan bir xil — har ilovaga alohida kod bering";
        }

        return $problems;
    }

    public function storeExists(): bool
    {
        return $this->storeId() !== null && Store::query()->whereKey($this->storeId())->exists();
    }

    /**
     * The one account the configured phone may open, or null: see the class comment.
     */
    public function account(string $app): ?User
    {
        // Any row, verified or not: whoever wrote the phone there may be its real holder. Two are enough to know
        $holders = User::query()->where('phone', $this->value($app, 'phone'))->orderBy('id')->limit(2)->get();
        $user = $holders->first();
        if ($holders->count() !== 1 || $user === null) {
            return null;
        }

        $prepared = (int) $user->store_id === $this->storeId() && $user->role === self::ROLES[$app] && !$user->isPlatformAccount()
            && $user->phone_verified_at !== null && !$user->isBlocked() && $user->getAttribute('erased_at') === null
            // A person's: they came by Telegram, or typed a code sent to this phone
            && !AccountLinkingService::hasTelegram($user) && $user->phone_verified_via === User::PHONE_VIA_VOUCHED
            && ($user->getAttributes()['phone_sms_proof'] ?? null) === null;

        return $prepared && $user->store()->exists() ? $user : null;
    }

    private function isOn(string $app): bool
    {
        return $this->value($app, 'enabled') === true && $this->problems($app) === [];
    }

    private function value(string $app, string $key): mixed
    {
        return config("staff_review.apps.{$app}.{$key}");
    }

    private function storeId(): ?int
    {
        $id = config('staff_review.store_id');

        return (is_string($id) || is_int($id)) && preg_match('/\A[1-9]\d{0,17}\z/', (string) $id) === 1 ? (int) $id : null;
    }

    /** One of the codes a person tries first, or one that can be read off the phone. */
    private static function isWeak(string $code, string $phone): bool
    {
        if (preg_match('/\A\d{6}\z/', $code) !== 1 || str_ends_with($phone, $code) || count(array_unique(str_split($code))) < 4) {
            return true;
        }
        $steps = [];
        for ($i = 1; $i < 6; $i++) {
            $steps[((int) $code[$i] - (int) $code[$i - 1] + 10) % 10] = true;
        }

        return count($steps) === 1 || substr($code, 0, 3) === substr($code, 3);
    }
}
