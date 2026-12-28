<?php

namespace App\Domain\Pos\Stock;

use App\Enums\StockMovementKind;
use App\Models\StockMovement;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * A2 (ombor daftari): one ledger row to be written by StockLedger::post(): one ingredient of one branch, one event.
 * The balance and the average after it are the ledger's to compute, not the caller's.
 *
 * `quantity` is SIGNED and in the ingredient's base unit (at most 6 decimals): in and return > 0, sale, batch_open
 * and waste < 0, a reversal the opposite of its kind; adjust either sign. The named constructors take POSITIVE
 * quantities and put the sign themselves (adjust() takes the signed difference).
 */
final class StockPosting
{
    /** numeric(16,6) */
    private const MAX_QUANTITY = '9999999999.999999';

    /**
     * @param  string  $quantity  signed, base unit
     * @param  string|null  $unitCost  so'm per base unit (4 decimals). For an `in` WITHOUT an amount: the journal
     *                                 price to adopt as the average when the branch has none yet
     * @param  string|null  $amount  signed money, `in` rows only
     * @param  string|null  $sourceQuantity  menu_batches.quantity_produced this posting brings the ledger up to
     * @param  string|null  $fallbackAverage  for the reversal of a priced stock-in line: the journal price the
     *                                        average goes back to when the formula cannot apply and no earlier
     *                                        average exists (AverageCost::voidIn). Not stored as such
     */
    public function __construct(
        public readonly int $branchId,
        public readonly int $ingredientId,
        public readonly StockMovementKind $kind,
        public readonly string $quantity,
        public readonly string $sourceType,
        public readonly int $sourceId,
        public readonly CarbonInterface $occurredAt,
        public readonly ?string $unitCost = null,
        public readonly ?string $amount = null,
        public readonly int $seq = 0,
        public readonly ?string $sourceQuantity = null,
        public readonly ?int $createdBy = null,
        public readonly ?string $note = null,
        public readonly ?string $fallbackAverage = null,
    ) {
        $moved = BigDecimal::of($quantity);
        if ($moved->isZero() || $moved->getScale() > AverageCost::QUANTITY_SCALE || $moved->abs()->isGreaterThan(self::MAX_QUANTITY)) {
            throw new InvalidArgumentException("A stock posting needs a quantity other than zero, with at most 6 decimals: {$quantity}");
        }
        if ($amount !== null && $kind !== StockMovementKind::IN) {
            throw new InvalidArgumentException('Only a stock-in row carries an amount.');
        }
        if ($amount !== null && BigDecimal::of($amount)->getScale() > 2) {
            throw new InvalidArgumentException("An amount has at most 2 decimals: {$amount}");
        }
        if ($amount !== null && BigDecimal::of($amount)->isNegative() !== $moved->isNegative() && !BigDecimal::of($amount)->isZero()) {
            throw new InvalidArgumentException('The amount of a stock-in row has the sign of its quantity.');
        }
        if (!in_array($sourceType, StockMovement::SOURCES, true)) {
            throw new InvalidArgumentException("Unknown stock source: {$sourceType}");
        }
    }

    /**
     * A stock-in line of a receipt: $quantity (> 0) bought for $amount (null: an opening balance or a gift, nothing
     * was paid). `$seq`: the line's place in the receipt (the same ingredient may be on two lines).
     * `$fallbackPrice`: for a line without an amount, the journal price the branch's average starts at when it has none.
     */
    public static function in(int $branchId, int $ingredientId, string $quantity, ?string $amount, int $receiptId, CarbonInterface $at, int $seq = 0, ?int $createdBy = null, ?string $note = null, ?string $fallbackPrice = null): self
    {
        return new self(
            $branchId, $ingredientId, StockMovementKind::IN, self::positive($quantity), StockMovement::SOURCE_RECEIPT, $receiptId, $at,
            $amount === null ? $fallbackPrice : AverageCost::unitPrice($amount, $quantity), $amount, $seq, null, $createdBy, $note,
        );
    }

    /**
     * The reversal of a posted stock-in row (its receipt is voided): -quantity, -amount, the same unit cost.
     * `$seq` must differ from every row the receipt already has for that ingredient (the unique key): number the
     * reversal rows after the receipt's highest seq. `$fallbackAverage`: see the constructor (the ingredient's
     * journal price after the void put it back).
     *
     * A3 money review S2: the reversal HAPPENED when the row it reverses did (occurred_at is that row's), so the two
     * net out in every reading by event time (a stock count's "what moved after the count", the variance of a
     * period) whenever the void is typed. When it was voided is the row's posted_at (StockLedger::post) and the
     * receipt's voided_at.
     */
    public static function voidIn(StockMovement $in, int $seq, ?int $createdBy = null, ?string $note = null, ?string $fallbackAverage = null): self
    {
        if ($in->kind !== StockMovementKind::IN || !BigDecimal::of($in->quantity)->isPositive()) {
            throw new InvalidArgumentException('Only a stock-in row can be voided.');
        }

        return new self(
            $in->branch_id, $in->ingredient_id, StockMovementKind::IN, BigDecimal::of($in->quantity)->negated()->__toString(),
            StockMovement::SOURCE_RECEIPT, $in->source_id, $in->occurred_at,
            $in->amount === null ? null : $in->unit_cost, $in->amount === null ? null : BigDecimal::of($in->amount)->negated()->__toString(),
            $seq, null, $createdBy, $note, $in->amount === null ? null : $fallbackAverage,
        );
    }

