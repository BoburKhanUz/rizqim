<?php

namespace App\Domain\Pos\Stock\Control;

use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Setup\PosSettings;
use App\Enums\MenuUnit;
use App\Models\Branch;
use App\Models\Store;
use App\Support\StoreTimezone;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Wave A3 (nazorat, design D8 and 3.7): the stock message of the nightly Telegram report. Per branch of the report:
 * the ingredients at or below their threshold (LowStock::low, the most urgent first, at most MAX_LINES then "va yana
 * N ta"), how many counts wait for approval, and how many write-offs the business day had.
 *
 * NO MONEY, for anybody: quantities and counts of documents only — never a price, a unit cost, an amount or a so'm.
 * That is why it may go wherever the report goes (OwnerDailyReports::chats), the store's group included, and why
 * switching it on or off needs no costs permission. Keep it so: whoever adds a line here adds no figure in so'm.
 *
 * NO HELD QUANTITY IN A GROUP (security review S1): the floor reads the store's group, and a count is blind — the
 * counter must not be told what the books hold. With `$quantities` false (every chat that is not an owner's private
 * one) a low ingredient is its name and its threshold only: no quantity, no "minusda", and the list by name, not by
 * urgency. The owners' private chats get the quantities.
 *
 * Sent only when the owner left it on (owner_report_settings.include_low_stock, on by default), after a report that
 * was sent, and only when there is something to say (null otherwise). Built by the worker of the `reports` queue,
 * like the report itself: nothing on the till's path calls this. The balances are those of the moment the report is
 * built ("hisobot vaqtidagi holat"): stock leaves at payment plus the sweeper's minutes, an offline till's later.
 */
final class StockNote
{
    /** At most this many low ingredients are listed per branch */
    public const MAX_LINES = 15;

    /** Telegram takes 4096 characters: the blocks of further branches are left out and counted */
    public const MAX_LENGTH = 3500;

    public function __construct(
        private readonly LowStock $low,
        private readonly StockCounts $counts,
        private readonly StockWriteoffs $writeoffs,
    ) {}

    /**
     * Whether one of the branches has a threshold at all: only then do the balances matter, and the day's last sales
     * are worth deducting before they are read.
     *
     * @param  list<Branch>  $branches
     */
    public function watches(Store $store, array $branches): bool
    {
        $ids = array_map(fn (Branch $branch) => (int) $branch->id, $branches);

        return $ids !== [] && DB::table('stock_thresholds')->where('store_id', $store->id)->whereIn('branch_id', $ids)->exists();
    }

    /**
     * The message for the branches the report is about, or null when none of them has anything to say.
     *
     * @param  list<Branch>  $branches  the store's branches
     * @param  string  $businessDate  YYYY-MM-DD: the day the report is about (its write-offs are counted)
     * @param  bool  $quantities  false for a chat the floor may read (a group): names and thresholds only
     */
    public function text(Store $store, array $branches, string $businessDate, bool $quantities = true): ?string
    {
        $zone = StoreTimezone::of($store);
        $today = CarbonImmutable::now($zone)->toDateString() === $businessDate;
        $day = $today ? 'Bugun' : CarbonImmutable::parse($businessDate, 'UTC')->format('d.m.Y') . ' kuni';

        $blocks = [];
        $left = 0;
        $length = 0;
        foreach ($branches as $branch) {
            if ((int) $branch->store_id !== (int) $store->id) {
                continue;
            }
            $block = $this->block($store, $branch, $businessDate, $zone, $day, $quantities);
            if ($block === null) {
                continue;
            }
            if ($blocks !== [] && $length + mb_strlen($block) > self::MAX_LENGTH) {
                $left++;

                continue;
            }
            $blocks[] = $block;
            $length += mb_strlen($block) + 2;
        }
        if ($blocks === []) {
            return null;
        }
        if ($left > 0) {
            $blocks[] = "… va yana {$left} ta filial: to'liq ro'yxat panelda, «Ombor» bo'limida.";
        }

        return implode("\n\n", $blocks);
    }

    /** One branch's lines under its heading, or null when it has nothing to say. */
    private function block(Store $store, Branch $branch, string $businessDate, string $zone, string $day, bool $quantities): ?string
    {
        $storeId = (int) $store->id;
        $branchId = (int) $branch->id;
        $low = $this->low->low($storeId, $branchId);
        $awaiting = $this->counts->awaiting($storeId, $branchId);
        [$from, $to] = DayReport::dayBounds($businessDate, $zone, PosSettings::timeOf($branch->business_day_starts_at));
        $written = $this->writeoffs->written($storeId, $branchId, $from, $to);
        if ($low === [] && $awaiting === 0 && $written === 0) {
            return null;
        }

        $lines = ['📦 Ombor — ' . mb_substr((string) $branch->name, 0, 60)];
        if ($low !== []) {
            if (!$quantities) {
                // Not even the order tells how much is held
                usort($low, fn (array $a, array $b) => strcmp(mb_strtolower($a['name']), mb_strtolower($b['name'])) ?: ($a['ingredient_id'] <=> $b['ingredient_id']));
            }
            $lines[] = $quantities ? 'Kam qoldi (hisobot vaqtidagi holat):' : 'Kam qoldi:';
            foreach (array_slice($low, 0, self::MAX_LINES) as $row) {
                $unit = MenuUnit::tryFrom((string) $row['unit'])?->label() ?? '';
                $threshold = ' (chegara ' . self::quantity($row['min_quantity'], $unit) . ')';
                $lines[] = '• ' . mb_substr($row['name'], 0, 40) . ($quantities
                    ? ': ' . self::quantity($row['quantity'], $unit) . $threshold . ($row['negative'] ? ' — minusda' : '')
                    : $threshold);
            }
            if (count($low) > self::MAX_LINES) {
                $lines[] = '… va yana ' . (count($low) - self::MAX_LINES) . ' ta';
            }
        }
        if ($awaiting > 0) {
            $lines[] = "Tasdiq kutayotgan sanoq: {$awaiting} ta";
        }
        if ($written > 0) {
            $lines[] = "{$day} hisobdan chiqarildi: {$written} ta yozuv";
        }

        return implode("\n", $lines);
    }

    /** "3.500000" kg as "3,5 kg", "-1.200000" l as "−1,2 l", "12.000000" as "12 dona": at most 3 decimals. */
    private static function quantity(string $quantity, string $unit): string
    {
        $value = BigDecimal::of($quantity)->toScale(3, \Brick\Math\RoundingMode::HalfUp)->strippedOfTrailingZeros();
        $text = str_replace('.', ',', (string) $value->abs());

        return ($value->isNegative() ? '−' : '') . $text . ($unit !== '' ? ' ' . $unit : '');
    }
}
