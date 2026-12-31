<?php

namespace App\Domain\Pos\Costing\Reports;

use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Reports\DayReportText;
use App\Domain\Pos\Reports\DayStory\DayStory;
use App\Domain\Pos\Reports\DayStory\DayStoryText;
use App\Domain\Pos\Reports\DayStory\StoryMode;
use App\Models\Branch;
use App\Models\Store;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Wave A1 (tannarx kartasi, design 3.3, owner's decision 3): the profit message of the nightly Telegram report — the
 * recorded profit of one business day after its discounts ("Taxminiy" and of which part of the sales, when not every dish
 * has a cost), why it is more or less than on the same weekday before (DayStory) and its food cost %, from ProfitReport
 * (basis `recorded`: what each line cost when it was sold).
 *
 * Sent only when the owner switched it on (owner_report_settings.include_profit, off by default) and only in private
 * (OwnerDailyReports::profitRecipients): to the owners and, by the owner's decision of 23.12.2026, to the managers
 * who hold costs.view or costs.manage — a manager tied to a branch gets that branch's figures alone. Never to the
 * store's group, never to a floor role. Built by the worker of the
 * `reports` queue, like the report itself: nothing on the till's path calls this.
 *
 * Says nothing (null) for a store without recipes or a day without sales. With a coverage under
 * config('reports.daily.profit_min_coverage_percent') it gives NO profit figure: a profit of a small part of the
 * day's sales would be read as the day's profit; it says that the coverage is low instead.
 */
final class DailyProfitNote
{
    public function __construct(
        private readonly ProfitReport $profit,
        private readonly CostBooks $books,
        private readonly CostSweeper $sweeper,
    ) {}

    /**
     * Costs the store's sold lines that have no cost row yet (the sweeper runs every five minutes; the day's last
     * sales may still wait). Its own short statements, idempotent; a failure only lowers the coverage shown.
     */
    public function sweep(Store $store): void
    {
        try {
            $this->sweeper->sweep((int) $store->id);
        } catch (Throwable $e) {
            Log::warning('Cost sweep before the daily profit note failed', ['store_id' => (int) $store->id, 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    /**
     * The figures of the day for the branches the report is about (the whole store: the online orders without a
     * branch too), or null when the store has no recipe.
     *
     * @param  list<Branch>  $branches
     * @return array{revenue: string, costed_revenue: string, uncosted_revenue: string, cost: string, profit: string, food_cost_percent: string|null, margin_percent: string|null, coverage_percent: string|null, profit_after_discount: string, refunded: string}|null `refunded`: given back on the day, and not taken off the profit
     */
    public function figures(Store $store, array $branches, bool $wholeStore, string $businessDate): ?array
    {
        if (!$this->books->storeHasRecipes((int) $store->id)) {
            return null;
        }

        $sums = ['revenue' => Money::zero(), 'costed_revenue' => Money::zero(), 'cost' => Money::zero()];
        $left = $refunded = Money::zero();
        foreach ($wholeStore ? [null] : $branches as $branch) {
            $report = $this->profit->build($store, $branch, $businessDate, $businessDate, ProfitGroupBy::DAY);
            foreach ($sums as $key => $sum) {
                $sums[$key] = $sum->plus($report['totals'][$key]);
            }
            $left = $left->plus($report['totals']['profit_after_discount']);
            $refunded = $refunded->plus($report['refunds']['amount']);
        }

        return ProfitReport::figures($sums) + ['profit_after_discount' => $left->toString(), 'refunded' => $refunded->toString()];
    }

    /**
     * The message, or null when there is nothing to say (no recipes, no sales). $named: the one branch the message
     * is about (a manager tied to it), put after the store's name. $story: the same day explained (DayStory::SHAPE), told
     * when it is about profit.
     *
     * @param  list<Branch>  $branches
     * @param  array<string, mixed>|null  $story
     */
    public function text(Store $store, array $branches, bool $wholeStore, string $businessDate, ?Branch $named = null, ?array $story = null): ?string
    {
        $figures = $this->figures($store, $branches, $wholeStore, $businessDate);
        if ($figures === null || $figures['coverage_percent'] === null) {
            return null;
        }

        $lines = [
            'Foyda — ' . CarbonImmutable::parse($businessDate, 'UTC')->format('d.m.Y'),
            (string) $store->name . ($named !== null ? ' — ' . mb_substr((string) $named->name, 0, 60) : ''),
        ];
        if (!DayStory::covered($figures['coverage_percent'])) {
            $lines[] = "Foyda ko'rsatilmadi: qamrov past — tushumning atigi " . self::percent($figures['coverage_percent']) . " qismida tannarx ma'lum.";
            $lines[] = "Qolgan sotuvlar retseptsiz yoki masalliq narxi kiritilmagan. Retsept va narxlarni to'ldiring — shunda kunlik foyda ko'rinadi.";

            return implode("\n", $lines);
        }

        // A profit of a part of the sales is an estimate, and says of which part
        $part = DayStory::notAll($figures['coverage_percent'], Money::of($figures['uncosted_revenue'])->isZero());
        $lines[] = ($part !== null ? 'Taxminiy foyda: ' : 'Foyda: ') . DayReportText::som($figures['profit_after_discount']);
        if ($part !== null) {
            $lines[] = "Tannarxi kiritilgan taomlar bo'yicha: sotuvning " . self::percent($part) . '. Qolgan ' . DayReportText::som($figures['uncosted_revenue']) . "lik sotuv foydaga qo'shilmagan.";
        }
        if (Money::of($figures['refunded'])->isPositive()) {
            $lines[] = 'Qaytarilgan pul ayirilmagan: ' . DayReportText::som($figures['refunded']);
        }
        $explained = $story !== null && $story['mode'] === StoryMode::PROFIT->value ? $story : null;
        $compared = DayStoryText::comparison($explained);
        if ($compared !== null) {
            $why = DayStoryText::reasons($explained);
            array_push($lines, $compared, '', ...$why);
            if ($why !== []) {
                $lines[] = '';
            }
        }
        $lines[] = 'Tannarx ulushi ' . self::percent($figures['food_cost_percent']);
        $lines[] = "Taomlar tannarxi va chegirma ayirilgan. Ish haqi, ijara va boshqa xarajatlar hisobga olinmagan.";

        return implode("\n", $lines);
    }

    /** "36.4" as "36,4 %", "82.0" as "82 %"; no base: "—". */
    private static function percent(?string $percent): string
    {
        if ($percent === null) {
            return '—';
        }

        return str_replace('.', ',', str_ends_with($percent, '.0') ? substr($percent, 0, -2) : $percent) . ' %';
    }
}
