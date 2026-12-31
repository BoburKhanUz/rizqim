<?php

namespace App\Domain\Pos\Stock;

use App\Domain\Pos\Stock\Control\LowStock;
use App\Enums\IngredientKind;
use App\Enums\MenuUnit;
use App\Enums\Permission;
use App\Enums\StockMovementKind;
use App\Models\CashMovement;
use App\Models\Ingredient;
use App\Models\MenuBatch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockCount;
use App\Models\StockReceipt;
use App\Models\StockWriteoff;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Support\DayBounds;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * Wave A2 (ombor daftari, design 3 "Visibility" and 4): what the stock pages read: the balance of each raw ingredient
 * in a branch, the movements behind it, and the receipts. Quantities are the ledger's own (base unit, six decimals,
 * signed; the screens show three); money is so'm as decimal strings.
 *
 * THE rule of this class: a so'm figure (average, unit cost, amount, value, a receipt's total) is put into a row only
 * when `$money` is true, and `$money` comes from seesMoney(): the store's owner or a manager who holds costs.view or
 * costs.manage. For everyone else the keys are ABSENT (not null), so a cook with stock.view reads "guruch 12 kg" and
 * nothing that was paid.
 */
final class StockView
{
    /** Rows of one page of movements or receipts */
    public const PER_PAGE = 50;

    public const MAX_PER_PAGE = 200;

