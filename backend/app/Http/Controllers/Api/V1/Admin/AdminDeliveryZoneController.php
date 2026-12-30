<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Fleet\Enums\FleetCourierState;
use App\Domain\Fleet\FleetZones;
use App\Domain\Fleet\Models\FleetCourier;
use App\Domain\Fleet\Models\FleetTariff;
use App\Domain\Fleet\Models\FleetZone;
use App\Services\Admin\AdminAudit;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PHASE8 2D: Yetkazish → Hudud va tarif: where RIZQIM's couriers work and for how much. Reads need admin.delivery.view, changes
 * admin.couriers.manage and a step-up; App\Domain\Fleet\FleetZones checks, writes and audits them (fleet_zone.saved, .opened, .closed,
 * fleet_tariff.saved). Every change answers the whole list. Off (FLEET_ENABLED): 404.
 */
#[Group('Admin')]
class AdminDeliveryZoneController extends AdminController
{
    private const TARIFF = 'array{version: int, base_fee: string, included_km: string, per_km_fee: string, max_fee: string, busy_factor: string, busy_hours: list<array{from: string, to: string}>, courier_share: string, created_at: string|null}';

    private const ZONE = 'array{id: int, name: string, is_open: bool, center_lat: float|null, center_lng: float|null, radius_m: int|null, geometry: array<string, mixed>|null, couriers: int, tariffs: list<' . self::TARIFF . '>}';

    private const ZONES = 'array{success: true, message: string, data: array{zones: list<' . self::ZONE . '>}}';

    private const SAVED = 'array{success: true, message: string, data: array{zones: list<' . self::ZONE . '>, overlaps: list<string>}}';

    private const SHAPE = ['name', 'center_lat', 'center_lng', 'radius_m', 'geometry'];

    private const ERROR = 'array{success: false, message: string, code: string, data: array{reason: string}}';

    public function __construct(private readonly FleetZones $zones) {}

    /**
     * Zones and tariffs
     *
     * A zone is a circle (`center_lat`, `center_lng`, `radius_m`) or a GeoJSON polygon (`geometry`). `tariffs`: every version, the one in
     * force first; `couriers`: how many approved couriers work there.
     */
    #[ApiDocResponse(200, type: self::ZONES)]
    public function index(): JsonResponse
    {
        return $this->answer();
    }

    /**
     * New zone
     *
     * `name` and a circle or a `geometry`, at most 3 km from its middle (422). Closed until it is opened. `overlaps`: the names of the
     * zones it lies over; saved all the same.
     */
    #[ApiDocResponse(200, type: self::SAVED)]
    public function store(Request $request): JsonResponse
    {
        return $this->saved($request, $this->zones->save($request->only(self::SHAPE)));
    }

    /**
     * Change a zone's name or shape
     *
     * In force from the next order on. `overlaps` as for a new one.
     */
    #[ApiDocResponse(200, type: self::SAVED)]
    #[ApiDocResponse(404, 'No such zone (not_found)', type: self::ERROR)]
    public function update(Request $request, int $id): JsonResponse
    {
        return $this->change($request, $id, fn (FleetZone $zone) => $this->zones->save($request->only(self::SHAPE), $zone), true);
    }

    /**
     * Open or close a zone
     *
     * `is_open`. A zone without a tariff does not open (422). Orders placed before keep their price and their courier.
     */
    #[ApiDocResponse(200, type: self::ZONES)]
    public function open(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['is_open' => 'required|boolean'], UzValidation::messages());

        return $this->change($request, $id, fn (FleetZone $zone) => $this->zones->setOpen($zone, (bool) $data['is_open']));
    }

    /**
     * New prices
     *
     * `base_fee` for the first `included_km`, `per_km_fee` after them, `max_fee` at most; `busy_factor` in `busy_hours`; `courier_share`, percent
     * of the fee (85 when left out). A new version, in force from the next order on.
     */
    #[ApiDocResponse(200, type: self::ZONES)]
    public function tariff(Request $request, int $id): JsonResponse
    {
        return $this->change($request, $id, fn (FleetZone $zone) => $this->zones->saveTariff($zone, $request->only(['base_fee', 'included_km', 'per_km_fee', 'max_fee', 'busy_factor', 'busy_hours', 'courier_share'])));
    }

    /** @param  \Closure(FleetZone): mixed  $change */
    private function change(Request $request, int $id, \Closure $change, bool $shape = false): JsonResponse
    {
        $zone = FleetZone::query()->find($id);
        if ($zone === null) {
            return $this->refuse('Hudud topilmadi.', 'not_found', 404);
        }
        $change($zone);

        return $this->saved($request, $shape ? $zone->refresh() : null);
    }

    /** App\Domain\Fleet\FleetZones has recorded it, with the values before and after. */
    private function saved(Request $request, ?FleetZone $shaped = null): JsonResponse
    {
        AdminAudit::for($request)->skip();

        return $this->answer('Saqlandi.', $shaped === null ? [] : ['overlaps' => $this->zones->under($shaped)]);
    }

    /** @param  array{overlaps?: list<string>}  $with */
    private function answer(string $message = '', array $with = []): JsonResponse
    {
        $couriers = FleetCourier::query()->inState(FleetCourierState::APPROVED)->toBase()->whereNotNull('zone_id')->groupBy('zone_id')->selectRaw('zone_id, COUNT(*) AS couriers')->pluck('couriers', 'zone_id');

        return $this->success(['zones' => array_map(fn (array $row) => $row['zone']->only(['id', 'name', 'is_open', 'center_lat', 'center_lng', 'radius_m', 'geometry']) + [
            'couriers' => (int) ($couriers[$row['zone']->id] ?? 0),
            'tariffs' => array_map(fn (FleetTariff $tariff) => ['version' => $tariff->version] + $tariff->numbers() + ['created_at' => $tariff->created_at->toIso8601String()], $row['tariffs']),
        ], $this->zones->all())] + $with, $message);
    }
}
