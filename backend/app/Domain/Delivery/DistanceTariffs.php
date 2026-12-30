<?php

namespace App\Domain\Delivery;

use App\Enums\BranchStatus;
use App\Models\Branch;
use App\Models\BranchDeliveryTariff;
use App\Models\Store;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;

/**
 * Which tariff by the kilometre is in force: of a branch, the last version saved for it. A branch without one of its own (it
 * was opened after the owner set the prices) goes by the store's first branch that has one, by id, as a new branch
 * starts in the first branch's format: an address the store is listed for always has a price, never a silent zero.
 */
final class DistanceTariffs
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function any(int $storeId): bool
    {
        return BranchDeliveryTariff::query()->where('store_id', $storeId)->exists();
    }

    /**
     * The branches' own tariffs in force, the lowest branch id first.
     *
     * @return array<int, BranchDeliveryTariff> by branch id
     */
    public function ofStore(int $storeId): array
    {
        return $this->ofStores([$storeId])[$storeId] ?? [];
    }

    /**
     * @param  array<int, BranchDeliveryTariff>  $own  ofStore()
     */
    public static function for(int $branchId, array $own): ?BranchDeliveryTariff
    {
        return $own[$branchId] ?? ($own === [] ? null : $own[min(array_keys($own))]);
    }

    /**
     * Saves the branch's numbers as a new version, with its audit line; nothing when they are the ones in force. The
     * caller holds the store's row lock: two saves at once must not both take one version number.
     *
     * @param  array{base_fee: string, included_km: string, per_km_fee: string, max_fee: string, free_delivery_from: string|null}  $numbers
     */
    public function save(Branch $branch, array $numbers): void
    {
        $last = BranchDeliveryTariff::query()->where('branch_id', $branch->id)->orderByDesc('version')->first();
        $tariff = new BranchDeliveryTariff($numbers + [
            'store_id' => (int) $branch->store_id, 'branch_id' => (int) $branch->id, 'version' => ($last->version ?? 0) + 1, 'created_by' => Auth::id(),
        ]);
        $before = $last?->numbers() ?? [];
        $after = $tariff->numbers();
        if ($before === $after) {
            return;
        }

        $tariff->save();
        $this->audit->record('delivery_tariff.saved', $tariff, $before, $after, ['version' => $tariff->version]);
    }

    /**
     * After numbers were saved for some branches: the $others without numbers of their own that would now go by other ones
     * (the branch they went by got new ones, or one with a lower id got its first) get the ones they went by as their
     * own. A price never changes because of a save for another branch.
     *
     * @param  list<Branch>  $others  the store's branches nothing was saved for, locked by the caller with the store
     * @param  array<int, BranchDeliveryTariff>  $before  ofStore() of before the save
     */
    public function keepOthers(array $others, array $before): void
    {
        $others = array_filter($others, fn (Branch $branch) => !isset($before[(int) $branch->id]));
        if ($before === [] || $others === []) {
            return;
        }
        $numbers = $before[min(array_keys($before))]->numbers();
        $after = $this->ofStore((int) $others[array_key_first($others)]->store_id);
        if ($after[min(array_keys($after))]->numbers() !== $numbers) {
            foreach ($others as $branch) {
                $this->save($branch, $numbers);
            }
        }
    }

    /**
     * Before the branch, locked by the caller, is deleted with its tariffs (BranchService::delete): the branches that went by its tariff get it as
     * their own, so that no price of theirs changes, nor does the store fall back to its one fee, because of it.
     */
    public function handOver(Branch $branch): void
    {
        if (!$this->any((int) $branch->store_id)) {
            return;
        }
        Store::query()->whereKey($branch->store_id)->lock(Store::ledgerLock())->first(['id']);
        $own = $this->ofStore((int) $branch->store_id);
        if ($own === [] || min(array_keys($own)) !== (int) $branch->id) {
            return;
        }
        $numbers = $own[(int) $branch->id]->numbers();
        foreach (Branch::query()->where('store_id', $branch->store_id)->whereKeyNot(array_keys($own))->orderBy('id')->get() as $heir) {
            $this->save($heir, $numbers);
        }
    }

    /**
     * The lowest fee of each store: the smallest base among the branches that can deliver (they work, with a point and a
     * radius); of a store without any such branch now, among its tariffs.
     *
     * @param  list<int>  $storeIds
     * @return array<int, Money> by store id
     */
    public function lowestFees(array $storeIds): array
    {
        $own = $this->ofStores($storeIds);
        if ($own === []) {
            return [];
        }

        $delivering = [];
        $branches = Branch::query()->whereIn('store_id', array_keys($own))
            ->where('status', BranchStatus::ACTIVE->value)
            ->where(fn ($query) => $query->whereNull('is_active')->orWhere('is_active', true))
            ->whereNotNull('latitude')->whereNotNull('longitude')->whereNotNull('radius_km')
            ->toBase()->get(['id', 'store_id']);
        foreach ($branches as $branch) {
            $delivering[(int) $branch->store_id][] = (int) $branch->id;
        }

        $fees = [];
        foreach ($own as $storeId => $tariffs) {
            $inForce = array_filter(array_map(fn (int $branchId) => self::for($branchId, $tariffs), $delivering[$storeId] ?? []));
            $bases = array_map(fn (BranchDeliveryTariff $tariff) => $tariff->base_fee, array_values($inForce !== [] ? $inForce : $tariffs));
            $fees[$storeId] = Money::min(...$bases);
        }

        return $fees;
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<int, array<int, BranchDeliveryTariff>> by store id, then by branch id
     */
    private function ofStores(array $storeIds): array
    {
        $tariffs = [];
        $rows = BranchDeliveryTariff::query()->selectRaw('DISTINCT ON (branch_id) *')->whereIn('store_id', $storeIds)
            ->orderBy('branch_id')->orderByDesc('version')->get();
        foreach ($rows as $row) {
            $tariffs[(int) $row->store_id][(int) $row->branch_id] = $row;
        }

        return $tariffs;
    }
}
