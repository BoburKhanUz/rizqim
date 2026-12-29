<?php

namespace App\Domain\Partner\Alerts;

use App\Domain\Partner\App\AppBootstrap;
use App\Domain\Partner\Enums\OrderAlertMode;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Domain\Partner\Models\PartnerAlertSettings;
use App\Domain\Partner\Settings\AlertSettings;
use App\Enums\DeviceType;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Auth\StaffReview;
use App\Services\Order\StaffOrderScope;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.4, 4.5, 5.3): who hears the alarm of a branch, on which phones.
 *
 * The people: those who may act on its orders (orders.manage, StaffOrderScope), never a blocked one nor the store
 * reviewers' account while their sign-in is off (StaffReview). Their mode: the row of the branch, else the row of every
 * branch, else the role's default; rows of an earlier store are not looked at.
 * Only an owner and a manager have one: the app is theirs (plan 1).
 * Whether a phone is ready is never a filter, only a reason to escalate sooner (isReady, readyBranches).
 */
class AlertAudience
{
    public function __construct(
        private readonly StaffOrderScope $scope,
        private readonly LinkedPhones $linked,
    ) {}

    /**
     * The people who may act on the orders of the branch (null: on an order without one).
     *
     * @return Collection<int, User>
     */
    public function staff(int $storeId, ?int $branchId): Collection
    {
        return $this->members($storeId)->filter(fn (User $user) => $this->mayAct($user, $storeId, $branchId))->keyBy('id');
    }

    /**
     * The staff whose sessions are open at all; with $among only those of its ids.
     *
     * @param  Builder<Device>|null  $among
     * @return EloquentCollection<int, User>
     */
    private function members(int $storeId, ?Builder $among = null): EloquentCollection
    {
        $review = app(StaffReview::class);

        return User::query()->where('store_id', $storeId)
            ->whereIn('role', array_map(fn (UserRole $role) => $role->value, UserRole::storeRoles()))
            ->whereNull('blocked_at')
            ->when($among !== null, fn (Builder $query) => $query->whereIn('id', $among))
            ->orderBy('id')->get()
            ->reject(fn (User $user) => $review->isClosed($user));
    }

    /** The rule of the order screens, asked with an order that need not exist. */
    private function mayAct(User $user, int $storeId, ?int $branchId): bool
    {
        return $this->scope->allows($user, Permission::ORDERS_MANAGE, (new Order)->forceFill(['store_id' => $storeId, 'branch_id' => $branchId]));
    }

    /**
     * Who of $staff hears the branch now, and from which step: `off` and "not at work" are left out.
     *
     * @param  Collection<int, User>  $staff  keyed by id
     * @return array<int, OrderAlertMode> user id => ring or escalation
     */
    public function modes(Collection $staff, int $storeId, ?int $branchId): array
    {
        $rows = $this->subscriptions($staff->keys()->all(), $storeId);
        $managerHasTheApp = null;
        $modes = [];

        foreach ($staff as $id => $user) {
            $mode = self::modeOf($user, $rows->get($id, new Collection()), $branchId);
            // An owner who chose nothing comes second where a manager has the app
            if ($mode === null) {
                $mode = ($managerHasTheApp ??= $this->managerHasTheApp($staff)) ? OrderAlertMode::ESCALATION : OrderAlertMode::RING;
            }
            if ($mode !== OrderAlertMode::OFF) {
                $modes[(int) $id] = $mode;
            }
        }

        return $modes;
    }

    /** Who hears the branch's alarm at which step, on which phones, as things stand now. */
    public function reach(int $storeId, ?int $branchId): AlertReach
    {
        $staff = $this->staff($storeId, $branchId);
        $modes = $this->modes($staff, $storeId, $branchId);
        $on = fn (OrderAlertMode ...$wanted) => $staff->filter(fn (User $user) => in_array($modes[(int) $user->id] ?? null, $wanted, true));

        $people = $on(OrderAlertMode::RING, OrderAlertMode::ESCALATION);
        $everyone = $this->phonesOf($people);

        $ready = $this->isReady($everyone, $people);

        // Not of $people, then (isReady): heard on a phone of theirs in another store
        return new AlertReach($modes, $this->phonesOf($on(OrderAlertMode::RING)), $everyone, $ready, !$ready && $everyone->contains(self::heard(...)));
    }

