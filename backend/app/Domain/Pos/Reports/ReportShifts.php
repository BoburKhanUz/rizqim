<?php

namespace App\Domain\Pos\Reports;

use App\Domain\Pos\Shifts\ShiftReport;
use App\Models\PosShift;
use Illuminate\Support\Collection;

/**
 * Wave H (docs/H_DESIGN.md 2): the shifts a day report, the hourly sales and the accounting export are built from,
 * and the one report of each: the Z report frozen at closing (pos_shifts.summary, one row read) or, while the shift
 * is open, its X report as of now (ShiftReport::build). Nothing is computed twice: every figure of a day is the sum
 * of these.
 *
 * Always filtered by the store explicitly: the scheduler and the queue workers run without a tenant binding (no store
 * scope, no row-level security).
 */
final class ReportShifts
{
    public function __construct(
        private readonly ShiftReport $reports,
    ) {}

    /**
     * The shifts of the branches whose business day is $businessDate, oldest first.
     *
     * @param  list<int>  $branchIds
     * @return Collection<int, PosShift>
     */
    public function forDay(int $storeId, array $branchIds, string $businessDate): Collection
    {
        return $this->between($storeId, $branchIds, $businessDate, $businessDate);
    }

    /**
     * The shifts of the branches whose business day is within [$from, $to] (YYYY-MM-DD, both included), by business
     * day, then oldest first. Index: pos_shifts (branch_id, business_date).
     *
     * @param  list<int>  $branchIds
     * @return Collection<int, PosShift>
     */
    public function between(int $storeId, array $branchIds, string $from, string $to): Collection
    {
        if ($branchIds === []) {
            return new Collection();
        }

        return PosShift::query()
            ->where('store_id', $storeId)
            ->whereIn('branch_id', $branchIds)
            ->whereBetween('business_date', [$from, $to])
            ->orderBy('business_date')
            ->orderBy('opened_at')
            ->orderBy('id')
            ->get()
            ->values();
    }

    /**
     * The shift's report: the frozen Z report of a closed shift, the X report as of now of an open one (and of a
     * closed shift kept without a summary). The shape is ShiftReport::REPORT; a Z report kept before a key existed
     * simply lacks it (readers take a missing key as zero).
     *
     * @return array<string, mixed>
     */
    public function report(PosShift $shift): array
    {
        $summary = $shift->summary;

        return !$shift->isOpen() && is_array($summary) && isset($summary['sales']) ? $summary : $this->reports->build($shift);
    }
}