    /** The longest period of one movements or receipts query, in days (as the reports) */
    public const MAX_DAYS = 93;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly LowStock $low,
    ) {}

    /**
     * Whether the caller may be shown so'm figures: A1's rule, unchanged (owner decision 2, 23.12.2026).
     */
    public function seesMoney(?User $user): bool
    {
        return $user instanceof User
            && Permission::roleMaySeeCosts($user->role)
            && ($this->permissions->has($user, Permission::COSTS_VIEW) || $this->permissions->has($user, Permission::COSTS_MANAGE));
    }

    /**
     * Qoldiq: every raw ingredient that can be received (active, base unit chosen), and any other one the branch's
     * ledger already holds, by name. An ingredient that never moved has quantity 0 and `moved` false.
     *
     * A3: each row also says where its "kam qoldi" line is (`min_quantity`, null: none), whether the branch is at or
     * below it (`low`; an archived ingredient is never low) and for how many days what is held lasts at the last
     * week's use (`days_left`, a hint). Quantities only: shown to everybody who reads balances.
     *
     * @param  array{only?: ?string, search?: ?string, low?: ?bool}  $filter  only: negative | moved; low: the low ones only
     * @return array{balances: list<array<string, mixed>>, summary: array<string, mixed>, low_count: int}  low_count: how many of the listed ingredients are low, whatever the `low` filter
     */
    public function balances(int $storeId, int $branchId, bool $money, array $filter = []): array
    {
        $only = $filter['only'] ?? null;
        $search = trim((string) ($filter['search'] ?? ''));

        $rows = Ingredient::query()
            ->where('ingredients.store_id', $storeId)
            ->leftJoin('ingredient_stocks as stock', function ($join) use ($storeId, $branchId) {
                $join->on('stock.ingredient_id', '=', 'ingredients.id')
                    ->where('stock.store_id', $storeId)
                    ->where('stock.branch_id', $branchId);
            })
            ->leftJoin('stock_movements as last_move', 'last_move.id', '=', 'stock.last_movement_id')
            ->where(function ($query) {
                $query->whereNotNull('stock.ingredient_id')
                    ->orWhere(function ($query) {
                        $query->where('ingredients.kind', IngredientKind::RAW->value)
                            ->whereNull('ingredients.archived_at')
                            ->whereNotNull('ingredients.base_unit');
                    });
            })
            ->when($only === 'negative', fn ($query) => $query->where('stock.quantity', '<', 0))
            ->when($only === 'moved', fn ($query) => $query->whereNotNull('stock.ingredient_id'))
            ->when($search !== '', fn ($query) => $query->whereRaw('lower(ingredients.name) like ?', ['%' . mb_strtolower(addcslashes($search, '%_\\')) . '%']))
            ->orderBy('ingredients.name')
            ->orderBy('ingredients.id')
            ->toBase()
            ->get([
                'ingredients.id', 'ingredients.name', 'ingredients.base_unit', 'ingredients.archived_at',
                'stock.ingredient_id as stock_ingredient_id', 'stock.quantity', 'stock.avg_cost', 'stock.last_in_at',
                'last_move.posted_at as last_movement_at',
            ]);

        $lines = $this->low->of($storeId, $branchId);
        $onlyLow = ($filter['low'] ?? null) === true;

        $balances = [];
        $negative = 0;
        $low = 0;
        $total = BigDecimal::zero();
        $unpriced = 0;
        foreach ($rows as $row) {
            $quantity = self::quantity($row->quantity ?? '0');
            $isNegative = BigDecimal::of($quantity)->isNegative();
            $line = $lines[(int) $row->id] ?? ['min_quantity' => null, 'low' => false, 'days_left' => null];
            $isLow = $line['low'] && $row->archived_at === null;
            // How many are low, whatever the `low` filter: the page's "Faqat kam qolganlar (N)"
            $low += $isLow ? 1 : 0;
            if ($onlyLow && !$isLow) {
                continue;
            }
            $negative += $isNegative ? 1 : 0;

            $balance = [
                'ingredient_id' => (int) $row->id,
                'name' => (string) $row->name,
                'base_unit' => $row->base_unit === null ? null : (string) $row->base_unit,
                'archived' => $row->archived_at !== null,
                'quantity' => $quantity,
                'negative' => $isNegative,
                'moved' => $row->stock_ingredient_id !== null,
                'last_in_at' => self::time($row->last_in_at),
                'last_movement_at' => self::time($row->last_movement_at),
                'min_quantity' => $line['min_quantity'] === null ? null : self::quantity($line['min_quantity']),
                'low' => $isLow,
                'days_left' => $line['days_left'],
            ];
            if ($money) {
                $average = $row->avg_cost === null ? null : self::cost($row->avg_cost);
                // What is on the shelf is worth quantity x average; a minus is worth nothing (it is not there)
                $value = $average === null ? null : (string) BigDecimal::of($isNegative ? '0' : $quantity)->multipliedBy($average)->toScale(2, RoundingMode::HalfUp);
                $balance['avg_cost'] = $average;
                $balance['value'] = $value;
                if ($value !== null) {
                    $total = $total->plus($value);
                } elseif ($row->stock_ingredient_id !== null && !$isNegative && !BigDecimal::of($quantity)->isZero()) {
                    $unpriced++;
                }
            }
            $balances[] = $balance;
        }

        $summary = ['count' => count($balances), 'negative' => $negative];
        if ($money) {
            $summary['value'] = (string) $total->toScale(2, RoundingMode::HalfUp);
            // Ingredients on the shelf that no receipt has priced yet: the value above lacks them
            $summary['unpriced'] = $unpriced;
        }

        return ['balances' => $balances, 'summary' => $summary, 'low_count' => $low];
    }

    /**
     * Harakatlar: the ledger of a branch (or of one ingredient in it), newest first, a page at a time.
     *
     * @param  array{ingredient_id?: ?int, kind?: ?string, from?: ?string, to?: ?string, cursor?: ?int, per_page?: ?int}  $filter
     * @return array{movements: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function movements(int $storeId, int $branchId, bool $money, string $timezone, array $filter = []): array
    {
        $perPage = self::perPage($filter['per_page'] ?? null);
        $query = StockMovement::query()
            ->where('store_id', $storeId)
            ->where('branch_id', $branchId)
            // Wave V: nothing of the branch is newer than its newest row, so this takes no row away. It is there for
            // the planner: a branch that holds a large share of the ledger but has been quiet is read backwards along
            // the primary key (PostgreSQL takes its rows for evenly spread), through everything the other stores
            // wrote since. The bound, one entry of stock_movements_branch_history_index (store_id, branch_id, id),
            // starts that walk at the branch's own newest row. An empty branch: max is NULL, no row, as before.
            ->where('id', '<=', fn ($newest) => $newest->from('stock_movements')->selectRaw('max(id)')->where('store_id', $storeId)->where('branch_id', $branchId))
            ->when(($filter['ingredient_id'] ?? null) !== null, fn ($query) => $query->where('ingredient_id', (int) $filter['ingredient_id']))
            ->when(($filter['kind'] ?? null) !== null, fn ($query) => $query->where('kind', (string) $filter['kind']))
            ->when(($filter['cursor'] ?? null) !== null, fn ($query) => $query->where('id', '<', (int) $filter['cursor']));
        DayBounds::apply($query, 'posted_at', $filter['from'] ?? null, $filter['to'] ?? null, $timezone);

        /** @var Collection<int, StockMovement> $rows */
        $rows = $query->orderByDesc('id')->limit($perPage + 1)->get();
        $more = $rows->count() > $perPage;
        $rows = $rows->take($perPage)->values();

        $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', $rows->pluck('ingredient_id')->unique()->all())->get(['id', 'name', 'base_unit'])->keyBy('id');
        $authors = self::names($storeId, $rows->pluck('created_by'));
        $sources = $this->sources($storeId, $rows);

        $movements = [];
        foreach ($rows as $row) {
            $ingredient = $ingredients->get($row->ingredient_id);
            $source = $sources[$row->source_type . ':' . $row->source_id] ?? ['label' => null, 'uuid' => null];
            $kind = $row->kind;
            $movement = [
                'id' => (int) $row->id,
                'ingredient_id' => (int) $row->ingredient_id,
                'ingredient_name' => $ingredient instanceof Ingredient ? (string) $ingredient->name : null,
                'base_unit' => $ingredient instanceof Ingredient ? self::unit($ingredient->base_unit) : null,
                'kind' => $kind->value,
                'kind_label' => $kind->label(),
                'quantity' => self::quantity($row->quantity),
                'quantity_after' => self::quantity($row->quantity_after),
                'occurred_at' => self::time($row->occurred_at),
                'posted_at' => self::time($row->posted_at),
                'source_type' => (string) $row->source_type,
                'source_id' => (int) $row->source_id,
                'source_uuid' => $source['uuid'],
                'source_label' => $source['label'],
                'created_by_name' => $row->created_by === null ? null : ($authors[(int) $row->created_by] ?? null),
                'note' => $row->note,
            ];
            if ($money) {
                $movement['unit_cost'] = $row->unit_cost === null ? null : self::cost($row->unit_cost);
                $movement['amount'] = $row->amount === null ? null : self::money($row->amount);
                $movement['avg_cost_after'] = $row->avg_cost_after === null ? null : self::cost($row->avg_cost_after);
            }
            $movements[] = $movement;
        }

        $last = $rows->last();

        return ['movements' => $movements, 'next_cursor' => $more && $last instanceof StockMovement ? (string) $last->id : null];
    }

    /**
     * Kirimlar: the receipts of a branch, newest first, each with its lines.
     *
     * @param  array{from?: ?string, to?: ?string, cursor?: ?int, per_page?: ?int, voided?: ?bool}  $filter
     * @return array{receipts: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function receipts(int $storeId, int $branchId, bool $money, string $timezone, array $filter = []): array
    {
        $perPage = self::perPage($filter['per_page'] ?? null);
        $query = StockReceipt::query()
            ->where('store_id', $storeId)
            ->where('branch_id', $branchId)
            ->when(($filter['voided'] ?? null) === true, fn ($query) => $query->whereNotNull('voided_at'))
            ->when(($filter['voided'] ?? null) === false, fn ($query) => $query->whereNull('voided_at'))
            ->when(($filter['cursor'] ?? null) !== null, fn ($query) => $query->where('id', '<', (int) $filter['cursor']));
        DayBounds::apply($query, 'received_at', $filter['from'] ?? null, $filter['to'] ?? null, $timezone);

        /** @var Collection<int, StockReceipt> $rows */
        $rows = $query->orderByDesc('id')->limit($perPage + 1)->get();
        $more = $rows->count() > $perPage;
        $rows = $rows->take($perPage)->values();
        $last = $rows->last();

        return ['receipts' => $this->presentReceipts($storeId, $rows, $money), 'next_cursor' => $more && $last instanceof StockReceipt ? (string) $last->id : null];
    }

    /**
     * One receipt as the list shows it.
     *
     * @return array<string, mixed>
     */
    public function receipt(StockReceipt $receipt, bool $money): array
    {
        return $this->presentReceipts((int) $receipt->store_id, collect([$receipt]), $money)[0];
    }

    /**
     * @param  Collection<int, StockReceipt>  $receipts
     * @return list<array<string, mixed>>
     */
    private function presentReceipts(int $storeId, Collection $receipts, bool $money): array
    {
        if ($receipts->isEmpty()) {
            return [];
        }
        $ids = $receipts->pluck('id')->map(fn ($id) => (int) $id)->all();
        // The lines of a receipt are its `in` rows as they were entered (a void's reversal rows are negative)
        $lines = StockMovement::query()
            ->where('store_id', $storeId)
            ->where('source_type', StockMovement::SOURCE_RECEIPT)
            ->whereIn('source_id', $ids)
            ->where('kind', StockMovementKind::IN->value)
            ->where('quantity', '>', 0)
            ->orderBy('source_id')->orderBy('seq')->orderBy('id')
            ->get()
            ->groupBy('source_id');
        $ingredientIds = $lines->flatten(1)->pluck('ingredient_id')->unique()->all();
        $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', $ingredientIds)->get(['id', 'name', 'base_unit'])->keyBy('id');
        $names = self::names($storeId, $receipts->pluck('created_by')->merge($receipts->pluck('voided_by')));
        $expenses = CashMovement::where('store_id', $storeId)
            ->whereIn('id', $receipts->pluck('cash_movement_id')->filter()->unique()->all())
            ->get(['id', 'uuid', 'category'])->keyBy('id');

        $out = [];
        foreach ($receipts as $receipt) {
            $expense = $receipt->cash_movement_id === null ? null : $expenses->get($receipt->cash_movement_id);
            $row = [
                'uuid' => (string) $receipt->uuid,
                'branch_id' => (int) $receipt->branch_id,
                'received_at' => self::time($receipt->received_at),
                'note' => $receipt->note,
                'created_by_name' => $receipt->created_by === null ? null : ($names[(int) $receipt->created_by] ?? null),
                'cash_movement_uuid' => $expense instanceof CashMovement ? (string) $expense->uuid : null,
                'cash_movement_category' => $expense instanceof CashMovement ? (string) $expense->category : null,
                'voided_at' => self::time($receipt->voided_at),
                'voided_by_name' => $receipt->voided_by === null ? null : ($names[(int) $receipt->voided_by] ?? null),
                'void_reason' => $receipt->void_reason,
                // The head of the paper it was entered from (docs/STOCK_PHOTO.md); null: typed by hand
                'document_number' => $receipt->document_number,
                'document_date' => $receipt->document_date?->toDateString(),
                'supplier' => $receipt->supplier,
                'lines' => [],
            ];
            if ($money) {
                $row['total_amount'] = self::money($receipt->total_amount);
            }
            foreach ($lines->get($receipt->id, collect()) as $movement) {
                $ingredient = $ingredients->get($movement->ingredient_id);
                $line = [
                    'ingredient_id' => (int) $movement->ingredient_id,
                    'name' => $ingredient instanceof Ingredient ? (string) $ingredient->name : null,
                    'base_unit' => $ingredient instanceof Ingredient ? self::unit($ingredient->base_unit) : null,
                    'quantity' => self::quantity($movement->quantity),
                ];
                if ($money) {
                    $line['amount'] = $movement->amount === null ? null : self::money($movement->amount);
                    $line['unit_cost'] = $movement->unit_cost === null ? null : self::cost($movement->unit_cost);
                }
                $row['lines'][] = $line;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * What each row came from, in words and with the public id a page links to: "#E101 · Osh" (the order's uuid),
     * "Qozon: Osh" (the batch's uuid), "Kirim" (the receipt's uuid), "Sanoq" (the count's uuid), "Chiqit: Buzildi" (the
     * write-off's uuid). A small lookup per kind of source on the page at most.
     *
     * @param  Collection<int, StockMovement>  $rows
     * @return array<string, array{label: ?string, uuid: ?string}>  keyed "source_type:source_id"
     */
    private function sources(int $storeId, Collection $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $ids[(string) $row->source_type][(int) $row->source_id] = true;
        }
        $out = [];

        if (isset($ids[StockMovement::SOURCE_RECEIPT])) {
            foreach (StockReceipt::where('store_id', $storeId)->whereIn('id', array_keys($ids[StockMovement::SOURCE_RECEIPT]))->get(['id', 'uuid', 'voided_at']) as $receipt) {
                $out[StockMovement::SOURCE_RECEIPT . ':' . $receipt->id] = ['label' => $receipt->voided_at === null ? 'Kirim' : 'Kirim (bekor qilingan)', 'uuid' => (string) $receipt->uuid];
            }
        }

        if (isset($ids[StockMovement::SOURCE_COUNT])) {
            foreach (StockCount::where('store_id', $storeId)->whereIn('id', array_keys($ids[StockMovement::SOURCE_COUNT]))->get(['id', 'uuid']) as $count) {
                $out[StockMovement::SOURCE_COUNT . ':' . $count->id] = ['label' => 'Sanoq', 'uuid' => (string) $count->uuid];
            }
        }

        if (isset($ids[StockMovement::SOURCE_WRITEOFF])) {
            foreach (StockWriteoff::where('store_id', $storeId)->whereIn('id', array_keys($ids[StockMovement::SOURCE_WRITEOFF]))->get(['id', 'uuid', 'reason', 'voided_at']) as $writeoff) {
                $out[StockMovement::SOURCE_WRITEOFF . ':' . $writeoff->id] = [
                    'label' => 'Hisobdan chiqarildi: ' . $writeoff->reason->label() . ($writeoff->voided_at === null ? '' : ' (bekor qilingan)'),
                    'uuid' => (string) $writeoff->uuid,
                ];
            }
        }

        if (isset($ids[StockMovement::SOURCE_ORDER_ITEM])) {
            $items = OrderItem::withTrashed()->whereIn('id', array_keys($ids[StockMovement::SOURCE_ORDER_ITEM]))->get(['id', 'order_id', 'product_name']);
            // The store filter is here: an order item has no store of its own
            $orders = Order::withTrashed()->where('store_id', $storeId)->whereIn('id', $items->pluck('order_id')->unique()->all())->get(['id', 'uuid', 'short_code'])->keyBy('id');
            foreach ($items as $item) {
                $order = $orders->get($item->order_id);
                if ($order instanceof Order) {
                    $code = $order->short_code === null || $order->short_code === '' ? null : '#' . $order->short_code;
                    $out[StockMovement::SOURCE_ORDER_ITEM . ':' . $item->id] = [
                        'label' => implode(' · ', array_filter([$code, $item->product_name], fn ($part) => $part !== null && $part !== '')) ?: null,
                        'uuid' => (string) $order->uuid,
                    ];
                }
            }
        }

        if (isset($ids[StockMovement::SOURCE_MENU_BATCH])) {
            $batches = MenuBatch::where('store_id', $storeId)->whereIn('id', array_keys($ids[StockMovement::SOURCE_MENU_BATCH]))->get(['id', 'uuid', 'product_id']);
            $products = Product::withTrashed()->where('store_id', $storeId)->whereIn('id', $batches->pluck('product_id')->unique()->all())->pluck('name', 'id');
            foreach ($batches as $batch) {
                $name = $products[$batch->product_id] ?? null;
                $out[StockMovement::SOURCE_MENU_BATCH . ':' . $batch->id] = ['label' => $name === null ? 'Qozon' : "Qozon: {$name}", 'uuid' => (string) $batch->uuid];
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return array<int, string>
     */
    public static function names(int $storeId, Collection $ids): array
    {
        $ids = $ids->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return User::whereIn('id', $ids)->where('store_id', $storeId)->pluck('name', 'id')->map(fn ($name) => (string) $name)->all();
    }

    public static function perPage(mixed $value): int
    {
        return $value === null ? self::PER_PAGE : max(1, min(self::MAX_PER_PAGE, (int) $value));
    }

    /** A ledger quantity: base unit, six decimals. */
    public static function quantity(mixed $value): string
    {
        return (string) BigDecimal::of((string) $value)->toScale(6, RoundingMode::HalfUp);
    }

    /** So'm per base unit: four decimals. */
    public static function cost(mixed $value): string
    {
        return (string) BigDecimal::of((string) $value)->toScale(4, RoundingMode::HalfUp);
    }

    /** So'm: two decimals. */
    public static function money(mixed $value): string
    {
        return (string) BigDecimal::of((string) $value)->toScale(2, RoundingMode::HalfUp);
    }

    public static function unit(mixed $unit): ?string
    {
        return $unit instanceof MenuUnit ? $unit->value : ($unit === null ? null : (string) $unit);
    }

    public static function time(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return ($value instanceof \DateTimeInterface ? \Carbon\CarbonImmutable::instance($value) : \Carbon\CarbonImmutable::parse((string) $value, 'UTC'))->utc()->toJSON();
    }
}
