<?php

namespace App\Http\Controllers\Api\V1\Management;

use App\Domain\Delivery\DeliveryPricingMode;
use App\Domain\Delivery\DeliveryPricingSettings;
use App\Domain\Delivery\DistanceFee;
use App\Models\Branch;
use App\Models\BranchDeliveryTariff;
use App\Models\DeliveryZone;
use App\Models\Store;
use App\Rules\WholeSom;
use App\Support\Money;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Delivery by the kilometre (docs/ZONES.md, "Km bo'yicha narx"): how the store prices its own deliveries (one fee, zones or
 * by the kilometre) and each branch's numbers. zones.manage only (the owner), behind the store's flag `delivery_by_distance`
 * (403 `delivery_by_distance_off`: the panel then offers no such choice).
 */
#[Group('Owner: delivery pricing', "Yetkazib berish narxi usuli va km bo'yicha narxlar (ega, zones.manage).")]
class DeliveryPricingController extends ManagementController
{
    private const TABLE = 'list<array{km: int, fee: string, reachable: bool|null}>';

    private const SETTINGS = 'array{mode: \'single\'|\'zones\'|\'distance\', chosen: \'single\'|\'zones\'|\'distance\'|null, min_order_amount: string, branches: list<array{id: int, name: string, works: bool, has_point: bool, radius_km: float, tariff: array{base_fee: string, included_km: string, per_km_fee: string, max_fee: string, free_delivery_from: string|null, version: int, own: bool, branch_id: int, saved_at: string}|null, table: ' . self::TABLE . '|null}>}';

    public function __construct(private readonly DeliveryPricingSettings $settings, \App\Services\Auth\PermissionService $permissions)
    {
        parent::__construct($permissions);
    }