    /** When the first of those "not at work" in the store is back: until then nothing of reach() changes by the clock. */
    public function awayUntil(int $storeId): ?CarbonInterface
    {
        return OrderAlertSubscription::query()->where('store_id', $storeId)->whereNull('branch_id')->where('away_until', '>', now())
            ->orderBy('away_until')->first()?->away_until;
    }

    /**
     * How the person hears the branch: what they chose for it, else for every branch, else their role's default. "Not at
     * work" is `off`, and so is any role the app does not let in (AppBootstrap::supports), whatever its rows say: nobody
     * could answer on that phone. Null: an owner who chose nothing (ring or escalation, never off: modes()).
     *
     * @param  Collection<int, OrderAlertSubscription>  $rows  the person's, of this store
     */
    private static function modeOf(User $user, Collection $rows, ?int $branchId): ?OrderAlertMode
    {
        $all = $rows->firstWhere('branch_id', null);
        if (!AppBootstrap::supports($user) || $all?->away_until?->isFuture()) {
            return OrderAlertMode::OFF;
        }

        return ($branchId !== null ? $rows->firstWhere('branch_id', $branchId)?->mode : null) ?? $all->mode
            ?? ($user->role === UserRole::OWNER ? null : OrderAlertMode::RING);
    }

    /**
     * Whether the store counts as reached by an alarm that rings on $phones for $people (plan 4.4, 4.5): one of them has
     * a phone of their OWN account here where the test alarm was heard and the app has not said since that it cannot
     * ring. A linked phone (LinkedPhones) rings, but never counts: the order cannot be answered on its screen, only
     * after a change of accounts (30 to 60 seconds) or in Telegram, and whether it rings at all is decided in the other
     * store. With nothing but linked phones the branch escalates sooner (AlertReach::thresholds).
     *
     * @param  Collection<int, Device>  $phones  phonesOf($people)
     * @param  Collection<int, User>  $people
     */
    public function isReady(Collection $phones, Collection $people): bool
    {
        $ids = $people->map(fn (User $user) => (int) $user->id)->all();

        return $phones->contains(fn (Device $phone) => self::heard($phone) && in_array((int) $phone->user_id, $ids, true));
    }

    /** The test alarm was heard on it, and the app has not said since that it cannot ring. */
    private static function heard(Device $phone): bool
    {
        return $phone->alert_ready_at !== null && $phone->alert_blocked_at === null;
    }

    /**
     * isReady() of many branches at once, as the alarm of each would find it: the phones, their holders and what these
     * chose are read once for the store, whatever the number of branches and people.
     *
     * @param  list<int>  $branchIds
     * @return list<int> those of $branchIds with a ready phone
     */
    public function readyBranches(int $storeId, array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }
        $holders = self::readyPhones()->select('user_id')->whereIn('user_id', User::query()->select('id')->where('store_id', $storeId));
        $people = $this->members($storeId, $holders);
        $rows = $this->subscriptions($people->modelKeys(), $storeId);
        $ready = [];
        foreach ($people as $person) {
            // Somebody tied to a branch acts there alone, anybody else in all of them or in none: the right is asked once
            $own = $this->scope->branchIds($person);
            $theirs = $own === null ? $branchIds : array_values(array_intersect($branchIds, $own));
            if ($theirs === [] || !$this->mayAct($person, $storeId, $theirs[0])) {
                continue;
            }
            foreach ($theirs as $branchId) {
                if (self::modeOf($person, $rows->get($person->id, new Collection()), $branchId) !== OrderAlertMode::OFF) {
                    $ready[$branchId] = true;
                }
            }
        }

