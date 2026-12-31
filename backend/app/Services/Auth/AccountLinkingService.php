<?php

namespace App\Services\Auth;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Account\Deletion\ErasedAccountMarkers;
use App\Domain\CustomerApp\CustomerAppServiceProvider;
use App\Domain\CustomerApp\Identity\KnownDevices;
use App\Domain\CustomerApp\Identity\PhoneProofReturn;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * One customer identity across Telegram and the mobile app, keyed by an SMS-verified phone (users.phone_verified_at).
 * A phone typed into a profile without a code is never used to link: otherwise anyone could type a stranger's
 * number and have that stranger's mobile login land in their account.
 *
 * - Phone sign-in (mobile app): the one customer with that verified phone signs in; none: a new customer is created;
 *   two or more: 409, nothing changes.
 * - Verifying a phone while signed in (Mini App): stored on the account. When another customer already holds it, the
 *   current account is merged into that one only if it is a fresh Telegram account with nothing in it and the other
 *   has no Telegram yet (the Telegram id moves over; the Mini App's next request gets a 401 and re-authenticates
 *   into the linked account). Anything else is a 409 with no data touched.
 *
 * Phase 9 (C0-S1, PHASE9 plan 3.1), while `customer_app.enabled` is on: accounts are never merged. The phone sign-in
 * of the customer app is App\Domain\CustomerApp\Identity\CustomerSignIn, which asks this class who holds a phone's
 * proof (candidates: H2, H5), for a new customer (newCustomer, startAfresh) and to renew a proof (proveBySms). A
 * verification in the Mini App takes the proof back from an empty account without Telegram (H "Meniki emas"), and a
 * contact shared in the bot proves only the sender's own customer row (proveByContact: H1, H1a).
 */
class AccountLinkingService
{
    public function __construct(
        protected TokenService $tokens,
        protected AuditLogger $audit,
    ) {}

    /**
     * Phase 9 (H2, H5): the customer accounts a correct SMS code for $phone may sign in to, oldest first: customer
     * rows that hold the phone's proof (an SMS code or their own Telegram contact). A row without Telegram counts
     * only while its proof is younger than customer_app.proof_max_age_days: an older one no longer names the phone's
     * holder, and the proof is taken from it here (the row and its phone stay). Staff, platform and the store
     * reviewers' rows are never candidates; an erased row holds no phone. Call it inside withPhoneLock().
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    public function candidates(string $phone): \Illuminate\Database\Eloquent\Collection
    {
        return $this->provenCustomers($phone)->limit(50)->get()->filter(function (User $user) {
            if (self::namesTheHolder($user)) {
                return true;
            }

            // The hook on users clears phone_verified_via with it
            $user->forceFill(['phone_verified_at' => null])->save();

            return false;
        })->values();
    }

    /**
     * The same accounts, only read: for a caller who has not proved $phone by an SMS code (POST /auth/phone/send-code,
     * a code of the bot), so an old proof is not taken from anybody.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    public function currentCandidates(string $phone): \Illuminate\Database\Eloquent\Collection
    {
        return $this->provenCustomers($phone)->limit(50)->get()->filter(self::namesTheHolder(...))->values();
    }

    /**
     * H5: a proof without Telegram names the phone's holder only while it is young.
     */
    private static function namesTheHolder(User $user): bool
    {
        return self::hasTelegram($user)
            || $user->phone_verified_at?->greaterThanOrEqualTo(now()->subDays(max(1, (int) config('customer_app.proof_max_age_days', 180)))) === true;
    }

