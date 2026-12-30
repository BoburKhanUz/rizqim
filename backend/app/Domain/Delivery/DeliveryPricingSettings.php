<?php

namespace App\Domain\Delivery;

use App\Domain\Marketplace\BranchHours;
use App\Models\Branch;
use App\Models\BranchDeliveryTariff;
use App\Models\Store;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** The owner's page of how deliveries are priced: what is chosen and in force, and each branch's numbers with its price table. */
final class DeliveryPricingSettings
{
    /** The rows of the price table, in km */
    public const TABLE_KM = [1, 3, 5, 10];

    /** Kilometres were chosen and no branch has numbers */
    public const TARIFF_REQUIRED = 'tariff_required';

    public const BRANCH_GONE = 'branch_gone';

    public function __construct(
        private readonly DeliveryPricing $pricing,
        private readonly DistanceTariffs $tariffs,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The mode and the numbers in one transaction under the store's lock, so that kilometres are never in force without
     * the numbers sent with them, and two saves at once are two versions. Otherwise nothing is saved, and it says why.
     *
     * @return self::TARIFF_REQUIRED|self::BRANCH_GONE|null
     *
     * @param  list<array{branch: Branch, numbers: array{base_fee: string, included_km: string, per_km_fee: string, max_fee: string, free_delivery_from?: string|null}}>  $branches
     */
    public function save(Store $store, ?DeliveryPricingMode $mode, array $branches): ?string
    {
        return DB::transaction(function () use ($store, $mode, $branches) {
            // The branches first, then the store: the order a checkout and a branch's deletion take them in. One deleted
            // since the caller read it is not found here, and one held here is deleted after this save, with its numbers.
            // All of the store's: the others may get numbers too (below)
            $ids = array_map(fn (array $row) => (int) $row['branch']->id, $branches);
            $held = $ids === [] ? [] : Branch::query()->where('store_id', $store->id)->orderBy('id')->lock('for key share')->get()->all();
            if (array_diff($ids, array_map(fn (Branch $branch) => (int) $branch->id, $held)) !== []) {
                return self::BRANCH_GONE;
            }

            $locked = Store::query()->whereKey($store->id)->lock(Store::ledgerLock())->firstOrFail();
            if ($mode === DeliveryPricingMode::DISTANCE && $branches === [] && !$this->tariffs->any((int) $store->id)) {
                return self::TARIFF_REQUIRED;
            }

            $own = $branches === [] ? [] : $this->tariffs->ofStore((int) $store->id);
            foreach ($branches as $row) {
                // The threshold is no part of the four numbers: left out, it stays as it was in force before this save, by
                // the branch's own numbers or by those it went by
                $kept = DistanceTariffs::for((int) $row['branch']->id, $own)->free_delivery_from ?? null;
                $this->tariffs->save($row['branch'], $row['numbers'] + ['free_delivery_from' => $kept]);
            }
            $this->tariffs->keepOthers(array_values(array_filter($held, fn (Branch $branch) => !in_array((int) $branch->id, $ids, true))), $own);

            $before = $this->pricing->chosenBy($locked);
            if ($mode !== null && $mode !== $before) {
                $locked->forceFill(['delivery_pricing_mode' => $mode->value])->save();
                $this->audit->record('store.delivery_pricing_changed', $locked, ['mode' => $before?->value], ['mode' => $mode->value], [], ['store_id' => (int) $store->id, 'branch_id' => null]);
            }
            $store->setRawAttributes($locked->getAttributes(), true);

            return null;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Store $store): array
    {
        $own = $this->tariffs->ofStore((int) $store->id);

        return [
            'mode' => $this->pricing->modeOf($store)->value,
            'chosen' => $this->pricing->chosenBy($store)?->value,
            // The minimum order of a store that prices by the kilometre or by one fee
            'min_order_amount' => Money::of($store->min_order_amount)->toString(),
            'branches' => array_values(Branch::query()->where('store_id', $store->id)->orderBy('id')->get()
                ->map(fn (Branch $branch) => $this->branch($branch, $own))->all()),
        ];
    }

    /**
     * @param  array<int, BranchDeliveryTariff>  $own  DistanceTariffs::ofStore
     * @return array<string, mixed>
     */
    private function branch(Branch $branch, array $own): array
    {
        $tariff = DistanceTariffs::for((int) $branch->id, $own);

        return [
            'id' => (int) $branch->id,
            'name' => (string) $branch->name,
            'works' => BranchHours::works($branch),
            'has_point' => $branch->latitude !== null && $branch->longitude !== null,
            'radius_km' => (float) $branch->radius_km,
            'tariff' => $tariff === null ? null : [
                ...$tariff->numbers(),
                'version' => $tariff->version,
                // false: the branch has no numbers of its own and goes by those of `branch_id`
                'own' => (int) $tariff->branch_id === (int) $branch->id,
                'branch_id' => (int) $tariff->branch_id,
                'saved_at' => $tariff->created_at->toIso8601String(),
            ],
            'table' => $tariff === null ? null : $this->table($tariff, $branch),
        ];
    }

    /**
     * What 1, 3, 5 and 10 km cost, by the calculator the orders are priced with. `reachable`: within the radius of the
     * branch (null: no branch was named); the radius is a straight line, the km of the table are not.
     *
     * @return list<array{km: int, fee: string, reachable: bool|null}>
     */
    public function table(BranchDeliveryTariff $tariff, ?Branch $branch): array
    {
        return array_map(fn (int $km) => [
            'km' => $km,
            'fee' => DistanceFee::forKm($tariff, $km)->fee->toString(),
            'reachable' => $branch === null ? null : $km <= (float) DistanceFee::between($tariff, max(0.0, (float) $branch->radius_km))->km,
        ], self::TABLE_KM);
    }
}
