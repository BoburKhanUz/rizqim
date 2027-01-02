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
     * @return list<array{kind: string, name: string, address: string|null, metres: int|null, same: list<string>}>
     */
    public static function of(AgentPlace $place): array
    {
        $rows = self::stores($place)->map(fn (array $like) => $like['row'])->all();

        $applications = StoreApplication::query()->whereNull('store_id')->whereKeyNot($place->application_id ?? 0)
            ->whereNotIn('stage', [StoreApplicationStage::REJECTED->value, StoreApplicationStage::ACTIVE->value])
            ->where(fn (Builder $any) => self::alike($any, $place, 'phone')->orWhereRaw('lower(name) = ?', [mb_strtolower($place->name)]))
            ->orderBy('id')->get();
        $places = Agents::rows(fn () => AgentPlace::query()->whereKeyNot($place->id)->whereNull('released_at')
            ->whereDoesntHave('application', fn (Builder $application) => $application->whereNotNull('store_id'))
            ->where(fn (Builder $any) => self::alike($any, $place, 'owner_phone')
                ->when($place->lat !== null, fn (Builder $near) => $near->orWhere(fn (Builder $box) => self::box($box, $place, 'lat', 'lng'))))
            ->orderBy('id')->get());
        // An application with a place of its own is told once, as the place
        $withPlace = Agents::rows(fn () => AgentPlace::query()->whereIn('application_id', $applications->modelKeys())->whereNull('released_at')->pluck('application_id'));

        foreach ($applications->whereNotIn('id', $withPlace->all()) as $application) {
            $rows[] = self::row($place, 'application', $application->name, $application->city, null, $application->phone, $application->tin);
        }
        foreach ($places as $other) {
            $rows[] = self::row($place, 'place', $other->name, $other->address, self::metres($place, $other->lat, $other->lng), $other->owner_phone, $other->tin);
        }

        return array_values(array_filter($rows));
    }

    /** The restaurant that is this very one: the same name on the same doorstep, or the same taxpayer there or by that name. */
    public static function certain(AgentPlace $place): ?Store
    {
        return self::stores($place)->first(fn (array $like) => count(array_intersect(['name', 'point', 'tin'], $like['row']['same'])) > 1)['store'] ?? null;
    }

    /**
     * @return Collection<int, array{store: Store, row: array{kind: string, name: string, address: string|null, metres: int|null, same: list<string>}}>
     */
    private static function stores(AgentPlace $place): Collection
    {
        $ids = ($place->tin === null ? collect() : Store::query()->where('tin', $place->tin)->pluck('id'))
            ->merge($place->lat === null ? [] : Branch::query()->where(fn (Builder $box) => self::box($box, $place, 'latitude', 'longitude'))->pluck('store_id'))
            ->merge($place->owner_phone === null ? [] : User::query()->where('phone', $place->owner_phone)->where('role', UserRole::OWNER->value)->pluck('store_id'))
            ->filter()->unique()->diff([$place->application?->store_id])->values();
        $branches = Branch::query()->whereIn('store_id', $ids)->orderBy('id')->get()->groupBy('store_id');
        $phones = User::query()->whereIn('store_id', $ids)->where('role', UserRole::OWNER->value)->pluck('phone', 'store_id');
        $like = [];
        foreach (Store::query()->whereIn('id', $ids)->where('status', '!=', StoreStatus::REJECTED->value)->orderBy('id')->get() as $store) {
            $nearest = ($branches[$store->id] ?? collect())
                ->map(fn (Branch $branch) => ['address' => $branch->address, 'metres' => self::metres($place, $branch->latitude, $branch->longitude)])
                ->sortBy(fn (array $branch) => $branch['metres'] ?? PHP_INT_MAX)->first();
            $row = self::row($place, 'store', (string) $store->name, $nearest['address'] ?? $store->address, $nearest['metres'] ?? null, $phones[$store->id] ?? null, $store->tin);
            if ($row !== null) {
                $like[] = ['store' => $store, 'row' => $row];
            }
        }

        return collect($like);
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
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    private static function alike(Builder $query, AgentPlace $place, string $phone): Builder
    {
        return $query->when($place->owner_phone !== null, fn (Builder $by) => $by->orWhere($phone, $place->owner_phone))
            ->when($place->tin !== null, fn (Builder $by) => $by->orWhere('tin', $place->tin))
            // Of no phone, TIN or point nothing is alike
            ->orWhereRaw('false');
    }

    /**
     * A square around the place, which the real distance then narrows.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    private static function box(Builder $query, AgentPlace $place, string $lat, string $lng): Builder
    {
        $up = self::SAME_NAME_M / 111_000;
        $aside = $up / max(0.1, cos(deg2rad((float) $place->lat)));

        return $query->whereBetween($lat, [$place->lat - $up, $place->lat + $up])->whereBetween($lng, [$place->lng - $aside, $place->lng + $aside]);
    }
}
