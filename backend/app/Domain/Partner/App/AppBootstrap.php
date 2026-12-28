<?php

namespace App\Domain\Partner\App;

use App\Domain\Partner\Alerts\AlertAudience;
use App\Domain\Partner\Alerts\AlertPreferences;
use App\Domain\Partner\Alerts\LinkedPhones;
use App\Domain\Partner\Http\PartnerTime;
use App\Enums\DeviceType;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Store;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Order\StaffOrderScope;
use App\Support\StoreTimezone;

/**
 * Phase 8, H1 (docs/PHASE8_PLAN.md 6.2): what the partner app needs to know when it opens: who and where the person is,
 * what they may do, whether an alarm would be heard, which app versions there are.
 */
class AppBootstrap
{
    public function __construct(
        private readonly StaffOrderScope $scope,
        private readonly PermissionService $permissions,
        private readonly AlertAudience $audience,
        private readonly LinkedPhones $linked,
        private readonly AlertPreferences $preferences,
        private readonly StaffPhoneLoginService $logins,
        private readonly AppVersionPolicy $versions,
    ) {}

    /** The app is the owner's and the managers' (plan 1), whatever permissions another role was given. */
    public static function supports(User $user): bool
    {
        return in_array($user->role, [UserRole::OWNER, UserRole::MANAGER], true);
    }

    /**
     * Whether this sign-in is in the partner app and the app is not this person's. Elsewhere (the web panel, the Mini
     * App) the same person does what their permissions allow.
     */
    public static function refuses(User $user): bool
    {
        if (self::supports($user)) {
            return false;
        }
        $device = data_get($user->currentAccessToken(), 'device_id');

        return $device !== null && Device::query()->whereKey((int) $device)->where('type', DeviceType::PARTNER_MOBILE->value)->exists();
    }

    /**
     * @return array<string, mixed> PartnerShapes::BOOTSTRAP
     */
    public function of(User $user): array
    {
        $store = Store::query()->findOrFail($user->store_id);
        $phone = $this->phoneOf($user);

        return [
            'user' => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'role' => $user->role->value,
                'branch_id' => $user->branch_id !== null ? (int) $user->branch_id : null,
            ],
            'store' => ['id' => (int) $store->id, 'name' => (string) $store->name, 'timezone' => StoreTimezone::of($store)],
            'branches' => $this->branches($user),
            'linked_stores' => $this->linkedStores($user, $phone),
            'permissions' => array_map(fn (Permission $permission) => $permission->value, $this->permissions->permissionsFor($user)),
            'features' => ['courier_app' => Features::enabledFor(Features::COURIER_APP, $store)],
            'alert' => [
                'ready' => $phone !== null && $phone->type === DeviceType::PARTNER_MOBILE && filled($phone->push_token) && self::rings($phone),
                'away_until' => PartnerTime::isoOrNull($this->preferences->of($user)['away_until']),
            ],
            'app' => $this->versions->for($phone?->platform),
            'server_time' => PartnerTime::iso(now()),
        ];
    }

    /** The phone this sign-in is on; null: a token without a device. */
    private function phoneOf(User $user): ?Device
    {
        $id = data_get($user->currentAccessToken(), 'device_id');

        return $id !== null ? Device::query()->active()->where('user_id', $user->id)->find($id) : null;
    }

    /** The alarm was heard on this phone, and the app has not said since that it cannot ring. */
    private static function rings(Device $phone): bool
    {
        return $phone->alert_ready_at !== null && $phone->alert_blocked_at === null;
    }

    /**
     * The branches the person works in. `alert_ready`: what the alarm asks before it decides how fast to escalate
     * (AlertAudience::isReady): a new order there rings on at least one phone of its own people where the test alarm was
     * heard. Read once for the store.
     *
     * @return list<array{id: int, name: string, status: string, alert_ready: bool}>
     */
    private function branches(User $user): array
    {
        $ids = $this->scope->branchIds($user);
        $branches = Branch::query()->where('store_id', $user->store_id)
            ->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
            ->orderBy('id')->get(['id', 'store_id', 'name', 'status']);
        $ready = $this->audience->readyBranches((int) $user->store_id, $branches->map(fn (Branch $branch) => (int) $branch->id)->values()->all());

        return $branches->map(fn (Branch $branch) => [
            'id' => (int) $branch->id,
            'name' => (string) $branch->name,
            'status' => $branch->status->value,
            'alert_ready' => in_array((int) $branch->id, $ready, true),
        ])->values()->all();
    }

    /**
     * Plan 5.3: the other stores whose alarms ring on this very phone too, through the same person's account there. An
     * order of theirs opens only after signing in to that account. Whether it rings is the alarm's own answer
     * (LinkedPhones: the account there hears its store's alarm and its number is the person's own word, this phone's
     * session was opened with the code), so a number somebody wrote down names no other store here either.
     *
     * @return list<array{id: int, name: string}>
     */
    private function linkedStores(User $user, ?Device $phone): array
    {
        $number = StaffPhoneLoginService::loginPhone($user);
        if ($number === null || $phone === null || blank($phone->push_token) || !config('partner.alerts.ring_linked_accounts')) {
            return [];
        }
        $accounts = $this->linked->links($this->logins->accountsFor($number)->toBase())
            ->reject(fn (User $account) => $account->isBlocked() || (int) $account->store_id === (int) $user->store_id)
            ->filter(fn (User $account) => $this->permissions->has($account, Permission::ORDERS_MANAGE)
                && Features::enabledFor(Features::PARTNER_APP, (int) $account->store_id))
            ->values();
        if ($accounts->isEmpty() || !$this->linked->of($accounts)->contains('id', $phone->id)) {
            return [];
        }

        return $this->linked->hearing($accounts)->unique('store_id')
            ->map(fn (User $account) => ['id' => (int) $account->store_id, 'name' => (string) $account->store?->name])
            ->values()->all();
    }
}
