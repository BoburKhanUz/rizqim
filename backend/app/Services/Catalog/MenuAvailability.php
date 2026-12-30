<?php

namespace App\Services\Catalog;

use App\Domain\Pos\Brands\BrandMenu;
use App\Domain\Pos\Ingredients\IngredientStops;
use App\Domain\Pos\Menu\BatchPlans;
use App\Domain\Pos\Menu\DailyMenuService;
use App\Domain\Pos\Menu\MealSets;
use App\Enums\BranchStatus;
use App\Enums\StopListSubject;
use App\Models\Branch;
use App\Models\BranchProductVariant;
use App\Models\MenuBatch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StopListEntry;
use App\Support\Quantity;
use Illuminate\Support\Collection;

/**
 * What is unavailable on a store's branches right now (P1-21): the stop-list (products, variants, modifiers, until a
 * time or removed), the older per-branch variant switch (branch_product_variants.is_active), and batch stock: a
 * variant is "tugadi" while none of its open batches can give one more unit, or when its product is batch-tracked and
 * the branch has no open batch for it. For staff (the tills, the waiters, the panel) an open batch at 0 is still sold
 * from: its number was a guess (OpenPots); they are told "tugadi" only without an open batch. Checkout (CreateOrderAction) enforces the same rules under row locks.
 */
class MenuAvailability
{
    /**
     * The availability of every active branch of the store (or just the one given), for the catalog API. The one given may
     * also be closed for a while (Phase 8, 6.8): its hall goes on selling during a pause, and the till reads its stop-list here.
     * Without a branch the answer is the customers' (a batch at 0 is sold out), with one the staff's (it is on sale with 0 left).
     *
     * @return list<array<string, mixed>>
     */
    public function forStore(int $storeId, ?int $branchId = null): array
    {
        $models = Branch::query()
            ->where('store_id', $storeId)
            ->whereIn('status', $branchId !== null ? [BranchStatus::ACTIVE->value, BranchStatus::TEMPORARILY_CLOSED->value] : [BranchStatus::ACTIVE->value])
            ->when($branchId !== null, fn ($query) => $query->whereKey($branchId))
            ->orderBy('id')
            ->get(['id', 'store_id', 'business_day_starts_at', 'pos_settings'])
            ->keyBy('id');
        $branches = $models->keys()->map(fn ($id) => (int) $id)->all();

        if ($branches === []) {
            return [];
        }

        // P6-15: "keyingi partiya HH:MM" of the dishes that are sold out
        $nextBatches = app(BatchPlans::class)->upcoming($branches);

        $entries = StopListEntry::query()
            ->whereIn('branch_id', $branches)
            ->active()
            ->orderBy('id')
            ->get()
            ->groupBy('branch_id');

        $overrides = BranchProductVariant::query()
            ->whereIn('branch_id', $branches)
            ->where('is_active', false)
            ->get(['branch_id', 'variant_id', 'hidden_reason'])
            ->groupBy('branch_id');

        $batches = MenuBatch::query()
            ->whereIn('branch_id', $branches)
            ->open()
            ->orderBy('id')
            ->get()
            ->groupBy('branch_id');

        // Variants of the store's batch-tracked products and of products with an open batch: the only ones a batch decides
        $productIds = Product::query()->where('store_id', $storeId)->where('batch_tracked', true)->pluck('id')
            ->merge(MenuBatch::query()->whereIn('branch_id', $branches)->open()->pluck('product_id'))
            ->unique()
            ->values()
            ->all();
        $variants = $productIds === [] ? collect() : ProductVariant::query()
            ->whereIn('product_id', $productIds)
            ->get(['id', 'product_id', 'batch_consumption', 'unit', 'min_quantity', 'quantity_step']);
        $tracked = Product::query()->whereIn('id', $productIds)->where('batch_tracked', true)->pluck('id')->flip();

        $result = [];
        foreach ($branches as $id) {
            $result[] = $this->branchAvailability(
                $id,
                $entries->get($id, collect()),
                $overrides->get($id, collect()),
                $batches->get($id, collect()),
                $variants,
                $tracked,
                $models->get($id),
                $nextBatches[$id] ?? [],
                $branchId !== null,
            );
        }

        return $result;
    }

    /**
     * How much of a batch one unit of the variant uses (1 portion unless set, e.g. 0.7).
     */
    public static function consumptionOf(ProductVariant $variant): Quantity
    {
        $consumption = Quantity::of($variant->batch_consumption ?? 1);

        return $consumption->isPositive() ? $consumption : Quantity::of(1);
    }

