<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Marketplace\StoreCards;
use App\Domain\Marketplace\StoreSchedule;
use App\Domain\Marketplace\WorkingBranches;
use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\Catalog\MenuAvailability;
use App\Support\RowId;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

#[Group('Catalog', "Mijoz uchun menyu: umumiy lenta yoki bitta restoran menyusi.")]
class MenuAvailabilityController extends Controller
{
    use ApiResponse;

    /**
     * Menu availability per branch
     *
     * What cannot be ordered right now on each active branch of the store (P1-21): `stopped` product/variant/modifier
     * ids (stop-list and branch switches, `stop_list` has reasons and `until`), `sold_out.variants` (batch stock:
     * "tugadi") and the open `batches`, one row per dish with what is left in all its batches. With `branch_id` it is the
     * staff's answer (tills, staff screens): a dish whose open batch is at 0 stays on sale there with 0 left, and only a
     * closed batch makes it sold out; without it the customers', who stop at 0. Refetch it on the `menu.availability_changed` event (public
     * channel `menu.{store_id}`). `is_open` (without `branch_id`): whether the branch would take a customer's order
     * now. The same data is in GET /catalog?store_id=… as `availability`.
     *
     * Wave M2: without `branch_id` (the Mini App) it comes from the read model's availability overlay, at most 15 s
     * old (App\Domain\Marketplace\MarketplaceBrowse); with a branch (tills, staff screens) from the tables.
     */
    #[QueryParameter('store_id', description: "The store's uuid or numeric id.", required: true, type: 'string')]
    #[QueryParameter('branch_id', description: 'Only this branch.', type: 'int')]
    public function index(Request $request, MenuAvailability $availability): JsonResponse
    {
        $storeKey = $request->query('store_id', '');
        $storeKey = is_string($storeKey) ? $storeKey : '';
        $field = ctype_digit($storeKey) ? 'id' : 'uuid';
        if ($storeKey === '' || ($field === 'uuid' && !preg_match('/^[a-f\d]{8}-(?:[a-f\d]{4}-){3}[a-f\d]{12}$/i', $storeKey))) {
            return $this->error('Store not found.', [], 404);
        }

        // P1-34: a numeric id must fit the id column (a longer one used to fail the query with a 500)
        $storeId = $field === 'id' ? RowId::parse($storeKey) : null;
        $branchId = $request->query('branch_id');
        if (($field === 'id' && $storeId === null) || ($branchId !== null && $branchId !== '' && RowId::parse($branchId) === null)) {
            $invalid = $field === 'id' && $storeId === null ? 'store_id' : 'branch_id';
            throw ValidationException::withMessages([$invalid => "{$invalid} musbat butun son bo'lishi kerak."]);
        }

        $store = WorkingBranches::mark(Store::query()->select(['id', 'uuid', 'is_active', 'is_open', 'open_time', 'close_time', 'timezone']))->where($field, $storeId ?? strtolower($storeKey))->first();
        if (!$store || !$store->is_active) {
            return $this->error('Store not found.', [], 404);
        }

        $branchId = RowId::parse($branchId);
        $branches = $availability->forStore((int) $store->id, $branchId);
        if ($branchId === null) {
            // Phase 8 (H2-F): not for a till, which names its branch and sells whatever the hours
            self::sayOpen($branches, $store);
        }

        return $this->success([
            'store_id' => (int) $store->id,
            'branches' => $branches,
            'generated_at' => now()->toJSON(),
        ]);
    }

    /**
     * StoreCards::withOpen, in place: the OpenAPI document reads the shape of a branch where it is asked for.
     *
     * @param  list<array<string, mixed>>  $branches
     */
    private static function sayOpen(array &$branches, Store $store): void
    {
        $branches = StoreCards::withOpen($branches, StoreSchedule::of($store), 'branch_id');
    }
}
