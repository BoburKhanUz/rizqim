<?php

namespace App\Domain\AreaDemand;

use App\Domain\Marketplace\StoreDirectory;
use App\Models\AreaDemandRequest;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Wave X7: "Do'kon ochilsa xabar bering" — a customer's request to be told when a store starts delivering to a pin
 * that nobody delivers to today.
 *
 * One open request per customer and point; the point is the pin rounded to 0.001 degree (about 100 m), and only
 * that is stored. Asking again answers the same request; the customer can take it back. A customer keeps at most
 * `marketplace.area_demand.max_open_per_user` open requests: one more closes the oldest (a pin moved around).
 */
final class AreaDemand
{
    /** Decimal places of a stored point: 0.001 degree is about 111 m north-south and 85 m east-west in Uzbekistan */
    public const PRECISION = 3;

    /** A place name as a geocoder gives it: letters, digits, spaces and the usual punctuation, nothing else */
    private const NAME = "/^[\\p{L}\\p{M}\\p{N} .,'ʻʼ‘’`´\\-()]{2,80}$/u";

    public function __construct(private readonly StoreDirectory $directory) {}

    /**
     * Whether new requests are taken (AREA_DEMAND_ENABLED). Stored ones are answered, cancelled and fulfilled either way.
     */
    public static function enabled(): bool
    {
        return (bool) config('marketplace.area_demand.enabled', true);
    }

    /**
     * The stored form of a pin: both coordinates rounded, as the decimal strings the table keeps.
     *
     * @return array{lat: string, lng: string}
     */
    public static function point(float $lat, float $lng): array
    {
        return [
            'lat' => number_format(round($lat, self::PRECISION), self::PRECISION, '.', ''),
            'lng' => number_format(round($lng, self::PRECISION), self::PRECISION, '.', ''),
        ];
    }

    /**
     * A geocoder's region or district name, or null when the text is not a plain place name.
     */
    public static function placeName(mixed $name): ?string
    {
        if (!is_string($name)) {
            return null;
        }
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

        return preg_match(self::NAME, $name) === 1 ? $name : null;
    }

    public function open(User $user, float $lat, float $lng): ?AreaDemandRequest
    {
        return AreaDemandRequest::query()
            ->where('user_id', $user->id)
            ->where('status', AreaDemandRequest::OPEN)
            ->where(self::point($lat, $lng))
            ->first();
    }

    /**
     * Whether a listed store already delivers to the point (the store list's own rule: a branch within its radius).
     */
    public function covered(float $lat, float $lng): bool
    {
        return $this->directory->stores($this->directory->areaOf($lat, $lng, null, null)) !== [];
    }

    /**
     * The customer's open request for the point, created when there is none.
     *
     * @return array{request: AreaDemandRequest, created: bool}
     */
    public function request(User $user, float $lat, float $lng, ?string $region, ?string $district): array
    {
        $existing = $this->open($user, $lat, $lng);
        if ($existing !== null) {
            return ['request' => $existing, 'created' => false];
        }

        try {
            // A transaction of its own (a savepoint inside one): a refused insert must not poison the caller's
            $request = DB::transaction(fn () => AreaDemandRequest::create([
                'user_id' => $user->id,
                ...self::point($lat, $lng),
                'region' => $region,
                'district' => $district,
                'status' => AreaDemandRequest::OPEN,
            ]));
        } catch (UniqueConstraintViolationException) {
            // The same tap twice at once: the other request made it
            $existing = $this->open($user, $lat, $lng);
            if ($existing === null) {
                throw new \RuntimeException('The area demand request could not be stored.');
            }

            return ['request' => $existing, 'created' => false];
        }

        $this->closeBeyondTheCap($user, (int) $request->id);

        return ['request' => $request, 'created' => true];
    }

    /**
     * Takes the customer's open request for the point back. Nothing to take back is fine.
     */
    public function cancel(User $user, float $lat, float $lng): void
    {
        AreaDemandRequest::query()
            ->where('user_id', $user->id)
            ->where('status', AreaDemandRequest::OPEN)
            ->where(self::point($lat, $lng))
            ->update(['status' => AreaDemandRequest::CANCELLED, 'closed_at' => now()]);
    }

    private function closeBeyondTheCap(User $user, int $newestId): void
    {
        $cap = max(1, (int) config('marketplace.area_demand.max_open_per_user', 5));
        $keep = AreaDemandRequest::query()
            ->where('user_id', $user->id)
            ->where('status', AreaDemandRequest::OPEN)
            ->orderByDesc('id')
            ->limit($cap)
            ->pluck('id')
            ->all();

        AreaDemandRequest::query()
            ->where('user_id', $user->id)
            ->where('status', AreaDemandRequest::OPEN)
            ->whereNotIn('id', [...$keep, $newestId])
            ->update(['status' => AreaDemandRequest::CANCELLED, 'closed_at' => now()]);
    }
}
