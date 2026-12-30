<?php

namespace App\Domain\Fleet;

use App\Domain\Delivery\DistanceFee;
use App\Domain\Delivery\Geometry;
use App\Domain\Delivery\InvalidGeometryException;
use App\Domain\Fleet\Models\FleetTariff;
use App\Domain\Fleet\Models\FleetZone;
use App\Models\BranchDeliveryTariff;
use App\Rules\WholeSom;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use App\Support\Tenancy\TenantRls;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The zones of RIZQIM's couriers and their prices: the one writer and the one reader. The numbers are the owner's: nothing
 * here has a price of its own, and a zone without a tariff does not open.
 *
 * RIZQIM's own tables: the tenant role has no rights on them, so a store's request reads them as the login role (asApp).
 */
final class FleetZones
{
    /** How far a zone reaches from its middle (docs/PHASE8_COURIERS_PLAN.md 5.1) */
    public const MAX_RADIUS_M = 3000;

    public const MIN_RADIUS_M = 100;

    public const MAX_BUSY_FACTOR = 3;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * A new zone, or a new name or shape of $zone. Never opened here.
     *
     * @param  array{name: string, center_lat?: float|null, center_lng?: float|null, radius_m?: int|null, geometry?: mixed}  $input  a circle or a GeoJSON polygon
     *
     * @throws ValidationException
     */
    public function save(array $input, ?FleetZone $zone = null): FleetZone
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:100'],
            'geometry' => ['nullable'],
            'center_lat' => ['nullable', 'required_without:geometry', 'prohibits:geometry', 'numeric', 'between:-90,90'],
            'center_lng' => ['nullable', 'required_without:geometry', 'prohibits:geometry', 'numeric', 'between:-180,180'],
            'radius_m' => ['nullable', 'required_without:geometry', 'prohibits:geometry', 'integer', 'min:' . self::MIN_RADIUS_M, 'max:' . self::MAX_RADIUS_M],
        ], [
            'name.*' => 'Hudud nomini yozing (100 belgigacha).',
            'radius_m.*' => 'Radius ' . self::MIN_RADIUS_M . ' metrdan ' . self::MAX_RADIUS_M . " metrgacha bo'lsin.",
            'center_lat.*' => 'Hudud markazini xaritada belgilang.',
            'center_lng.*' => 'Hudud markazini xaritada belgilang.',
        ])->validate();

        $fields = ['name' => $data['name'], 'geometry' => null, 'center_lat' => null, 'center_lng' => null, 'radius_m' => null];
        if (isset($data['geometry'])) {
            $fields['geometry'] = self::polygon($data['geometry']);
        } else {
            $fields = array_replace($fields, ['center_lat' => (float) $data['center_lat'], 'center_lng' => (float) $data['center_lng'], 'radius_m' => (int) $data['radius_m']]);
        }

        return TenantRls::asApp(fn () => DB::transaction(function () use ($fields, $zone) {
            $zone = $zone === null ? new FleetZone(['is_open' => false, 'created_by' => Auth::id()]) : $this->locked($zone);
            $before = $zone->exists ? $zone->only(array_keys($fields)) : [];
            $zone->fill($fields)->save();
            $this->audit->record('fleet_zone.saved', $zone, $before, $zone->only(array_keys($fields)), [], ['store_id' => null]);

            return $zone;
        }));
    }

    /**
     * The numbers as a new version, in force from the next order on; the last one again when they are the same. Whole so'm
     * and steps of DistanceFee, as a branch's tariff.
     *
     * @param  array<string, mixed>  $input  base_fee, included_km, per_km_fee, max_fee; busy_factor with busy_hours; courier_share (85 when left out)
     *
     * @throws ValidationException
     */
    public function saveTariff(FleetZone $zone, array $input): FleetTariff
    {
        $step = function (string $attribute, mixed $value, \Closure $fail) {
            if (is_numeric($value) && Money::of((string) $value)->toTiyin() % (DistanceFee::STEP * 100) !== 0) {
                $fail('Narx ' . DistanceFee::STEP . " so'mga karrali bo'lishi kerak (masalan 8000 yoki 8500).");
            }
        };
        $data = Validator::make($input, [
            'base_fee' => ['required', 'numeric', 'gt:0', 'max:9999999', new WholeSom, $step],
            'included_km' => ['required', 'numeric', 'decimal:0,1', 'min:0', 'max:' . BranchDeliveryTariff::INCLUDED_KM_MAX],
            'per_km_fee' => ['required', 'numeric', 'min:0', 'max:9999999', new WholeSom],
            'max_fee' => ['required', 'numeric', 'gte:base_fee', 'max:9999999', new WholeSom, $step],
            'busy_factor' => ['nullable', 'required_with:busy_hours', 'numeric', 'decimal:0,2', 'min:1', 'max:' . self::MAX_BUSY_FACTOR],
            'busy_hours' => ['nullable', 'array', 'max:10'],
            'busy_hours.*' => ['array:from,to'],
            'busy_hours.*.from' => ['required', 'date_format:H:i'],
            'busy_hours.*.to' => ['required', 'date_format:H:i', 'different:busy_hours.*.from'],
            'courier_share' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
        ], [
            'max_fee.gte' => "Eng ko'p narx asosiy narxdan kam bo'lmasin.",
            'busy_factor.*' => "Tig'iz soat koeffitsienti 1 dan " . self::MAX_BUSY_FACTOR . " gacha bo'lsin (masalan 1.2).",
            'busy_hours.*' => "Tig'iz soatlarni SS:DD ko'rinishida yozing (masalan 12:00 dan 14:00 gacha).",
            'courier_share.*' => "Kuryer ulushi 0 dan 100 foizgacha bo'lsin.",
        ])->validate();

        return TenantRls::asApp(fn () => DB::transaction(function () use ($data, $zone) {
            $zone = $this->locked($zone); // two saves at once must not take one version number
            $last = $this->tariffsOf([(int) $zone->id])[(int) $zone->id] ?? null;
            $tariff = new FleetTariff([
                'zone_id' => $zone->id, 'version' => ($last->version ?? 0) + 1, 'created_by' => Auth::id(),
                'base_fee' => $data['base_fee'], 'included_km' => $data['included_km'], 'per_km_fee' => $data['per_km_fee'], 'max_fee' => $data['max_fee'],
                'busy_factor' => $data['busy_factor'] ?? '1',
                'busy_hours' => ($data['busy_hours'] ?? []) === [] ? null : array_map(fn (array $hours) => ['from' => $hours['from'], 'to' => $hours['to']], array_values($data['busy_hours'])),
                'courier_share' => $data['courier_share'] ?? FleetTariff::COURIER_SHARE,
            ]);
            if ($last !== null && $last->numbers() === $tariff->numbers()) {
                return $last;
            }
            $tariff->save();
            $this->audit->record('fleet_tariff.saved', $tariff, $last?->numbers() ?? [], $tariff->numbers(), ['zone_id' => $zone->id, 'version' => $tariff->version], ['store_id' => null]);

            return $tariff;
        }));
    }

    /**
     * Opens or closes the zone. An order placed before keeps its price; the stores of a closed zone carry their orders
     * themselves (FleetDelivery).
     *
     * @throws ValidationException opened without a tariff
     */
    public function setOpen(FleetZone $zone, bool $open): FleetZone
    {
        return TenantRls::asApp(fn () => DB::transaction(function () use ($zone, $open) {
            $zone = $this->locked($zone);
            if ($open && $this->tariffsOf([(int) $zone->id]) === []) {
                throw ValidationException::withMessages(['is_open' => 'Avval hudud narxlarini kiriting: narxsiz hudud ochilmaydi.']);
            }
            $before = ['is_open' => $zone->is_open];
            if ($zone->is_open !== $open) {
                $zone->fill(['is_open' => $open])->save();
                $this->audit->record($open ? 'fleet_zone.opened' : 'fleet_zone.closed', $zone, $before, ['is_open' => $open], [], ['store_id' => null]);
            }

            return $zone;
        }));
    }

    /**
     * The tariffs in force of the open zones, with their zone. Of two zones over one point the lower id is asked first.
     *
     * @return list<array{zone: FleetZone, tariff: FleetTariff}>
     */
    public function open(): array
    {
        return TenantRls::asApp(function () {
            $zones = FleetZone::query()->where('is_open', true)->orderBy('id')->get();
            $tariffs = $this->tariffsOf($zones->modelKeys());
            $open = [];
            foreach ($zones as $zone) {
                if (isset($tariffs[$zone->id])) {
                    $open[] = ['zone' => $zone, 'tariff' => $tariffs[$zone->id]];
                }
            }

            return $open;
        });
    }

    public function isOpen(?int $zoneId): bool
    {
        return $zoneId !== null && TenantRls::asApp(fn () => FleetZone::query()->whereKey($zoneId)->where('is_open', true)->exists());
    }

    /**
     * Every zone with every version of its prices, the newest first: the control centre's.
     *
     * @return list<array{zone: FleetZone, tariffs: list<FleetTariff>}>
     */
    public function all(): array
    {
        $tariffs = FleetTariff::query()->orderByDesc('version')->get()->groupBy('zone_id');

        return array_values(FleetZone::query()->orderBy('id')->get()
            ->map(fn (FleetZone $zone) => ['zone' => $zone, 'tariffs' => array_values($tariffs->get($zone->id)?->all() ?? [])])->all());
    }

    /** @return list<string> the names of the other zones, open or not, that $zone lies over: a branch there gets the first of them (tariffAt()) */
    public function under(FleetZone $zone): array
    {
        return array_values(FleetZone::query()->whereKeyNot($zone->id)->orderBy('id')->get()->filter(fn (FleetZone $other) => $zone->overlaps($other))->map(fn (FleetZone $other) => $other->name)->all());
    }

    /** The tariff in force at a point (a branch's): null outside every open zone. */
    public function tariffAt(float $lat, float $lng): ?FleetTariff
    {
        foreach ($this->open() as ['zone' => $zone, 'tariff' => $tariff]) {
            if ($zone->covers($lat, $lng)) {
                return $tariff;
            }
        }

        return null;
    }

    private function locked(FleetZone $zone): FleetZone
    {
        return FleetZone::query()->whereKey($zone->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  list<int>  $zoneIds
     * @return array<int, FleetTariff> the last version of each, by zone id
     */
    private function tariffsOf(array $zoneIds): array
    {
        return $zoneIds === [] ? [] : FleetTariff::query()->selectRaw('DISTINCT ON (zone_id) *')->whereIn('zone_id', $zoneIds)
            ->orderBy('zone_id')->orderByDesc('version')->get()->keyBy('zone_id')->all();
    }

    /**
     * @return array{type: string, coordinates: list<mixed>}
     *
     * @throws ValidationException
     */
    private static function polygon(mixed $geometry): array
    {
        try {
            $polygon = Geometry::normalize($geometry);
        } catch (InvalidGeometryException $e) {
            throw ValidationException::withMessages(['geometry' => $e->getMessage()]);
        }
        if ($polygon['type'] !== 'Polygon') {
            throw ValidationException::withMessages(['geometry' => 'Hudud bitta shakldan iborat bo\'lsin.']);
        }
        $box = Geometry::boundingBox($polygon);
        $middle = [($box['min_lat'] + $box['max_lat']) / 2, ($box['min_lng'] + $box['max_lng']) / 2];
        foreach ($polygon['coordinates'][0] as [$lng, $lat]) {
            if (Geometry::haversineKm($lat, $lng, ...$middle) * 1000 > self::MAX_RADIUS_M) {
                throw ValidationException::withMessages(['geometry' => 'Hudud juda katta: markazidan chetigacha ' . (self::MAX_RADIUS_M / 1000) . " km dan oshmasin."]);
            }
        }

        return $polygon;
    }
}
