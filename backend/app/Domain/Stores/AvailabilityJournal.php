<?php

namespace App\Domain\Stores;

use App\Enums\BranchStatus;
use App\Enums\StoreStatus;
use App\Models\Branch;
use App\Models\Store;
use App\Models\StoreAvailabilityEvent;
use App\Models\User;
use App\Support\Tenancy\TenantRls;
use BackedEnum;
use Illuminate\Support\Facades\DB;

/**
 * Plan step 5: writes the availability journal (store_availability_events). Called from the Store and Branch model
 * hooks only, so no caller of a status change can be missed (StoreActions, LedgerService, AdjustmentService,
 * NettingService, PlanMigration, OwnerSettingsController, BranchService...).
 *
 * A row is written only when the availability of its track actually flips (suspended -> finance_hold writes nothing).
 *
 * The journal must NEVER fail or delay what it records (a sale, a ledger booking, a settings save): every hook runs
 * inside rescue() (who did it, did it flip: whatever throws is reported and swallowed), record() is one INSERT inside
 * a savepoint, and it reads nothing and locks nothing beyond the stores row the caller has just written (the foreign
 * key). A row lost that way is written later by the daily `stores:availability-reconcile` (AvailabilityReconciler).
 * Operational data: not gated by ANALYTICS_ENABLED.
 */
final class AvailabilityJournal
{
    /** The store's row was updated (Store::updated); $context is Store::$statusLogContext as it was before the save */
    public static function storeUpdated(Store $store, ?array $context): void
    {
        rescue(fn () => self::onStoreUpdated($store, $context));
    }

    private static function onStoreUpdated(Store $store, ?array $context): void
    {
        if ($store->wasChanged('is_open')) {
            // wasChanged() is true for "1" over true as well: compare as booleans (a model that never loaded the
            // column and now writes it counts as a flip)
            $open = (bool) $store->getAttributes()['is_open'];
            if ($open !== (bool) $store->getRawOriginal('is_open', !$open)) {
                [$source, $actor] = self::actor();
                self::record((int) $store->id, null, StoreAvailabilityEvent::TRACK_SWITCH, $open ? AvailabilityKind::OPENED : AvailabilityKind::CLOSED, $source, $actor);
            }
        }

        if ($store->wasChanged('status') || $store->wasChanged('is_active')) {
            // A column this instance never loaded and does not write (a narrow select) is taken as available on both
            // sides, so the other column decides. A status written over one never loaded (a store just created with
            // the column default): it was `pending`
            $to = self::value($store->getAttributes()['status'] ?? StoreStatus::ACTIVE->value);
            $from = self::value($store->getRawOriginal('status', array_key_exists('status', $store->getAttributes()) ? StoreStatus::PENDING->value : StoreStatus::ACTIVE->value));
            $was = self::storeAvailable($from, $store->getRawOriginal('is_active', true));
            $is = self::storeAvailable($to, $store->getAttributes()['is_active'] ?? true);
            if ($was !== $is) {
                $adminId = $context['admin_id'] ?? null;
                $source = match (true) {
                    $adminId !== null => AvailabilitySource::ADMIN,
                    in_array(StoreStatus::PAYMENT_REQUIRED->value, [$from, $to], true) => AvailabilitySource::CREDIT_LOCK,
                    default => AvailabilitySource::SYSTEM,
                };
                self::record((int) $store->id, null, StoreAvailabilityEvent::TRACK_STATUS, $is ? AvailabilityKind::RESUMED : AvailabilityKind::PAUSED, $source, $adminId !== null ? (int) $adminId : null);
            }
        }
    }

    /**
     * A new store (Store::created): where its journal starts. The status track always gets its row, the switch only
     * when it is off. A store created available (`resumed`, baseline) is known to the journal from this moment; one
     * created not available (as ApplicationPipeline creates it: in moderation) has never worked, so its row is
     * `onboarding` and AvailabilityReport counts nothing until its first `resumed`.
     * Attributes the INSERT left to the column defaults: status `pending`, is_active and is_open true.
     */
    public static function storeCreated(Store $store): void
    {
        rescue(function () use ($store) {
            $attributes = $store->getAttributes();
            $available = self::storeAvailable($attributes['status'] ?? StoreStatus::PENDING->value, $attributes['is_active'] ?? true);
            self::record((int) $store->id, null, StoreAvailabilityEvent::TRACK_STATUS, $available ? AvailabilityKind::RESUMED : AvailabilityKind::PAUSED, $available ? AvailabilitySource::BASELINE : AvailabilitySource::ONBOARDING, null);
            if (!($attributes['is_open'] ?? true)) {
                self::record((int) $store->id, null, StoreAvailabilityEvent::TRACK_SWITCH, AvailabilityKind::CLOSED, AvailabilitySource::BASELINE, null);
            }
        });
    }