    /**
     * The variants a batch decides that cannot be sold now: each open batch has less left than one unit takes ($staff: that
     * stops nothing), or the product is batch-tracked and there is no open batch.
     *
     * @param  Collection<int, MenuBatch>  $batches  the branch's open batches
     * @param  Collection<int, ProductVariant>  $variants
     * @param  Collection<int|string, int>  $tracked  batch-tracked product ids (as keys)
     * @return list<int>
     */
    private static function soldOutIn(Collection $batches, Collection $variants, Collection $tracked, bool $staff): array
    {
        $soldOut = [];
        foreach ($variants as $variant) {
            $pots = OpenPots::of($variant, $batches->where('product_id', $variant->product_id));

            if ($pots->isEmpty() ? $tracked->has($variant->product_id) : !$staff && !OpenPots::canGive($variant, $pots)) {
                $soldOut[] = (int) $variant->id;
            }
        }

        return $soldOut;
    }

    /**
     * Ids of the variants that are sold out ("tugadi") on one branch right now (batch stock, see soldOutIn). Checkout uses
     * it to close a kompleks whose batch-tracked part is gone; the batch rows themselves are locked and rechecked later.
     *
     * @return list<int>
     */
    public function soldOutVariantIds(Branch $branch, bool $staff = false): array
    {
        $batches = MenuBatch::query()->where('branch_id', $branch->id)->open()->get();
        $productIds = Product::query()->where('store_id', $branch->store_id)->where('batch_tracked', true)->pluck('id')
            ->merge($batches->pluck('product_id'))
            ->unique()
            ->values()
            ->all();
        if ($productIds === []) {
            return [];
        }
        $variants = ProductVariant::query()->whereIn('product_id', $productIds)->get(['id', 'product_id', 'batch_consumption']);
        $tracked = Product::query()->whereIn('id', $productIds)->where('batch_tracked', true)->pluck('id')->flip();

        return self::soldOutIn($batches, $variants, $tracked, $staff);
    }

