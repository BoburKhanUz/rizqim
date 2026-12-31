<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Enums\StopListSubject;
use App\Models\MenuBatch;
use App\Models\StopListPeriod;
use Carbon\CarbonImmutable;

/**
 * Which dishes went off sale on the day and stayed off until the branch's last sale, each branch's own: by the stop-list's
 * history (the dish, its variant, or an ingredient that closes it) or because its last pot ended ("Tugadi"). Only what the
 * sales confirm: not one was sold after that moment, the branch went on selling other dishes for EARLY_SECONDS at least, and on
 * the day it is compared with some were sold after the same hour.
 */
final class OffSale
{
    /** A dish that goes off sale nearer than this to the branch's last sale did not end early */
    public const EARLY_SECONDS = 3600;

    private const FOREVER = PHP_INT_MAX;

    /**
     * @param  array<int, int>  $products  product id by variant id
     * @return array<string, array{at: int|null, ran_out: bool, variant_id: int, base_after: int}> by branch id . '|' . DaySales::variantKey(): since when (null: the whole day), whether because it ran out, and the same hour of the other day
     */
    public static function find(int $storeId, DaySales $now, DaySales $base, array $products): array
    {
        /** @var array<int, array{0: int, 1: int}> $open the first and the last sale of the day, by branch */
        $open = [];
        /** @var array<string, array{variant_id: int, branch_id: int, now: int|null, base: int|null}> $dishes when each was sold last */
        $dishes = [];
        foreach (['now' => $now, 'base' => $base] as $side => $day) {
            foreach ($day->rows as $row) {
                if (!$row['sums']['quantity']->isPositive()) {
                    continue;
                }
                $branchId = $row['branch_id'];
                if ($side === 'now') {
                    $open[$branchId] = [min($open[$branchId][0] ?? self::FOREVER, $row['first_at']), max($open[$branchId][1] ?? 0, $row['last_at'])];
                }
                if (isset($products[$row['variant_id'] ?? 0])) {
                    $dishes["{$branchId}|{$row['key']}"] ??= ['variant_id' => (int) $row['variant_id'], 'branch_id' => $branchId, 'now' => null, 'base' => null];
                    $dishes["{$branchId}|{$row['key']}"][$side] = max($dishes["{$branchId}|{$row['key']}"][$side] ?? 0, $row['last_at']);
                }
            }
        }
        $dishes = array_filter($dishes, fn (array $dish) => $dish['base'] !== null && isset($open[$dish['branch_id']]));
        if ($dishes === []) {
            return [];
        }

        $stops = self::stops($storeId, $now, array_keys($open));
        $pots = self::pots($storeId, $now, array_keys($open), array_values(array_unique($products)));

        $found = [];
        foreach ($dishes as $key => ['variant_id' => $variantId, 'branch_id' => $branchId, 'now' => $last, 'base' => $baseLast]) {
            [$first, $until] = $open[$branchId];
            $moments = [
                ...self::stopped($stops[$branchId] ?? [], $variantId, $products[$variantId], $until),
                ...self::ended($pots[$branchId] ?? [], $variantId, $products[$variantId]),
            ];
            usort($moments, fn (array $a, array $b) => $a['at'] <=> $b['at']);
            [$dayStart, $baseStart] = [$now->bounds($branchId)[0], $base->bounds($branchId)[0]];
            foreach ($moments as ['at' => $at, 'ran_out' => $ranOut]) {
                $whole = $last === null && $at <= $first;
                $after = $whole ? 0 : $baseStart + max(0, $at - $dayStart);
                if (($last ?? 0) <= $at && $until - max($at, $first) >= ($whole ? 0 : self::EARLY_SECONDS) && $baseLast > $after) {
                    $found[(string) $key] = ['at' => $whole ? null : $at, 'ran_out' => $ranOut, 'variant_id' => $variantId, 'base_after' => $after];
                    break;
                }
            }
        }

        return $found;
    }

