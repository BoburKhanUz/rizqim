<?php

namespace App\Domain\Agents\Review;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Delivery\Geometry;
use App\Domain\PhotoImport\NameKey;
use App\Enums\StoreApplicationStage;
use App\Enums\StoreStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Store;
use App\Models\StoreApplication;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What looks like a place an agent has sent: a connected restaurant, an application, another agent's place. For the office to
 * look at; certain() alone refuses. Runs in the control centre, where every store is readable.
 */
final class PlaceDuplicates
{
    /** One doorstep: what two phones' positions of the same place differ by */
    private const SAME_POINT_M = 50;

    /** Within this the same name is worth a look; "Osh markazi" across the town is not */
    private const SAME_NAME_M = 1000;

    /**
     * Of any number of places with the same few questions.
     *
     * @param  Collection<int, AgentPlace>  $places
     * @return array<int, list<array{kind: string, name: string, address: string|null, metres: int|null, same: list<string>}>> by the place
     */
    public static function of(Collection $places): array
    {
        $stores = self::stores($places);
        $applications = StoreApplication::query()->select('*')->selectRaw('lower(name) as name_lower')->whereNull('store_id')
            ->whereNotIn('stage', [StoreApplicationStage::REJECTED->value, StoreApplicationStage::ACTIVE->value])
            ->where(fn (Builder $any) => $any->whereIn('phone', self::each($places, 'owner_phone'))->orWhereIn('tin', self::each($places, 'tin'))
                ->orWhereIn(DB::raw('lower(name)'), $places->map(fn (AgentPlace $place) => mb_strtolower($place->name))->unique()))
            ->orderBy('id')->get();
        $others = Agents::rows(fn () => AgentPlace::query()->whereNull('released_at')
            ->whereDoesntHave('application', fn (Builder $application) => $application->whereNotNull('store_id'))
            ->where(fn (Builder $any) => self::around($any->whereIn('owner_phone', self::each($places, 'owner_phone'))->orWhereIn('tin', self::each($places, 'tin')), $places, 'lat', 'lng'))
            ->orderBy('id')->get());
        // An application with a place of its own is told once, as the place
        $withPlace = Agents::rows(fn () => AgentPlace::query()->whereIn('application_id', $applications->modelKeys())->whereNull('released_at')->pluck('application_id'));
        $applications = $applications->whereNotIn('id', $withPlace->all());

        $alike = [];
        foreach ($places as $place) {
            $rows = array_column(self::storesLike($place, $stores), 'row');
            foreach ($applications as $application) {
                if ($application->id !== $place->application_id && (self::same($place, $application->phone, $application->tin) || $application->getAttribute('name_lower') === mb_strtolower($place->name))) {
                    $rows[] = self::row($place, 'application', $application->name, $application->city, null, $application->phone, $application->tin);
                }
            }
            foreach ($others as $other) {
                if ($other->id !== $place->id && (self::same($place, $other->owner_phone, $other->tin) || self::near($place, $other->lat, $other->lng))) {
                    $rows[] = self::row($place, 'place', $other->name, $other->address, self::metres($place, $other->lat, $other->lng), $other->owner_phone, $other->tin);
                }
            }
            $alike[$place->id] = array_values(array_filter($rows));
        }

        return $alike;
    }

    /** The restaurant that is this very one: the same name on the same doorstep, or the same taxpayer there or by that name. */
    public static function certain(AgentPlace $place): ?Store
    {
        foreach (self::storesLike($place, self::stores(collect([$place]))) as $like) {
            if (count(array_intersect(['name', 'point', 'tin'], $like['row']['same'])) > 1) {
                return $like['store'];
            }
        }

        return null;
    }

    /**
     * The restaurants that may be like any of the places, with their branches and their owners' phones.
     *
     * @param  Collection<int, AgentPlace>  $places
     * @return list<array{store: Store, branches: Collection<int, Branch>, phones: list<string|null>}>
     */
    private static function stores(Collection $places): array
    {
        $ids = Store::query()->whereIn('tin', self::each($places, 'tin'))->pluck('id')
            ->merge(Branch::query()->where(fn (Builder $any) => self::around($any, $places, 'latitude', 'longitude'))->pluck('store_id'))
            ->merge(User::query()->whereIn('phone', self::each($places, 'owner_phone'))->where('role', UserRole::OWNER->value)->pluck('store_id'))
            ->filter()->unique()->values();
        $branches = Branch::query()->whereIn('store_id', $ids)->orderBy('id')->get()->groupBy('store_id');
        $owners = User::query()->whereIn('store_id', $ids)->where('role', UserRole::OWNER->value)->get(['id', 'store_id', 'phone'])->groupBy('store_id');

        return array_values(Store::query()->whereIn('id', $ids)->where('status', '!=', StoreStatus::REJECTED->value)->orderBy('id')->get()
            ->map(fn (Store $store) => ['store' => $store, 'branches' => $branches[$store->id] ?? collect(), 'phones' => array_values(($owners[$store->id] ?? collect())->pluck('phone')->all())])->all());
    }