        return array_values(array_filter($branchIds, fn (int $id) => isset($ready[$id])));
    }

    /**
     * The people the branch's alarm really reaches: on ring or escalation, not away, with a phone that has a token.
     *
     * @return list<int> user ids
     */
    public function listeners(int $storeId, int $branchId): array
    {
        $ids = array_keys($this->modes($this->staff($storeId, $branchId), $storeId, $branchId));

        return self::phones()->whereIn('user_id', $ids)->distinct()->orderBy('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The people whose own phone rings from the first step on: on `ring`, not away, with a phone where the alarm was
     * heard and is not blocked.
     *
     * @return list<int> user ids
     */
    public function ringing(int $storeId, ?int $branchId): array
    {
        $ids = array_keys($this->modes($this->staff($storeId, $branchId), $storeId, $branchId), OrderAlertMode::RING, true);

        return self::readyPhones()->whereIn('user_id', $ids)
            ->distinct()->orderBy('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Phones of the partner app a push can reach.
     *
     * @return Builder<Device>
     */
    public static function phones(): Builder
    {
        return Device::query()->active()->where('type', DeviceType::PARTNER_MOBILE->value)->whereNotNull('push_token')->where('push_token', '<>', '');
    }

    /**
     * Those of them where the alarm was heard and is not blocked (isReady).
     *
     * @return Builder<Device>
     */
    private static function readyPhones(): Builder
    {
        return self::phones()->whereNotNull('alert_ready_at')->whereNull('alert_blocked_at');
    }

    /**
     * The phones of these people, with those signed in to their accounts in other stores (LinkedPhones), each token once.
     *
     * @param  Collection<int, User>  $people
     * @return Collection<int, Device>
     */
    public function phonesOf(Collection $people): Collection
    {
        if ($people->isEmpty()) {
            return new Collection();
        }
        $own = self::phones()->whereIn('user_id', $people->map(fn (User $user) => (int) $user->id)->values()->all())->orderBy('id')->get()->toBase();
        $linked = config('partner.alerts.ring_linked_accounts') ? $this->linked->of($people) : new Collection();

        // The person's own account first, when a token somehow is on two rows
        return $own->concat($linked)->unique('push_token')->values();
    }

    /**
     * Up to the cap: the owners, then the numbers the branch wrote down itself (6.8), then the managers of the branch and
     * of the whole store; people by their verified sign-in phones (one the store itself vouched for is enough: the order
     * is its own), each number once. Neither a mode nor "not at work" keeps an SMS away: it is the last resort (5.3).
     * Only the branch's own switch does, and then from everybody.
     *
     * @return Collection<int, SmsRecipient>
     */
    public function smsRecipients(int $storeId, ?int $branchId): Collection
    {
        $settings = $branchId !== null ? AlertSettings::of($storeId, $branchId) : new PartnerAlertSettings();
        if (!$settings->sms_enabled) {
            return new Collection();
        }
        $review = app(StaffReview::class);
        $people = $this->staff($storeId, $branchId)->reject(fn (User $user) => $review->isTextless($user));
        $of = fn (UserRole $role) => $people->filter(fn (User $user) => $user->role === $role)->toBase()
            ->map(fn (User $user) => ($phone = StaffPhoneLoginService::loginPhone($user)) !== null ? new SmsRecipient($phone, userId: (int) $user->id) : null)
            ->filter()->values();
        $owners = $of(UserRole::OWNER);
        $managers = $of(UserRole::MANAGER);
        // A number that is also a person's is that person: told once, whether it is added or removed while the alarm rings
        $persons = $owners->concat($managers)->keyBy('phone');
        $extra = array_map(fn (array $row) => $persons->get($row['phone'])
            ?? new SmsRecipient($row['phone'], extraPhoneNo: $row['n'], since: CarbonImmutable::parse($row['verified_at'])), $settings->sms_extra_phones);

        return $owners->concat($extra)->concat($managers)
            ->unique(fn (SmsRecipient $one) => $one->phone)
            ->take((int) config('partner.alerts.sms.max_recipients'))
            ->values();
    }

    /**
     * What they chose in this store, by person: rows of an earlier store are not looked at.
     *
     * @param  array<int, mixed>  $userIds
     * @return Collection<int, Collection<int, OrderAlertSubscription>>
     */
    private function subscriptions(array $userIds, int $storeId): Collection
    {
        return OrderAlertSubscription::query()->whereIn('user_id', $userIds)->where('store_id', $storeId)->orderBy('id')->get()->toBase()
            ->groupBy('user_id')->map(fn (Collection $rows) => $rows->values());
    }

    /**
     * @param  Collection<int, User>  $staff
     */
    private function managerHasTheApp(Collection $staff): bool
    {
        $managers = $staff->filter(fn (User $user) => $user->role === UserRole::MANAGER)->keys()->all();

        return $managers !== [] && self::phones()->whereIn('user_id', $managers)->exists();
    }
}