    public static function branchUpdated(Branch $branch): void
    {
        rescue(fn () => self::onBranchUpdated($branch));
    }

    private static function onBranchUpdated(Branch $branch): void
    {
        if (!$branch->wasChanged('status') && !$branch->wasChanged('is_active')) {
            return;
        }
        $was = self::branchAvailable($branch->getRawOriginal('status'), $branch->getRawOriginal('is_active'));
        $is = self::branchAvailable($branch->getAttributes()['status'] ?? null, $branch->getAttributes()['is_active'] ?? null);
        if ($was !== $is) {
            [$source, $actor] = self::actor();
            self::record((int) $branch->store_id, (int) $branch->id, StoreAvailabilityEvent::TRACK_BRANCH, $is ? AvailabilityKind::RESUMED : AvailabilityKind::PAUSED, $source, $actor);
        }
    }

    /** A new branch (Branch::created): a row only when it starts unavailable */
    public static function branchCreated(Branch $branch): void
    {
        rescue(function () use ($branch) {
            $attributes = $branch->getAttributes();
            if (!self::branchAvailable($attributes['status'] ?? null, $attributes['is_active'] ?? null)) {
                self::record((int) $branch->store_id, (int) $branch->id, StoreAvailabilityEvent::TRACK_BRANCH, AvailabilityKind::PAUSED, AvailabilitySource::BASELINE, null);
            }
        });
    }

    /**
     * One journal row, now. Never throws; false when the row could not be written (reported).
     *
     * Written as the login role (TenantRls::asApp; owner decision T3 Q5, a listed use in TenantRlsInventoryTest): the
     * row is the journal of a status change, and it must be written whoever makes the change and whichever store is
     * bound: an admin action, a ledger booking that locks the store for debt inside another request's transaction,
     * a new store created by a signed-in owner. It needs no row of another store: store_id is always the id of the
     * store (or of the branch's store) whose own row was just saved. The savepoint keeps a failed INSERT from
     * aborting the caller's transaction; rescue() reports it and goes on.
     */
    public static function record(int $storeId, ?int $branchId, int $track, AvailabilityKind $kind, AvailabilitySource $source, ?int $actorId): bool
    {
        return (bool) rescue(fn () => TenantRls::asApp(fn () => DB::transaction(fn () => DB::table('store_availability_events')->insert([
            'store_id' => $storeId,
            'branch_id' => $branchId,
            'track' => $track,
            'kind' => $kind->value,
            'source' => $source->value,
            'at' => now()->utc()->format('Y-m-d H:i:s'),
            'actor_id' => $actorId,
        ]))), false);
    }

    /**
     * Who flipped the owner's switch or paused a branch: the signed-in member (a RIZQIM team account: `admin`), else
     * `system` (console, a job).
     *
     * @return array{AvailabilitySource, int|null}
     */
    private static function actor(): array
    {
        $user = auth()->user();
        if (!$user instanceof User) {
            return [AvailabilitySource::SYSTEM, null];
        }

        return [$user->isPlatformAccount() ? AvailabilitySource::ADMIN : AvailabilitySource::OWNER, (int) $user->id];
    }

    /** The store track: available when the status is `active` and is_active */
    public static function storeAvailable(mixed $status, mixed $active): bool
    {
        return self::value($status) === StoreStatus::ACTIVE->value && (bool) $active;
    }

    /** A status of a store that has not started working (moderation) or never will (rejected) */
    public static function onboardingStatus(mixed $status): bool
    {
        return in_array(self::value($status), [StoreStatus::PENDING->value, StoreStatus::UNDER_REVIEW->value, StoreStatus::REJECTED->value], true);
    }

    /** The column default of branches.status is `active`, of is_active true */
    public static function branchAvailable(mixed $status, mixed $active): bool
    {
        return (self::value($status) ?? BranchStatus::ACTIVE->value) === BranchStatus::ACTIVE->value && (bool) ($active ?? true);
    }

    private static function value(mixed $status): ?string
    {
        return $status instanceof BackedEnum ? (string) $status->value : ($status === null ? null : (string) $status);
    }
}
