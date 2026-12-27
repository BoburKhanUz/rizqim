<?php

namespace App\Domain\Partner\Alerts;

use App\Domain\Partner\App\AppBootstrap;
use App\Domain\Partner\Enums\OrderAlertMode;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\User;
use App\Services\Auth\SmsSessionProof;
use App\Services\Auth\StaffPhoneLoginService;
use App\Support\Tenancy\StoreScope;
use App\Support\Tenancy\TenantRls;
use Illuminate\Support\Collection;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 5.3): the phone in a person's hand may be signed in to their account in another store; it
 * rings for this store's orders too. This is the alarm's one way across stores, and it gives no new power: whoever
 * answers the SMS code sent to a number may sign in to every account StaffPhoneLoginService::accountsFor() offers for
 * it, so a phone whose present session such a code opened (SmsSessionProof) may ring for those accounts, and for no
 * others.
 *
 *  - The store's side has to know the person too: an account whose number was only written down by somebody else brings
 *    no orders, or any store could make a stranger's phone ring (links()).
 *  - The proof of the phone is the session's, never the account's: an owner can write any number on their own waiter, who then holds
 *    no code. A row made by POST /devices, or a sign-in through Telegram, says nothing about the number.
 *  - The accounts are looked up at every ring: a number changed or taken away, an account blocked or gone from its store
 *    ends the link at once, on either side.
 *
 * Where a proof cannot be found the phone is left out: the person's own phones and the escalation do not depend on it.
 */
class LinkedPhones
{
    public function __construct(
        private readonly StaffPhoneLoginService $logins,
        private readonly SmsSessionProof $proof,
    ) {}

    /**
     * The phones that ring for $people through their other accounts, minus those of an account that is itself off, "not
     * at work" or blocked.
     *
     * The queries do not grow with the phones: one for the numbers, one with its two relations for each number that has
     * another account, then one each for the phones, their sessions and the settings.
     *
     * @param  Collection<int, User>  $people
     * @return Collection<int, Device>
     */
    public function of(Collection $people): Collection
    {
        $accounts = $this->accounts($people)->keyBy('id');
        if ($accounts->isEmpty()) {
            return new Collection();
        }
        $phones = AlertAudience::phones()->whereIn('user_id', $accounts->keys()->all())->whereNotNull('sms_proof')->orderBy('id')->get()->toBase();
        if ($phones->isEmpty()) {
            return $phones;
        }
        $sessions = $this->proof->sessions($phones);
        $phones = $phones->filter(function (Device $phone) use ($accounts, $sessions) {
            $account = $accounts->get((int) $phone->user_id);
            $session = $sessions[(int) $phone->id] ?? null;

            return $account !== null && $session !== null && $this->signedInWithTheNumber($account, $phone, $session);
        });
        $on = $this->hearing($accounts->only($phones->pluck('user_id')->all()))->keyBy('id');

        return $phones->filter(fn (Device $phone) => $on->has((int) $phone->user_id))->values();
    }

    /**
     * Those of $people whose orders may ring on phones of their number's holder: the holder proved the number on that very
     * account, or signed in to it with a code at least once.
     *
     * @param  Collection<int, User>  $people
     * @return Collection<int, User>
     */
    public function links(Collection $people): Collection
    {
        return $people->filter(fn (User $user) => $this->proof->holderKnows($user));
    }

    /**
     * The other accounts the code to $people's login phones signs in to.
     *
     * @param  Collection<int, User>  $people
     * @return Collection<int, User>
     */
    private function accounts(Collection $people): Collection
    {
        $ids = $people->map(fn (User $user) => (int) $user->id)->values()->all();
        $numbers = $this->links($people)->map(fn (User $user) => StaffPhoneLoginService::loginPhone($user))->filter()->unique()->values()->all();
        if ($numbers === []) {
            return new Collection();
        }
        // Most people work in one store: only a number that is on another account too is asked about
        $shared = User::query()->whereIn('phone', $numbers)->whereNotNull('phone_verified_at')->whereNotNull('store_id')->whereNotIn('id', $ids)
            ->distinct()->pluck('phone');

        return $shared->toBase()->flatMap(fn (string $number) => $this->logins->accountsFor($number)->all())
            ->reject(fn (User $account) => $account->isBlocked() || in_array((int) $account->id, $ids, true))->values();
    }

    /**
     * Those of $accounts that hear their own store's alarm somewhere: the one rule of "does the other store ring",
     * for the ring itself and for what the app is told of it (AppBootstrap, `linked_stores`).
     *
     * @param  Collection<int, User>  $accounts
     * @return Collection<int, User>
     */
    public function hearing(Collection $accounts): Collection
    {
        if ($accounts->isEmpty()) {
            return new Collection();
        }
        // Other stores' rows on purpose, also in a request bound to one store (AppBootstrap): the choices the same person
        // made in their other accounts, which their login phone opens to them anyway. Only "on or off" leaves this class
        $rows = TenantRls::asApp(fn () => OrderAlertSubscription::query()->withoutGlobalScope(StoreScope::class) // the person's own accounts elsewhere
            ->whereIn('user_id', $accounts->pluck('id')->all())->orderBy('id')->get())->toBase()->groupBy('user_id');

        return $accounts->filter(fn (User $account) => $this->isOn($account, $rows->get($account->id, new Collection())
            ->filter(fn (OrderAlertSubscription $row) => (int) $row->store_id === (int) $account->store_id)))->values();
    }

    /**
     * Whether the account hears its own store's alarm: its rows there, else on, as AlertAudience::modes; the app's roles only.
     *
     * @param  Collection<int, OrderAlertSubscription>  $rows
     */
    private function isOn(User $account, Collection $rows): bool
    {
        $all = $rows->firstWhere('branch_id', null);
        if (!AppBootstrap::supports($account) || $all?->away_until?->isFuture()) {
            return false;
        }
        $everywhere = $all->mode ?? OrderAlertMode::RING;
        if ($account->branch_id !== null && $account->role !== UserRole::OWNER) {
            return ($rows->firstWhere('branch_id', $account->branch_id)->mode ?? $everywhere) !== OrderAlertMode::OFF;
        }

        return $everywhere !== OrderAlertMode::OFF
            || $rows->contains(fn (OrderAlertSubscription $row) => in_array($row->mode, [OrderAlertMode::RING, OrderAlertMode::ESCALATION], true));
    }

    /**
     * Whether a code to the account's login phone opened $session, the one $phone has now, no earlier than the number
     * was verified there: verified anew, it may have changed hands since.
     */
    private function signedInWithTheNumber(User $account, Device $phone, string $session): bool
    {
        $number = StaffPhoneLoginService::loginPhone($account);

        return $number !== null && $phone->sms_proof_at !== null && $account->phone_verified_at !== null
            && $phone->sms_proof_at->greaterThanOrEqualTo($account->phone_verified_at)
            && $this->proof->holds($phone, $session, $number);
    }
}