    /**
     * @param  list<array{store: Store, branches: Collection<int, Branch>, phones: list<string|null>}>  $stores
     * @return list<array{store: Store, row: array{kind: string, name: string, address: string|null, metres: int|null, same: list<string>}}>
     */
    private static function storesLike(AgentPlace $place, array $stores): array
    {
        $like = [];
        foreach ($stores as ['store' => $store, 'branches' => $branches, 'phones' => $phones]) {
            $phone = in_array($place->owner_phone, $phones, true) ? $place->owner_phone : null;
            if ($store->id === $place->application?->store_id
                || (!self::same($place, $phone, $store->tin) && !$branches->contains(fn (Branch $branch) => self::near($place, $branch->latitude, $branch->longitude)))) {
                continue;
            }
            $nearest = $branches
                ->map(fn (Branch $branch) => ['address' => $branch->address, 'metres' => self::metres($place, $branch->latitude, $branch->longitude)])
                ->sortBy(fn (array $branch) => $branch['metres'] ?? PHP_INT_MAX)->first();
            $row = self::row($place, 'store', (string) $store->name, $nearest['address'] ?? $store->address, $nearest['metres'] ?? null, $phone, $store->tin);
            if ($row !== null) {
                $like[] = ['store' => $store, 'row' => $row];
            }
        }

        return $like;
    }

    /**
     * @return array{kind: string, name: string, address: string|null, metres: int|null, same: list<string>}|null
     */
    private static function row(AgentPlace $place, string $kind, string $name, ?string $address, ?int $metres, ?string $phone, ?string $tin): ?array
    {
        $key = mb_substr(NameKey::of($name), 0, 160);
        $sameTin = $tin !== null && $tin === $place->tin;
        $same = array_keys(array_filter([
            'name' => $key !== '' && $key === $place->name_key && ($sameTin || $metres === null || $metres <= self::SAME_NAME_M),
            'point' => $metres !== null && $metres <= self::SAME_POINT_M,
            'phone' => $phone !== null && $phone === $place->owner_phone,
            'tin' => $sameTin,
        ]));

        return $same === [] ? null : ['kind' => $kind, 'name' => $name, 'address' => $address, 'metres' => $metres, 'same' => $same];
    }

    private static function metres(AgentPlace $place, float|string|null $lat, float|string|null $lng): ?int
    {
        return $place->lat === null || $place->lng === null || $lat === null || $lng === null ? null : (int) round(Geometry::haversineKm($place->lat, $place->lng, (float) $lat, (float) $lng) * 1000);
    }

    /**
     * @param  Collection<int, AgentPlace>  $places
     * @return list<string>
     */
    private static function each(Collection $places, string $column): array
    {
        return array_values($places->pluck($column)->filter()->unique()->all());
    }

    /** Of no phone and no TIN nothing is alike. */
    private static function same(AgentPlace $place, ?string $phone, ?string $tin): bool
    {
        return ($phone !== null && $phone === $place->owner_phone) || ($tin !== null && $tin === $place->tin);
    }

    /**
     * In the square around any of the places.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @param  Collection<int, AgentPlace>  $places
     * @return Builder<T>
     */
    private static function around(Builder $query, Collection $places, string $lat, string $lng): Builder
    {
        foreach ($places->whereNotNull('lat')->whereNotNull('lng') as $place) {
            [$up, $aside] = self::square($place);
            $query->orWhere(fn (Builder $box) => $box->whereBetween($lat, [$place->lat - $up, $place->lat + $up])->whereBetween($lng, [$place->lng - $aside, $place->lng + $aside]));
        }

        // Of no point nothing is near
        return $query->orWhereRaw('false');
    }

    private static function near(AgentPlace $place, float|string|null $lat, float|string|null $lng): bool
    {
        if ($place->lat === null || $place->lng === null || $lat === null || $lng === null) {
            return false;
        }
        [$up, $aside] = self::square($place);

        return abs((float) $lat - $place->lat) <= $up && abs((float) $lng - $place->lng) <= $aside;
    }

    /**
     * Half of the square that the real distance then narrows.
     *
     * @return array{float, float}
     */
    private static function square(AgentPlace $place): array
    {
        $up = self::SAME_NAME_M / 111_000;

        return [$up, $up / max(0.1, cos(deg2rad((float) $place->lat)))];
    }
}
