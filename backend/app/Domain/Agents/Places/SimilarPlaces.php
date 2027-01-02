<?php

namespace App\Domain\Agents\Places;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Enums\AgentSimilarBadge;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Delivery\Geometry;
use App\Domain\PhotoImport\NameKey;
use App\Enums\StoreStatus;
use App\Services\Admin\Today\PlatformStats;
use Illuminate\Support\Facades\DB;

/**
 * "Is this restaurant somebody's already?", asked while the agent types: RIZQIM's restaurants and the places reserved by others
 * whose name holds what is typed, or is held by it; the nearest first. A few rows and nothing that says whose: it must not serve as
 * a list of the others' work. A place nobody has agreed to is not shown.
 */
final class SimilarPlaces
{
    private const LETTERS = 3;

    private const ROWS = 5;

    /**
     * @return list<array{name: string, address: string|null, badge: string, until: string|null}>
     *
     * @see AgentShapes::SIMILAR
     *
     * @throws AgentRefusal name_short
     */
    public static function find(Agent $agent, string $name, ?float $lat, ?float $lng): array
    {
        $key = NameKey::of($name);
        if (mb_strlen($key) < self::LETTERS) {
            throw new AgentRefusal(AgentReason::NAME_SHORT);
        }
        $found = Agents::rows(fn () => [...self::reserved($agent, $key), ...self::connected($key)]);
        $far = fn (array $row): float => $lat !== null && $lng !== null && $row['lat'] !== null && $row['lng'] !== null
            ? Geometry::haversineKm($lat, $lng, (float) $row['lat'], (float) $row['lng']) : INF;
        usort($found, fn (array $a, array $b) => [$far($a), mb_strlen($a['name']), $a['name']] <=> [$far($b), mb_strlen($b['name']), $b['name']]);

        return array_map(fn (array $row) => ['name' => $row['name'], 'address' => $row['address'], 'badge' => $row['badge']->value, 'until' => $row['until']], array_slice($found, 0, self::ROWS));
    }

    /**
     * @return list<array{name: string, address: string|null, badge: AgentSimilarBadge, until: string|null, lat: float|null, lng: float|null}>
     */
    private static function reserved(Agent $agent, string $key): array
    {
        $places = AgentPlace::query()->with('application')->where('agent_id', '!=', $agent->id)->whereNotNull('consent_at')->whereNull('released_at')
            ->whereRaw('(strpos(name_key, ?) > 0 OR (length(name_key) >= ? AND strpos(?, name_key) > 0))', [$key, self::LETTERS, $key])->get();
        $rows = [];
        foreach ($places as $place) {
            $step = $place->step();
            // From the approval on there is a store, found as one
            if (!in_array($step, [AgentPlaceStep::AGREED, AgentPlaceStep::RETURNED, AgentPlaceStep::IN_REVIEW], true) || PlaceSteps::reservationOver($place)) {
                continue;
            }
            $until = $step === AgentPlaceStep::IN_REVIEW ? null : $place->reserved_until?->copy()->timezone(PlatformStats::TIMEZONE)->format('Y-m-d');
            $rows[] = ['name' => $place->name, 'address' => $place->address, 'badge' => AgentSimilarBadge::RESERVED, 'until' => $until, 'lat' => $place->lat, 'lng' => $place->lng];
        }

        return $rows;
    }

    /**
     * @return list<array{name: string, address: string|null, badge: AgentSimilarBadge, until: null, lat: float|null, lng: float|null}>
     */
    private static function connected(string $key): array
    {
        // Two spellings are one only through NameKey, which SQL does not know: every name is read (two columns of a small table)
        $names = DB::table('stores')->whereNull('deleted_at')->where('status', '!=', StoreStatus::REJECTED->value)->pluck('name', 'id')->filter(function (string $name) use ($key) {
            $other = NameKey::of($name);

            return str_contains($other, $key) || (mb_strlen($other) >= self::LETTERS && str_contains($key, $other));
        });
        $branches = DB::table('branches')->whereIn('store_id', $names->keys())->orderByDesc('id')->get(['store_id', 'address', 'latitude', 'longitude'])->keyBy('store_id');

        return $names->map(function (string $name, int $id) use ($branches) {
            $branch = $branches->get($id);

            return [
                'name' => $name, 'address' => $branch?->address, 'badge' => AgentSimilarBadge::CONNECTED, 'until' => null,
                'lat' => isset($branch->latitude) ? (float) $branch->latitude : null, 'lng' => isset($branch->longitude) ? (float) $branch->longitude : null,
            ];
        })->values()->all();
    }
}