    /**
     * @param  Collection<int, StopListEntry>  $entries
     * @param  Collection<int, BranchProductVariant>  $overrides
     * @param  Collection<int, MenuBatch>  $batches
     * @param  Collection<int, ProductVariant>  $variants
     * @param  Collection<int|string, int>  $tracked  batch-tracked product ids (as keys)
     * @param  list<array<string, mixed>>  $nextBatches  the branch's planned batches still ahead (BatchPlans::upcoming)
     * @return array<string, mixed>
     */
    private function branchAvailability(int $branchId, Collection $entries, Collection $overrides, Collection $batches, Collection $variants, Collection $tracked, ?Branch $branch = null, array $nextBatches = [], bool $staff = false): array
    {
        $stopped = ['products' => [], 'variants' => [], 'modifiers' => []];
        $list = [];

        foreach ($entries as $entry) {
            // P6-55: an ingredient entry closes its dishes below (IngredientStops), it is no menu item itself
            if ($entry->subject_type === StopListSubject::INGREDIENT) {
                continue;
            }
            $key = match ($entry->subject_type) {
                StopListSubject::PRODUCT => 'products',
                StopListSubject::VARIANT => 'variants',
                StopListSubject::MODIFIER => 'modifiers',
            };
            $stopped[$key][] = (int) $entry->subject_id;
            $list[] = [
                'id' => (int) $entry->id,
                'type' => $entry->subject_type->value,
                'subject_id' => (int) $entry->subject_id,
                'reason' => $entry->reason,
                'until' => $entry->until?->toJSON(),
            ];
        }

        foreach ($overrides as $override) {
            $stopped['variants'][] = (int) $override->variant_id;
            $list[] = [
                'id' => null,
                'type' => StopListSubject::VARIANT->value,
                'subject_id' => (int) $override->variant_id,
                'reason' => $override->hidden_reason,
                'until' => null,
            ];
        }

        // P6-55 / B9: the dishes a stopped ingredient closes ("Tovuq tugadi", every brand and channel at once) and those
        // of a brand switched off on the branch, stopped like the stop-list; a dish's own entry stays as it is
        $ingredients = IngredientStops::resolve($entries);
        $derived = array_map(fn (array $closed) => $closed['reason'], $ingredients['closed']) + BrandMenu::offOnBranch($branchId);
        if ($derived !== []) {
            $own = array_fill_keys($stopped['products'], true);
            foreach ($derived as $productId => $reason) {
                if (!isset($own[$productId])) {
                    $own[$productId] = true;
                    $stopped['products'][] = $productId;
                    $list[] = ['id' => null, 'type' => StopListSubject::PRODUCT->value, 'subject_id' => $productId, 'reason' => $reason, 'until' => null];
                }
            }
        }

        $soldOut = self::soldOutIn($batches, $variants, $tracked, $staff);

        // P6-15: dishes off today's "Bugungi menyu", and kompleks with a stopped or sold-out part: stopped like the stop-list
        if ($branch !== null) {
            $stoppedProducts = array_fill_keys($stopped['products'], null);
            foreach (app(DailyMenuService::class)->offMenuProductIds($branch) as $productId) {
                if (!array_key_exists($productId, $stoppedProducts)) {
                    $stoppedProducts[$productId] = DailyMenuService::OFF_MENU_REASON;
                    $stopped['products'][] = $productId;
                    $list[] = ['id' => null, 'type' => StopListSubject::PRODUCT->value, 'subject_id' => $productId, 'reason' => DailyMenuService::OFF_MENU_REASON, 'until' => null];
                }
            }
            $blockedVariants = array_fill_keys(array_merge($stopped['variants'], $soldOut), null);
            // P6-31: a combo whose required slot has no available option closes like a kompleks with a stopped part
            $closed = app(MealSets::class)->closedByParts((int) $branch->store_id, $stoppedProducts, $blockedVariants)
                + app(\App\Domain\Pos\Menu\Combos::class)->closedBySlots((int) $branch->store_id, $stoppedProducts, $blockedVariants, array_fill_keys($stopped['modifiers'], null));
            foreach ($closed as $productId => $reason) {
                if (!array_key_exists($productId, $stoppedProducts)) {
                    $stoppedProducts[$productId] = $reason;
                    $stopped['products'][] = $productId;
                    $list[] = ['id' => null, 'type' => StopListSubject::PRODUCT->value, 'subject_id' => $productId, 'reason' => $reason, 'until' => null];
                }
            }
        }

        return [
            'branch_id' => $branchId,
            'stopped' => array_map(fn (array $ids) => array_values(array_unique($ids)), $stopped),
            'sold_out' => ['variants' => $soldOut],
            'stop_list' => $list,
            // P6-55 / B9: the ingredients stopped on the branch ({id, ingredient_id, name, reason, until}) and the dishes a
            // non-critical link only marks ({product_id, ingredient_ids}: still sold, "tovuqsiz")
            'stopped_ingredients' => $ingredients['ingredients'],
            'limited_products' => array_map(fn (int $productId, array $ids) => ['product_id' => $productId, 'ingredient_ids' => $ids], array_keys($ingredients['limited']), array_values($ingredients['limited'])),
            // P6-15: "keyingi partiya HH:MM", earliest first: {id, uuid, product_id, product_variant_id, planned_at, time, quantity, label}
            'next_batches' => $nextBatches,
            'batches' => self::dishRows($batches, $variants),
        ];
    }

    /**
     * ONE row per dish (and variant), as the installed tills and phones know it, however many pots it has open: the pots'
     * quantities added up, and the id, label and start of the oldest pot that still has food (else the oldest): an installed
     * till writes off through this id. Each pot on its own: GET /owner/batches.
     *
     * @param  Collection<int, MenuBatch>  $batches  in id order
     * @param  Collection<int, ProductVariant>  $variants  of these dishes at least
     * @return list<array{id: int, uuid: string, product_id: int, product_variant_id: int|null, label: string|null, quantity_produced: int|float, quantity_left: int|float, started_at: string|null}>
     */
    private static function dishRows(Collection $batches, Collection $variants): array
    {
        $rows = [];
        foreach ($batches->groupBy(fn (MenuBatch $batch) => $batch->product_id . '|' . $batch->product_variant_id) as $pots) {
            /** @var MenuBatch $oldest */
            $oldest = $pots->first(fn (MenuBatch $pot) => !OpenPots::isEmpty($pot, $variants->where('product_id', $pot->product_id))) ?? $pots->first();
            $sum = fn (string $column) => $pots->reduce(fn (Quantity $sum, MenuBatch $pot) => $sum->plus((string) $pot->getAttribute($column)), Quantity::zero())->toNumber();
            $rows[] = [
                'id' => (int) $oldest->id,
                'uuid' => (string) $oldest->uuid,
                'product_id' => (int) $oldest->product_id,
                'product_variant_id' => $oldest->product_variant_id !== null ? (int) $oldest->product_variant_id : null,
                'label' => $oldest->label,
                'quantity_produced' => $sum('quantity_produced'),
                'quantity_left' => $sum('quantity_left'),
                'started_at' => $oldest->started_at->toJSON(),
            ];
        }

        return $rows;
    }
}