    /**
     * How deliveries are priced
     *
     * `mode`: what is in force; `chosen`: what the owner chose (null: nothing yet: zones when the store has an active one,
     * else the one fee). Each branch with its numbers (`own: false`: it has none and goes by those of `branch_id`) and what
     * 1, 3, 5 and 10 km cost by them (`reachable: false`: beyond the branch's radius). Money is a string with two decimals.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::SETTINGS . '}')]
    public function show(Request $request): JsonResponse
    {
        return $this->success($this->settings->present($this->currentStore($request)));
    }

    /**
     * Save how deliveries are priced
     *
     * `mode`, `branches` or both, saved together. A branch's `base_fee` and `max_fee` are multiples of 500 so'm, `max_fee` is
     * not below `base_fee`; `included_km` has at most one decimal; `per_km_fee` is in whole so'm. Changed numbers become a
     * new version; orders already placed keep their price. How far a branch delivers is its `radius_km`. Zones are kept when
     * another way is chosen. 422 `tariff_required`: `distance` was chosen and no branch has numbers.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::SETTINGS . '}')]
    #[ApiDocResponse(404, type: 'array{success: false, message: string, data: list<mixed>}', description: 'Filial topilmadi (yoki boshqa restoranniki)')]
    public function update(Request $request): JsonResponse
    {
        $store = $this->currentStore($request);
        $data = $request->validate([
            'mode' => 'required_without:branches|nullable|string|in:single,zones,distance',
            'branches' => 'sometimes|array|min:1|max:500',
            'branches.*.branch_id' => 'required|integer|min:1|max:999999999999999999|distinct',
            'branches.*.base_fee' => ['required', 'numeric', 'min:0', 'max:' . DeliveryZone::AMOUNT_MAX, new WholeSom()],
            'branches.*.included_km' => 'required|numeric|min:0|max:' . BranchDeliveryTariff::INCLUDED_KM_MAX . '|decimal:0,1',
            'branches.*.per_km_fee' => ['required', 'numeric', 'min:0', 'max:' . DeliveryZone::AMOUNT_MAX, new WholeSom()],
            'branches.*.max_fee' => ['required', 'numeric', 'min:0', 'max:' . DeliveryZone::AMOUNT_MAX, new WholeSom()],
            'branches.*.free_delivery_from' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:' . DeliveryZone::AMOUNT_MAX, new WholeSom()],
        ], UzValidation::messages(['mode.required_without' => 'Narx usulini tanlang.']), $this->names('branches.*.'));

        $rows = [];
        foreach ($data['branches'] ?? [] as $i => $row) {
            $rows[] = ['branch' => $this->branchOf($store, (int) $row['branch_id']), 'numbers' => $this->numbers($row, "branches.{$i}.")];
        }
        $refused = $this->settings->save($store, isset($data['mode']) ? DeliveryPricingMode::from($data['mode']) : null, $rows);
        if ($refused === DeliveryPricingSettings::BRANCH_GONE) {
            return $this->error('Filial topilmadi.', [], 404);
        }
        if ($refused !== null) {
            return $this->error("Avval km bo'yicha narxni kiriting.", ['reason' => $refused], 422);
        }

        return $this->success($this->settings->present($store), 'Yetkazib berish narxi saqlandi.');
    }

    /**
     * Price table of typed numbers
     *
     * What 1, 3, 5 and 10 km would cost by the four numbers, before they are saved: nothing is written. With `branch_id`
     * each row says whether that branch's radius reaches it.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::TABLE . '}')]
    #[ApiDocResponse(404, type: 'array{success: false, message: string, data: list<mixed>}', description: 'Filial topilmadi (yoki boshqa restoranniki)')]
    public function table(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|min:1|max:999999999999999999',
            'base_fee' => ['required', 'numeric', 'min:0', 'max:' . DeliveryZone::AMOUNT_MAX, new WholeSom()],
            'included_km' => 'required|numeric|min:0|max:' . BranchDeliveryTariff::INCLUDED_KM_MAX . '|decimal:0,1',
            'per_km_fee' => ['required', 'numeric', 'min:0', 'max:' . DeliveryZone::AMOUNT_MAX, new WholeSom()],
            'max_fee' => ['required', 'numeric', 'min:0', 'max:' . DeliveryZone::AMOUNT_MAX, new WholeSom()],
        ], UzValidation::messages(), $this->names());

        $branch = isset($data['branch_id']) ? $this->branchOf($this->currentStore($request), (int) $data['branch_id']) : null;

        return $this->success($this->settings->table(new BranchDeliveryTariff($this->numbers($data)), $branch));
    }

    private function branchOf(Store $store, int $id): Branch
    {
        $branch = Branch::query()->where('store_id', $store->id)->find($id);
        if (!$branch instanceof Branch) {
            throw new HttpResponseException($this->error('Filial topilmadi.', [], 404));
        }

        return $branch;
    }

    /**
     * The numbers as the columns hold them, after the two rules that no rule string says.
     *
     * @param  array<string, mixed>  $data  validated
     * @return array{base_fee: string, included_km: string, per_km_fee: string, max_fee: string, free_delivery_from?: string|null}
     */
    private function numbers(array $data, string $field = ''): array
    {
        $errors = [];
        foreach (['base_fee', 'max_fee'] as $name) {
            if (Money::of($data[$name])->toTiyin() % (DistanceFee::STEP * 100) !== 0) {
                $errors[$field . $name] = $this->names()[$name] . ' ' . DistanceFee::STEP . " so'mga karrali bo'lishi kerak (masalan 8000 yoki 8500).";
            }
        }
        if (!isset($errors[$field . 'max_fee']) && Money::of($data['max_fee'])->isLessThan($data['base_fee'])) {
            $errors[$field . 'max_fee'] = "Eng ko'p haq boshlang'ich narxdan kam bo'lmasin.";
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $numbers = [
            'base_fee' => Money::of($data['base_fee'])->toString(),
            'included_km' => (string) $data['included_km'],
            'per_km_fee' => Money::of($data['per_km_fee'])->toString(),
            'max_fee' => Money::of($data['max_fee'])->toString(),
        ];
        if (array_key_exists('free_delivery_from', $data)) {
            $numbers['free_delivery_from'] = $data['free_delivery_from'] === null ? null : Money::of($data['free_delivery_from'])->toString();
        }

        return $numbers;
    }

    /**
     * @return array<string, string>
     */
    private function names(string $prefix = ''): array
    {
        return [
            $prefix . 'branch_id' => 'Filial',
            $prefix . 'base_fee' => "Boshlang'ich narx",
            $prefix . 'included_km' => 'Ichidagi km',
            $prefix . 'per_km_fee' => '1 km narxi',
            $prefix . 'max_fee' => "Eng ko'p haq",
            $prefix . 'free_delivery_from' => 'Bepul yetkazib berish chegarasi',
            'mode' => 'Narx usuli',
            'branches' => 'Filiallar',
        ];
    }
}