    /** What a sold line took of one ingredient ($quantity > 0), at the price its cost row used ($unitCost; null: none). */
    public static function sale(int $branchId, int $ingredientId, string $quantity, int $orderItemId, CarbonInterface $soldAt, ?string $unitCost = null): self
    {
        return new self($branchId, $ingredientId, StockMovementKind::SALE, '-' . self::positive($quantity), StockMovement::SOURCE_ORDER_ITEM, $orderItemId, $soldAt, $unitCost);
    }

    /**
     * What a qozon took of one ingredient ($quantity > 0) when it was opened (seq 0) or topped up (seq 1, 2, ...).
     * `$sourceQuantity`: the batch's quantity_produced after this posting.
     */
    public static function batchOpen(int $branchId, int $ingredientId, string $quantity, int $batchId, CarbonInterface $startedAt, int $seq, string $sourceQuantity, ?string $unitCost = null): self
    {
        return new self($branchId, $ingredientId, StockMovementKind::BATCH_OPEN, '-' . self::positive($quantity), StockMovement::SOURCE_MENU_BATCH, $batchId, $startedAt, $unitCost, null, $seq, $sourceQuantity);
    }

    /**
     * A posted line voided before it reached the kitchen: the exact negation of one of its `sale` rows, with that
     * row's unit cost. `$occurredAt`: when the line was voided (default: now).
     */
    public static function returned(StockMovement $sale, ?CarbonInterface $occurredAt = null): self
    {
        if ($sale->kind !== StockMovementKind::SALE || !BigDecimal::of($sale->quantity)->isNegative()) {
            throw new InvalidArgumentException('Only a sale row can be returned.');
        }

        return new self(
            $sale->branch_id, $sale->ingredient_id, StockMovementKind::RETURN, BigDecimal::of($sale->quantity)->negated()->__toString(),
            StockMovement::SOURCE_ORDER_ITEM, $sale->source_id, $occurredAt ?? now(), $sale->unit_cost, null, $sale->seq,
        );
    }

    /**
     * A3: what a posted stock count corrects of one ingredient: $difference = counted - expected, of either sign
     * (never zero: a line that matches writes no row). `$countedAt`: the instant the count refers to (the row's
     * occurred_at). `$unitCost`: the branch's average, else the journal price, else null; where the branch has no
     * average and stock is added, the balance adopts it (AverageCost::apply).
     */
    public static function adjust(int $branchId, int $ingredientId, string $difference, int $countId, CarbonInterface $countedAt, ?string $unitCost = null, ?int $createdBy = null): self
    {
        return new self($branchId, $ingredientId, StockMovementKind::ADJUST, BigDecimal::of($difference)->__toString(), StockMovement::SOURCE_COUNT, $countId, $countedAt, $unitCost, null, 0, null, $createdBy);
    }

    /**
     * A3: a line of a manual write-off: $quantity (> 0) of an ingredient leaves the store room. `$seq`: the line's
     * place in the write-off. `$unitCost`: what it was worth per base unit (the average, else the journal price).
     */
    public static function waste(int $branchId, int $ingredientId, string $quantity, int $writeoffId, CarbonInterface $at, int $seq = 0, ?string $unitCost = null, ?int $createdBy = null, ?string $note = null): self
    {
        return new self($branchId, $ingredientId, StockMovementKind::WASTE, '-' . self::positive($quantity), StockMovement::SOURCE_WRITEOFF, $writeoffId, $at, $unitCost, null, $seq, null, $createdBy, $note);
    }

    /**
     * A3: the reversal of a posted write-off row (its write-off is voided): the exact negation, with that row's unit
     * cost. `$seq` must differ from every row the write-off already has for that ingredient: number the reversal
     * rows after the write-off's highest seq. As voidIn(): occurred_at is that of the row it reverses; when it was
     * voided is posted_at.
     */
    public static function voidWaste(StockMovement $waste, int $seq, ?int $createdBy = null, ?string $note = null): self
    {
        if ($waste->kind !== StockMovementKind::WASTE || $waste->source_type !== StockMovement::SOURCE_WRITEOFF || !BigDecimal::of($waste->quantity)->isNegative()) {
            throw new InvalidArgumentException('Only a write-off row can be voided.');
        }

        return new self(
            $waste->branch_id, $waste->ingredient_id, StockMovementKind::WASTE, BigDecimal::of($waste->quantity)->negated()->__toString(),
            StockMovement::SOURCE_WRITEOFF, $waste->source_id, $waste->occurred_at, $waste->unit_cost, null, $seq, null, $createdBy, $note,
        );
    }

    /**
     * A3: what a line that reached the kitchen and was voided before payment took of one ingredient ($quantity > 0):
     * kind `waste`, source the order item. `$voidedAt`: when the line was voided. `$unitCost`: the price in force
     * when it was cooked (null: none). `$seq` (K2): 0 is the line's last food; 1, 2, ... one that was lost before it and cooked again
     * (WastedDeliveries).
     */
    public static function cookedVoid(int $branchId, int $ingredientId, string $quantity, int $orderItemId, CarbonInterface $voidedAt, ?string $unitCost = null, int $seq = 0): self
    {
        return new self($branchId, $ingredientId, StockMovementKind::WASTE, '-' . self::positive($quantity), StockMovement::SOURCE_ORDER_ITEM, $orderItemId, $voidedAt, $unitCost, null, $seq);
    }

    private static function positive(string $quantity): string
    {
        $value = BigDecimal::of($quantity);
        if (!$value->isPositive()) {
            throw new InvalidArgumentException("The quantity must be above zero: {$quantity}");
        }

        return $value->__toString();
    }
}