    /**
     * @param  list<array{type: StopListSubject, ids: list<int>, from: int, to: int, ran_out: bool}>  $stops  of the branch
     * @return list<array{at: int, ran_out: bool}> the start of the time off sale that holds the moment $until, and why it began
     */
    private static function stopped(array $stops, int $variantId, int $productId, int $until): array
    {
        $times = array_values(array_filter($stops, fn (array $stop) => in_array($stop['type'] === StopListSubject::VARIANT ? $variantId : $productId, $stop['ids'], true)));
        usort($times, fn (array $a, array $b) => [$a['from'], $a['to']] <=> [$b['from'], $b['to']]);
        [$from, $to, $ranOut] = [null, null, true];
        foreach ($times as $time) {
            if ($to === null || $time['from'] > $to) {
                if ($to !== null && $from <= $until && $to >= $until) {
                    break;
                }
                [$from, $to, $ranOut] = [$time['from'], $time['to'], $time['ran_out']];
            }
            $to = max($to, $time['to']);
        }

        return $from !== null && $from <= $until && $to >= $until ? [['at' => $from, 'ran_out' => $ranOut]] : [];
    }

    /**
     * @param  list<array{product_id: int, variant_id: int|null, to: int, ran_out: bool}>  $pots  of the branch
     * @return list<array{at: int, ran_out: bool}> when the dish's last pot ended; none: it had none that day, or one never ended
     */
    private static function ended(array $pots, int $variantId, int $productId): array
    {
        $pots = array_filter($pots, fn (array $pot) => $pot['product_id'] === $productId && ($pot['variant_id'] === null || $pot['variant_id'] === $variantId));
        usort($pots, fn (array $a, array $b) => $a['to'] <=> $b['to']);
        $last = end($pots);

        return $last === false || $last['to'] === self::FOREVER ? [] : [['at' => $last['to'], 'ran_out' => $last['ran_out']]];
    }

    /**
     * @param  list<int>  $branchIds
     * @return array<int, list<array{type: StopListSubject, ids: list<int>, from: int, to: int, ran_out: bool}>> by branch
     */
    private static function stops(int $storeId, DaySales $day, array $branchIds): array
    {
        $stops = [];
        [$from, $to] = self::window($day, $branchIds);
        $rows = StopListPeriod::query()->where('store_id', $storeId)->whereIn('branch_id', $branchIds)
            ->whereIn('subject_type', [StopListSubject::PRODUCT->value, StopListSubject::VARIANT->value, StopListSubject::INGREDIENT->value])
            ->where('started_at', '<', $to)->where(fn ($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>', $from))
            ->orderBy('id')->get();
        foreach ($rows as $row) {
            $stops[(int) $row->branch_id][] = [
                'type' => $row->subject_type,
                'ids' => $row->subject_type === StopListSubject::INGREDIENT ? array_map('intval', $row->product_ids ?? []) : [(int) $row->subject_id],
                'from' => $row->started_at->getTimestamp(),
                'to' => $row->end()?->getTimestamp() ?? self::FOREVER,
                'ran_out' => $row->ran_out,
            ];
        }

        return $stops;
    }

    /**
     * The pots of "qozon bo'yicha" dishes (without a pot any other dish goes on from the plain stock).
     *
     * @param  list<int>  $branchIds
     * @param  list<int>  $productIds
     * @return array<int, list<array{product_id: int, variant_id: int|null, to: int, ran_out: bool}>> by branch
     */
    private static function pots(int $storeId, DaySales $day, array $branchIds, array $productIds): array
    {
        $pots = [];
        [$from, $to] = self::window($day, $branchIds);
        $rows = MenuBatch::query()->where('store_id', $storeId)->whereIn('branch_id', $branchIds)->whereIn('product_id', $productIds)
            ->whereHas('product', fn ($query) => $query->where('batch_tracked', true))
            ->where('started_at', '<', $to)->where(fn ($query) => $query->whereNull('closed_at')->orWhere('closed_at', '>', $from))
            ->orderBy('id')->get(['branch_id', 'product_id', 'product_variant_id', 'sold_out_at', 'closed_at']);
        foreach ($rows as $row) {
            $pots[(int) $row->branch_id][] = [
                'product_id' => (int) $row->product_id,
                'variant_id' => $row->product_variant_id !== null ? (int) $row->product_variant_id : null,
                'to' => ($row->sold_out_at ?? $row->closed_at)?->getTimestamp() ?? self::FOREVER,
                // Closed with food left in it: it did not run out
                'ran_out' => $row->sold_out_at !== null,
            ];
        }

        return $pots;
    }

    /**
     * @param  non-empty-list<int>  $branchIds
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} the day's bounds, the widest of the branches
     */
    private static function window(DaySales $day, array $branchIds): array
    {
        $bounds = array_map($day->bounds(...), $branchIds);

        return [CarbonImmutable::createFromTimestampUTC(min(array_column($bounds, 0))), CarbonImmutable::createFromTimestampUTC(max(array_column($bounds, 1)))];
    }
}