    /**
     * A new, empty customer account for a phone its holder just proved with an SMS code.
     *
     * @throws PlatformAccountSignInException a superadmin / platform account holds the phone
     */
    public function newCustomer(string $phone): User
    {
        // P4-25: no customer account for a number that belongs to the control center's team
        if ($this->platformAccountHoldsPhone($phone)) {
            throw new PlatformAccountSignInException();
        }

        $user = new User(['name' => 'Mijoz', 'role' => UserRole::CUSTOMER]);
        $user->forceFill(['phone' => $phone, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();

        return $user;
    }

    /**
     * Phase 9 ("Meniki emas", "Telegram'ga kira olmayman"): the person who proved $phone by SMS does not take the
     * account that held it. $previous keeps everything but the proof (the phone stays as a contact number), and a
     * new, empty customer account holds the proof from now on. Call it inside withPhoneLock().
     *
     * The new account is empty but not clean (third review, M1): the previous one's running cash ban and promo uses
     * are left under the phone's hash, and ErasedAccountMarkers::applyTo() binds them to the account that has just
     * proved the phone. Its debt stays with it. When it waits for its erasure, its request keeps the phone's hash.
     *
     * Null, and nothing written, when $previous no longer holds the proof (it moved since the question was asked:
     * somebody else answered first): the proof has one new holder at most.
     *
     * @throws PlatformAccountSignInException
     */
    public function startAfresh(string $phone, User $previous): ?User
    {
        return DB::transaction(function () use ($phone, $previous) {
            $held = $this->provenCustomers($phone)->whereKey($previous->getKey())->lockForUpdate()->first();
            if (!$held) {
                return null;
            }

            app(AccountDeletion::class)->keepPhoneKey($held, $phone);
            $held->forceFill(['phone_verified_at' => null])->save();
            app(ErasedAccountMarkers::class)->leaveForMovedProof($held, $phone);

            return $this->newCustomer($phone);
        });
    }

    /**
     * H5: the holder proved the phone with an SMS code just now (a sign-in, "this account is mine").
     */
    public function proveBySms(User $user, string $phone): void
    {
        // In two writes when the phone changes: the model takes the proof off a phone that changes without a new
        // phone_verified_at, and a proof of the same second as the old one would not count as new
        if ($user->phone !== $phone) {
            $user->forceFill(['phone' => $phone])->save();
        }
        $user->forceFill(['phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();
    }

    /**
     * Phase 9 (H1, H1a): the holder of the Telegram account of $row shared their own contact in the bot. It never
     * links, moves or merges anything: only $row is written.
     *
     * - a phone $row proved by SMS is left as it is (the contact does not replace the stronger proof);
     * - a customer row is proved by the contact (`telegram`) when no other row holds the proof of that phone; the
     *   same contact shared again renews the proof;
     * - otherwise the phone is stored as a contact number, unproved (as before).
     *
     * @return bool whether the row holds the proof of $phone afterwards
     */
    public function proveByContact(User $row, string $phone): bool
    {
        return $this->locked($phone, function () use ($row, $phone) {
            // (With the customer app off the bot does what it did before: the contact replaces the number, and the
            // SMS proof goes with it; the same number shared again leaves the SMS proof as it is)
            if ($row->phone_verified_at !== null && $row->phone_verified_via === User::PHONE_VIA_SMS && filled($row->phone)
                && (CustomerAppServiceProvider::enabled() || $row->phone === $phone)) {
                return $row->phone === $phone;
            }

            $provable = $row->role === UserRole::CUSTOMER && !$row->isPlatformAccount()
                && !User::where('phone', $phone)->whereNotNull('phone_verified_at')->whereKeyNot($row->getKey())->exists();

            if ($provable) {
                // In two writes when the phone changes, as proveBySms()
                if ($row->phone !== $phone) {
                    $row->forceFill(['phone' => $phone])->save();
                }
                $row->forceFill(['phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_TELEGRAM])->save();

                return true;
            }

            if ($row->phone !== $phone) {
                // The hook on users drops whatever proof the row had for its previous phone
                $row->forceFill(['phone' => $phone])->save();
            }

            return false;
        });
    }

    /**
     * A real Telegram account (not the `temp_…` placeholder of an unclaimed row).
     */
    public static function hasTelegram(User $user): bool
    {
        return filled($user->telegram_id) && !str_starts_with((string) $user->telegram_id, 'temp_');
    }

    /**
     * "Empty": nothing would be lost with it: no orders, addresses, keshbek, complaints, ratings or referred friends.
     */
    public function isEmpty(User $user): bool
    {
        return !Order::withTrashed()->where('user_id', $user->id)->exists()
            && !$user->addresses()->exists()
            && (float) (User::whereKey($user->id)->value('balance') ?? 0) === 0.0
            && !DB::table('complaints')->where('user_id', $user->id)->exists()
            && !DB::table('store_ratings')->where('user_id', $user->id)->exists()
            && !User::where('referred_by', $user->id)->exists();
    }

    /**
     * Whether a superadmin / platform account holds $phone (verified or not): such a phone never signs anybody in by
     * SMS code and never gets a new customer account.
     */
    public function platformAccountHoldsPhone(string $phone): bool
    {
        return User::where('phone', $phone)
            ->where(fn ($query) => $query->whereNotNull('platform_role')
                ->orWhereIn('role', [UserRole::SUPER_ADMIN->value, UserRole::PLATFORM->value]))
            ->exists();
    }

    /**
     * @return array{user: User, linked: bool} the account to continue with, and whether it is another one now
     *
     * @throws AccountLinkConflictException
     */
    public function attachVerifiedPhone(User $user, string $phone): array
    {
        return $this->locked($phone, function () use ($user, $phone) {
            // Staff accounts keep the old behaviour: a phone is just a contact detail there
            if ($user->role !== UserRole::CUSTOMER) {
                $user->forceFill(['phone' => $phone, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();

                return ['user' => $user, 'linked' => false];
            }

            $others = $this->verifiedCustomers($phone)->whereKeyNot($user->id)->limit(2)->get();

            if ($others->isEmpty()) {
                $user->forceFill(['phone' => $phone, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();

                return ['user' => $user, 'linked' => false];
            }

            // Phase 9 (plan 3.1, H8): no merging while the customer app is on. The proof comes back from accounts
            // that hold nothing and have no Telegram (opened in the app by somebody who answered "not mine"); their
            // app sessions end. Anything else is the 409
            if (CustomerAppServiceProvider::enabled()) {
                // The caller holds this proof already (others hold it too, H2e), or lost it to "not mine" within the
                // last 30 days (H9): its own proof is written, nobody else's row is touched
                $holdsIt = $user->phone === $phone && $user->phone_verified_at !== null
                    && in_array($user->phone_verified_via, [User::PHONE_VIA_SMS, User::PHONE_VIA_TELEGRAM], true);
                if ($holdsIt || DB::transaction(fn () => app(PhoneProofReturn::class)->claim($user, $phone))) {
                    $this->proveBySms($user, $phone);

                    return ['user' => $user, 'linked' => false];
                }

                return ['user' => $this->takeProofBack($user, $phone), 'linked' => false];
            }

            $target = $others->first();
            if ($others->count() > 1 || !$this->canMergeInto($user, $target)) {
                throw new AccountLinkConflictException();
            }

            DB::transaction(function () use ($user, $target) {
                $telegram = [
                    'telegram_id' => $user->telegram_id,
                    'telegram_username' => $user->telegram_username,
                    'telegram_photo_url' => $user->telegram_photo_url,
                ];

                // A contact shared in the bot proved the phone of this Telegram id's holder: it does not outlive the id here
                $user->forceFill(['telegram_id' => null] + ($user->phone_verified_via === User::PHONE_VIA_TELEGRAM ? ['phone_verified_at' => null] : []))->save();
                $target->forceFill($telegram)->save();
                // The Mini App's next call gets a 401 and signs in again with initData: into $target now
                $this->tokens->revokeAllForUser($user);

                $this->audit->record('account.linked', $target, [], [], [
                    'merged_user_id' => $user->id,
                    'via' => 'phone_verification',
                ], ['actor' => $user, 'store_id' => null, 'branch_id' => null]);
            });

            return ['user' => $target->refresh(), 'linked' => true];
        });
    }

    /**
     * @throws AccountLinkConflictException another customer holds the proof and something in their account
     */
    private function takeProofBack(User $user, string $phone): User
    {
        return DB::transaction(function () use ($user, $phone) {
            $holders = $this->verifiedCustomers($phone)->whereKeyNot($user->id)->limit(20)->lockForUpdate()->get();

            foreach ($holders as $holder) {
                if (self::hasTelegram($holder) || !$this->isEmpty($holder)) {
                    throw new AccountLinkConflictException();
                }
            }

            foreach ($holders as $holder) {
                $holder->forceFill(['phone_verified_at' => null])->save();
                $this->tokens->revokeAppSessions($holder);
                app(KnownDevices::class)->forgetAll($holder);
                $this->audit->record('account.phone_proof_moved', $holder, [], [], [
                    'to_user_id' => $user->id,
                    'via' => 'phone_verification',
                ], ['actor' => $user, 'store_id' => null, 'branch_id' => null]);
            }

            $this->proveBySms($user, $phone);

            return $user;
        });
    }

    /**
     * Phase 9: customer rows holding the proof of $phone, by SMS code or by their own Telegram contact.
     *
     * @return \Illuminate\Database\Eloquent\Builder<User>
     */
    private function provenCustomers(string $phone): \Illuminate\Database\Eloquent\Builder
    {
        return User::where('role', UserRole::CUSTOMER->value)
            ->where('phone', $phone)
            ->whereNotNull('phone_verified_at')
            ->whereIn('phone_verified_via', [User::PHONE_VIA_SMS, User::PHONE_VIA_TELEGRAM])
            ->whereNull('platform_role')
            ->where('is_app_review', false)
            ->orderBy('id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<User>
     */
    private function verifiedCustomers(string $phone): \Illuminate\Database\Eloquent\Builder
    {
        // Proven by an SMS code only: a phone vouched for a staff account that later became a customer one is no proof
        return User::where('role', UserRole::CUSTOMER->value)
            ->where('phone', $phone)
            ->whereNotNull('phone_verified_at')
            ->where('phone_verified_via', User::PHONE_VIA_SMS)
            ->orderBy('id');
    }

    /**
     * $from may be folded into $into only when nothing is lost: $from is a Telegram account with no orders, addresses,
     * keshbek, complaints, ratings or referrals, and $into has no Telegram account of its own yet.
     */
    private function canMergeInto(User $from, User $into): bool
    {
        if (blank($from->telegram_id) || (filled($into->telegram_id) && !str_starts_with((string) $into->telegram_id, 'temp_'))) {
            return false;
        }

        return !Order::withTrashed()->where('user_id', $from->id)->exists()
            && !$from->addresses()->exists()
            && (float) ($from->getAttribute('balance') ?? 0) === 0.0
            && !DB::table('complaints')->where('user_id', $from->id)->exists()
            && !DB::table('store_ratings')->where('user_id', $from->id)->exists()
            && !User::where('referred_by', $from->id)->exists();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function withPhoneLock(string $phone, callable $callback): mixed
    {
        return $this->locked($phone, $callback);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function locked(string $phone, callable $callback): mixed
    {
        return Cache::lock('phone-link:' . PhoneOtpService::phoneKey($phone), 10)->block(5, $callback);
    }
}
