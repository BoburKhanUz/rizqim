<?php

namespace App\Domain\Pos\Stock;

use App\Domain\Pos\Shifts\CashMovementType;
use App\Enums\StockMovementKind;
use App\Models\CashMovement;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\User;
use App\Support\DayBounds;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Wave A2 (design 3 "From a bozorlik expense"): the cash a cashier took from the drawer for shopping
 * (cash_movements, type `purchase`) as the stock-in page lists it: what was bought with it has to be entered as a
 * receipt, and the expense shows how much of it already was. `supplies` (napkins, soap) is not food and is left out.
 * The cash movement itself is only read: a receipt never changes it.
 */
final class PurchaseExpenses
{
    /** Purchase categories that become stock (CashMovementType::PURCHASE without `supplies`) */
    public const CATEGORIES = ['bazaar', 'meat', 'bread', 'other'];

    /** Categories whose expense preselects the ingredient last received under such an expense */
    public const HINTED = ['meat', 'bread'];

    public const MAX_ROWS = 300;

    /**
     * The branch's shopping expenses of the period: those nothing was received for first, then the newest first.
     * `amount`, `received_amount` and `remaining_amount` only with `$money`.
     *
     * @return list<array<string, mixed>>
     */
    public function list(int $storeId, int $branchId, ?string $from, ?string $to, string $timezone, bool $money): array
    {
        $query = CashMovement::query()
            ->where('store_id', $storeId)
            ->where('branch_id', $branchId)
            ->where('type', CashMovementType::PURCHASE->value)
            ->whereIn('category', self::CATEGORIES);
        DayBounds::apply($query, 'created_at', $from, $to, $timezone);
        $expenses = $query->orderByDesc('created_at')->orderByDesc('id')->limit(self::MAX_ROWS)->get(['id', 'uuid', 'category', 'amount', 'note', 'user_id', 'created_at']);
        if ($expenses->isEmpty()) {
            return [];
        }

        $received = $this->received($storeId, $expenses->pluck('id')->map(fn ($id) => (int) $id)->all());
        $names = User::whereIn('id', $expenses->pluck('user_id')->filter()->unique()->all())->where('store_id', $storeId)->pluck('name', 'id');
        $hints = $this->hints($storeId, $branchId, $expenses->pluck('category')->unique()->all());

        $rows = [];
        foreach ($expenses as $expense) {
            $mine = $received[(int) $expense->id] ?? ['count' => 0, 'amount' => BigDecimal::zero()];
            $row = [
                'uuid' => (string) $expense->uuid,
                'category' => (string) $expense->category,
                'note' => $expense->note,
                'created_at' => $expense->created_at?->utc()->toJSON(),
                'user_name' => $expense->user_id === null ? null : (isset($names[$expense->user_id]) ? (string) $names[$expense->user_id] : null),
                'receipts' => $mine['count'],
                'received' => $mine['count'] > 0,
                'suggested_ingredient_id' => $hints[(string) $expense->category] ?? null,
            ];
            if ($money) {
                $amount = BigDecimal::of((string) $expense->amount);
                $row['amount'] = (string) $amount->toScale(2, RoundingMode::HalfUp);
                $row['received_amount'] = (string) $mine['amount']->toScale(2, RoundingMode::HalfUp);
                // May be negative: part of the shopping was paid from somebody's pocket. Shown, never refused
                $row['remaining_amount'] = (string) $amount->minus($mine['amount'])->toScale(2, RoundingMode::HalfUp);
            }
            $rows[] = $row;
        }

        // Stable: PHP's sort keeps the newest-first order inside each half
        usort($rows, fn (array $a, array $b) => (int) $a['received'] <=> (int) $b['received']);

        return $rows;
    }

    /**
     * The expense a receipt may be entered from: the store's, of this branch, a shopping category. Null otherwise.
     */
    public function find(int $storeId, int $branchId, string $uuid): ?CashMovement
    {
        return CashMovement::query()
            ->where('store_id', $storeId)
            ->where('branch_id', $branchId)
            ->where('uuid', $uuid)
            ->where('type', CashMovementType::PURCHASE->value)
            ->whereIn('category', self::CATEGORIES)
            ->first();
    }

    /**
     * Per expense: its live (not voided) receipts and their sum.
     *
     * @param  list<int>  $expenseIds
     * @return array<int, array{count: int, amount: BigDecimal}>
     */
    private function received(int $storeId, array $expenseIds): array
    {
        $out = [];
        $receipts = StockReceipt::query()
            ->where('store_id', $storeId)
            ->whereIn('cash_movement_id', $expenseIds)
            ->whereNull('voided_at')
            ->get(['cash_movement_id', 'total_amount']);
        foreach ($receipts as $receipt) {
            $id = (int) $receipt->cash_movement_id;
            $out[$id] ??= ['count' => 0, 'amount' => BigDecimal::zero()];
            $out[$id]['count']++;
            $out[$id]['amount'] = $out[$id]['amount']->plus((string) $receipt->total_amount);
        }

        return $out;
    }

    /**
     * meat → the ingredient last received in this branch under a meat expense; bread likewise.
     *
     * @param  list<string>  $categories
     * @return array<string, int>
     */
    private function hints(int $storeId, int $branchId, array $categories): array
    {
        $hints = [];
        foreach (array_intersect(self::HINTED, $categories) as $category) {
            $receipt = StockReceipt::query()
                ->where('stock_receipts.store_id', $storeId)
                ->where('stock_receipts.branch_id', $branchId)
                ->whereNull('stock_receipts.voided_at')
                ->join('cash_movements', 'cash_movements.id', '=', 'stock_receipts.cash_movement_id')
                ->where('cash_movements.store_id', $storeId)
                ->where('cash_movements.category', $category)
                ->orderByDesc('stock_receipts.id')
                ->first(['stock_receipts.id']);
            if ($receipt === null) {
                continue;
            }
            $line = StockMovement::query()
                ->where('store_id', $storeId)
                ->where('source_type', StockMovement::SOURCE_RECEIPT)
                ->where('source_id', $receipt->id)
                ->where('kind', StockMovementKind::IN->value)
                ->where('quantity', '>', 0)
                ->orderBy('seq')
                ->first(['ingredient_id']);
            if ($line !== null) {
                $hints[$category] = (int) $line->ingredient_id;
            }
        }

        return $hints;
    }
}
