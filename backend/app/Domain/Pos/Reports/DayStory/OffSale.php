<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Enums\StopListSubject;
use App\Models\MenuBatch;
use App\Models\StopListPeriod;
use Carbon\CarbonImmutable;

/**
 * Which dishes went off sale on the day and stayed off until the branch's last sale: by the stop-list's history (the dish,
 * its variant, or an ingredient that closes it) or because its last pot ended ("Tugadi"). Only what the sales confirm: not one
 * was sold after that moment, and on the day it is compared with some were sold after the same hour, so the stop can be why
 * fewer were. With several branches: off in every one that sold it on either day.
 */
final class OffSale
{
    private const FOREVER = PHP_INT_MAX;

    /**
     * @param  array<int, int>  $products  product id by variant id
     * @return array<string, int|null> by DaySales::variantKey(): since when (the latest of the branches); null: the whole day
     */
    public static function find(int $storeId, DaySales $now, DaySales $base, array $products): array
    {
        /** @var array<string, array{variant_id: int, branches: array<int, array{now: int|null, base: int|null}>}> $dishes */
        $dishes = [];
        $open = [];
        foreach (['now' => $now, 'base' => $base] as $side => $day) {
            foreach ($day->rows as $row) {
                if ($side === 'now' && $row['quantity']->isPositive()) {
                    $open[$row['branch_id']] = [min($open[$row['branch_id']][0] ?? self::FOREVER, $row['first_at']), max($open[$row['branch_id']][1] ?? 0, $row['last_at'])];
                }
                if (!isset($products[$row['variant_id'] ?? 0]) || !$row['quantity']->isPositive()) {
                    continue;
                }
                $dishes[$row['key']] ??= ['variant_id' => (int) $row['variant_id'], 'branches' => []];
                $last = $dishes[$row['key']]['branches'][$row['branch_id']] ?? ['now' => null, 'base' => null];
                $last[$side] = max($last[$side] ?? 0, $row['last_at']);
                $dishes[$row['key']]['branches'][$row['branch_id']] = $last;
            }
        }
        if ($open === [] || $dishes === []) {
            return [];
        }

        $stops = self::stops($storeId, $now, array_keys($open));
        $pots = self::pots($storeId, $now, array_keys($open), array_values(array_unique($products)));

        $found = [];
        foreach ($dishes as $key => $dish) {
            $times = [];
            foreach ($dish['branches'] as $branchId => $last) {
                $times[] = isset($open[$branchId])
                    ? self::since($last, $open[$branchId], $now->bounds($branchId)[0], $base->bounds($branchId)[0], [
                        ...self::stopped($stops[$branchId] ?? [], $dish['variant_id'], $products[$dish['variant_id']], $open[$branchId][1]),
                        ...self::ended($pots[$branchId] ?? [], $dish['variant_id'], $products[$dish['variant_id']]),
                    ])
                    : false;
            }
            if (!in_array(false, $times, true)) {
                $known = array_filter($times, fn (int|null $at) => $at !== null);
                $found[(string) $key] = $known === [] ? null : max($known);
            }
        }

        return $found;
    }

    /**
     * The earliest of the moments the sales of the branch confirm; null: before its first sale; false: none.
     *
     * @param  array{now: int|null, base: int|null}  $last  when the dish was last sold on both days
     * @param  array{0: int, 1: int}  $open  the branch's first and last sale of the day
     * @param  list<int>  $moments
     */
    private static function since(array $last, array $open, int $dayStart, int $baseStart, array $moments): int|false|null
    {
        sort($moments);
        foreach ($moments as $at) {
            $explains = $last['base'] === null || $last['base'] - $baseStart > max(0, $at - $dayStart);
            if ($at < $open[1] && ($last['now'] ?? 0) <= $at && $explains) {
                return $last['now'] === null && $at <= $open[0] ? null : $at;
            }
        }

        return false;
    }

    /**
     * @param  list<array{type: StopListSubject, ids: list<int>, from: int, to: int}>  $stops  of the branch
     * @return list<int> the start of the time off sale that holds the moment $until
     */
    private static function stopped(array $stops, int $variantId, int $productId, int $until): array
    {
        $times = array_values(array_filter($stops, fn (array $stop) => in_array($stop['type'] === StopListSubject::VARIANT ? $variantId : $productId, $stop['ids'], true)));
        usort($times, fn (array $a, array $b) => [$a['from'], $a['to']] <=> [$b['from'], $b['to']]);
        [$from, $to] = [null, null];
        foreach ($times as $time) {
            if ($to === null || $time['from'] > $to) {
                if ($to !== null && $from <= $until && $to >= $until) {
                    break;
                }
                [$from, $to] = [$time['from'], $time['to']];
            }
            $to = max($to, $time['to']);
        }

        return $from !== null && $from <= $until && $to >= $until ? [$from] : [];
    }

    /**
     * @param  list<array{product_id: int, variant_id: int|null, to: int}>  $pots  of the branch
     * @return list<int> when the dish's last pot ended; none: it had none that day, or one never ended
     */
    private static function ended(array $pots, int $variantId, int $productId): array
    {
        $ends = array_column(array_filter($pots, fn (array $pot) => $pot['product_id'] === $productId && ($pot['variant_id'] === null || $pot['variant_id'] === $variantId)), 'to');

        return $ends === [] || max($ends) === self::FOREVER ? [] : [max($ends)];
    }

    /**
     * @param  list<int>  $branchIds
     * @return array<int, list<array{type: StopListSubject, ids: list<int>, from: int, to: int}>> by branch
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
            ];
        }

        return $stops;
    }

    /**
     * The pots of "qozon bo'yicha" dishes (without a pot any other dish goes on from the plain stock).
     *
     * @param  list<int>  $branchIds
     * @param  list<int>  $productIds
     * @return array<int, list<array{product_id: int, variant_id: int|null, to: int}>> by branch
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
