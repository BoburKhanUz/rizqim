<?php

namespace App\Domain\StockPhoto\Printed;

use App\Domain\Pos\Stock\StockReceipts;
use App\Enums\MenuUnit;
use App\Enums\StockLineAsk;
use App\Enums\StockLineMark;
use App\Enums\StockPackUnit;
use App\Enums\StockRowUnit;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * The numbers of one line of a paper (docs/STOCK_PHOTO.md): how much came and what was paid, out of the texts the reader saw.
 * Whatever is worked out, or taken for another number than the one printed, leaves a mark and the other likely reading; what
 * cannot be worked out is asked, never made up.
 *
 * @phpstan-import-type Row from Paper
 * @phpstan-import-type Field from Paper
 * @phpstan-import-type Remembered from Goods
 * @phpstan-type Unit array{unit: StockRowUnit, label: string, each: string|null}
 * @phpstan-type Numbers array{printed_pack: string|null, quantity: string|null, unit: StockRowUnit, unit_label: string, units: list<Unit>, amount: string|null, unit_price: string|null, last_price: string|null, marks: list<StockLineMark>, options: list<array{quantity: string|null, amount: string|null}>, ask: StockLineAsk|null, pack: array{count: string, unit: StockPackUnit, label: string, each: string|null}|null, lesson: StockPackUnit|null}
 */
final class LineNumbers
{
    /** What the VAT column adds: a price without it beside a sum with it is no mistake */
    private const VAT = '1.12';

    /** A paper rounds: a sum this close to count × price is the same sum (a part of the sum; so'm, where that is little) */
    private const ROUNDED = '0.001';

    private const ROUNDED_SOM = '100';

    private const ROUNDED_MOST = '0.02';

    /** What the ingredient is kept in; of a new one, what it will be */
    private readonly MenuUnit $base;

    private readonly bool $greens;

    private readonly PrintedQuantity $read;

    private readonly ?PrintedUnit $printed;

    private readonly ?PackSize $size;

    private StockRowUnit $unit;

    /** How many of `unit` one of what the paper counts is; null: a sack or a box nobody knows */
    private ?BigDecimal $each;

    /** What the paper counts, when one of it is not one of `unit` */
    private ?StockPackUnit $pack = null;

    /** The pack the paper names, so that what one of it holds can be remembered; null: it names none */
    private ?StockPackUnit $lesson = null;

    /** How much one holds is what this store said last time */
    private bool $remembered = false;

    /** The size the paper itself gives that pack */
    private ?string $printedPack = null;

    /** The quantity is not the number on the paper */
    private bool $worked = false;

    private ?BigDecimal $count = null;

    private ?BigDecimal $amount = null;

    /** @var array{BigDecimal, BigDecimal|null}|null another likely count, or another size of the pack */
    private ?array $other = null;

    /** @var array<string, StockLineMark> */
    private array $marks = [];

    /** @var list<array{BigDecimal, BigDecimal|null, BigDecimal|null}> count, how many of `unit` one is (null: as the line's), amount */
    private array $options = [];

    /**
     * @param  Row  $row
     * @param  MenuUnit|null  $keptIn  the ingredient's; null: a new ingredient
     * @param  Remembered|null  $kept
     */
    private function __construct(
        private readonly array $row,
        private readonly ?MenuUnit $keptIn,
        private readonly ?array $kept,
        private readonly bool $thousands,
        private readonly ?BigDecimal $known,
    ) {
        $likely = StockRowUnit::from($row['kept']);
        $this->read = $this->quantity(0);
        $this->printed = $this->read->unit;
        $this->size = $this->read->size;
        $this->greens = $this->printed?->isBunch() === true || ($kept === null ? $likely : $kept['unit']) === StockRowUnit::BUNCH;
        $this->base = $keptIn ?? $this->newBase($likely);
        $this->unit = $this->greens && $this->base === MenuUnit::PIECE ? StockRowUnit::BUNCH : StockRowUnit::ofBase($this->base);
        $this->each = BigDecimal::one();
    }

    /**
     * @param  Row  $row
     * @param  MenuUnit|null  $keptIn  what the store keeps the ingredient in; null: a new ingredient
     * @param  Remembered|null  $kept  what this store said of this printed name last time
     * @param  bool  $thousands  the whole paper leaves the thousands of its money out (Paper::inThousands)
     * @param  string|null  $known  the last price of a base unit, as far as this person may compare with it (StockReceipts::knownPrices)
     * @param  bool  $priced  the ingredient has had a price
     * @param  bool  $seesMoney  the last price may be shown
     * @return Numbers
     */
    public static function of(array $row, ?MenuUnit $keptIn, ?array $kept = null, bool $thousands = false, ?string $known = null, bool $priced = false, bool $seesMoney = true): array
    {
        $known = $known === null ? null : BigDecimal::of($known);
        $line = new self($row, $keptIn, $kept, $thousands, $known?->isPositive() === true ? $known : null);
        $line->chooseUnit();
        $line->readMoney($line->readCount());
        $line->doubtCount();
        $line->guessPack();

        return $line->answer($priced, $seesMoney);
    }

    /** What stands in the count, the newest first */
    private function quantity(int $seen): PrintedQuantity
    {
        return PrintedQuantity::of($this->row['count']['seen'][$seen] ?? '', $this->row['unit'], $this->row['pack'], $this->row['name'], $this->keptIn ?? StockRowUnit::from($this->row['kept'])->base());
    }

    // --- The unit -----------------------------------------------------------------------------------------------------

    /** What a new ingredient will be kept in: what the paper measures it in, else what is in one piece of it, else the reader's word. */
    private function newBase(StockRowUnit $likely): MenuUnit
    {
        $printed = $this->printed;
        if ($printed?->isMeasure() === true) {
            return $printed->base ?? $likely->base();
        }
        if ($printed?->isBunch() === true) {
            return MenuUnit::PIECE;
        }
        if ($this->size !== null) {
            return $likely->base() === MenuUnit::PIECE ? MenuUnit::PIECE : $this->size->base;
        }

        // Cabbages counted by the piece, with no weight anywhere, are kept by the piece
        return $printed?->isPiece() === true ? MenuUnit::PIECE : $likely->base();
    }

    /** What the row is counted in, and how much of it one of what the paper counts is */
    private function chooseUnit(): void
    {
        $printed = $this->printed;
        if ($this->size?->counted === true) {
            // "2 x 25 кг": two of 25, whatever stands in the unit's column
            $this->countPacks($printed->pack ?? StockPackUnit::PIECE, BigDecimal::one());
        } elseif ($printed?->isMeasure() === true && $printed->base !== null) {
            $this->unit = StockRowUnit::ofBase($printed->base);
            $this->each = $printed->factor;
        } elseif ($printed?->isBunch() === true) {
            $this->unit = StockRowUnit::BUNCH;
        } elseif ($printed !== null) {
            $this->countPacks($printed->pack ?? StockPackUnit::PIECE, $printed->factor);
        } elseif ($this->size !== null) {
            $this->countPacks(StockPackUnit::PIECE, BigDecimal::one());
        } elseif ($this->kept !== null) {
            // The paper does not say: as the store chose last time
            $this->unit = $this->kept['unit'];
        } elseif (!$this->read->blank) {
            $this->mark(StockLineMark::UNSURE); // what the ingredient is kept in, for want of a word
        }
    }

    /** Pieces, bottles, sacks and boxes. */
    private function countPacks(StockPackUnit $pack, BigDecimal $times): void
    {
        $size = $this->size;
        if ($this->base === MenuUnit::PIECE) {
            $inOne = match (true) {
                $size !== null && $size->base === MenuUnit::PIECE && ($size->counted || $pack !== StockPackUnit::PIECE) => $size->each,
                $size !== null && $size->times > 1 => BigDecimal::of($size->times), // a box of "12 x 1 л" is twelve bottles
                default => null,
            };
            // A piece or a bottle is one; how many eggs are in a packet only the store knows
            if ($inOne === null && in_array($pack, [StockPackUnit::PIECE, StockPackUnit::BOTTLE], true)) {
                $this->each = $times;
                $this->worked = !$times->isEqualTo(1);

                return;
            }
        } else {
            $inOne = $size !== null && $size->base === $this->base ? $size->each : null;
        }

        $this->pack = $pack;
        $this->printedPack = $inOne === null ? null : $size->text;
        $this->lesson = $times->isEqualTo(1) && ($this->printed?->pack === $pack || $this->printed?->isPiece() === true) ? $pack : null;
        if ($inOne === null) {
            $inOne = $this->remembered($pack);
            $this->remembered = $inOne !== null;
        }
        $this->each = $inOne?->multipliedBy($times);
        $this->worked = true;
    }

    /** What this store said one of these very packs holds */
    private function remembered(StockPackUnit $pack): ?BigDecimal
    {
        return self::decimal(match (true) {
            $this->kept === null => null,
            $this->kept['pack_unit'] === $pack => $this->kept['pack_each'],
            $pack === StockPackUnit::PIECE && $this->kept['piece_unit'] === StockRowUnit::PIECE && $this->base !== MenuUnit::PIECE => $this->kept['piece_each'],
            default => null,
        });
    }

    /** The row's unit is not of the family the ingredient is kept in: bunches of something kept in kilograms, or the reverse */
    private function isForeign(): bool
    {
        return $this->unit->base() !== $this->base;
    }

    /**
     * How a unit that is not the ingredient's own is weighed: kilograms (litres) in one piece or bunch; between kilograms and
     * litres, how many of the ingredient's own one is.
     */
    private function weight(StockRowUnit $unit): ?BigDecimal
    {
        if ($unit === StockRowUnit::BUNCH && $this->base !== MenuUnit::PIECE && $this->size?->base === $this->base) {
            return $this->size->each; // "пучок 100 гр"
        }

        return $this->kept !== null && $this->kept['piece_unit'] === $unit ? self::decimal($this->kept['piece_each']) : null;
    }

    /**
     * What may be chosen, the row's own first.
     *
     * @return list<Unit>
     */
    private function units(): array
    {
        $piece = $this->greens ? StockRowUnit::BUNCH : StockRowUnit::PIECE;
        $own = $this->base === MenuUnit::PIECE ? $piece : StockRowUnit::ofBase($this->base);
        $others = match (true) {
            $this->keptIn === null => $this->greens ? [StockRowUnit::BUNCH, StockRowUnit::KG] : [StockRowUnit::KG, StockRowUnit::LITRE, StockRowUnit::PIECE],
            $this->base === MenuUnit::PIECE => [$own, StockRowUnit::KG],
            default => [$own, $piece],
        };
        $units = [];
        foreach ([$this->unit, ...$others] as $unit) {
            // A new ingredient is kept in whatever is chosen
            $each = $this->keptIn === null || $unit->base() === $this->base ? BigDecimal::one() : $this->weight($unit);
            $units[$unit->value] ??= ['unit' => $unit, 'label' => $unit->label(), 'each' => self::plain($each)];
        }

        return array_values($units);
    }

    // --- How many -----------------------------------------------------------------------------------------------------

    /** @return BigDecimal|null the older number, when it was changed by hand */
    private function readCount(): ?BigDecimal
    {
        $field = $this->row['count'];
        $read = $this->read;
        $this->count = $this->counted($read);
        if (!$read->understood) {
            $this->mark(StockLineMark::UNSURE);
        }
        if ($this->count !== null && $read->other !== null) {
            $this->other = [$read->other, $read->otherEach];
        }
        if ($field['state'] === Paper::CORRECTED) {
            $this->mark(StockLineMark::CORRECTED);
            $older = $this->quantity(1);

            // "2 x 25" that was "50" was not corrected in its count
            return $this->count !== null && $older->isLike($read) ? $this->counted($older) : null;
        }
        if ($this->count !== null) {
            return null;
        }

        if ($field['state'] === Paper::CLEAR && $read->blank && $this->size !== null && $this->pack !== null) {
            // "Un 50 kg" and nothing about how many: one
            $this->count = BigDecimal::one();
            $this->mark(StockLineMark::UNSURE);

            return null;
        }
        // The sum by the price, when that is a number goods are counted in
        [$price, $sum] = [$this->money($this->row['price']), $this->money($this->row['sum'])];
        if ($price !== null && $sum !== null && $this->row['price']['state'] === Paper::CLEAR && $this->row['sum']['state'] === Paper::CLEAR) {
            $worked = BigRational::of($sum->number)->dividedBy($price->number);
            $rounded = $worked->toScale($this->printed?->isMeasure() === true ? 3 : 0, RoundingMode::HalfUp);
            if ($price->short === $sum->short && $worked->isEqualTo($rounded)) {
                $this->count = $rounded;
                $this->worked = true;
                $this->mark(StockLineMark::UNSURE);
            }
        }

        return null;
    }

    /** "1.500" is one and a half, and "2 500" two and a half thousand, unless only the other goes with the price and the sum. */
    private function counted(PrintedQuantity $read): ?BigDecimal
    {
        [$count, $other] = [$read->number, $read->regrouped];
        if ($count === null || $other === null) {
            return $count;
        }
        if ($this->printed !== null && !$this->printed->isMeasure() && !$count->isEqualTo($count->toScale(0, RoundingMode::Down))) {
            $this->mark(StockLineMark::UNSURE); // nobody brings one and a half eggs

            return $other;
        }
        [$price, $sum] = [$this->money($this->row['price'])?->number, $this->money($this->row['sum'])?->number];
        if ($price !== null && $sum !== null && ($this->fits($count, $price, $sum) || $this->fits($other, $price, $sum))) {
            return $this->fits($count, $price, $sum) ? $count : $other;
        }
        $kilos = $other->isLessThan($count) && $this->printed?->isMeasure() === true && $this->printed->factor->isEqualTo(1);
        $pieces = $other->isGreaterThan($count) && $this->printed?->isPiece() === true && str_contains($this->row['count']['seen'][0] ?? '', '.');
        if ($kilos || $pieces) {
            $this->mark(StockLineMark::UNSURE); // "2 500" kilograms, or 2 kg 500; "2.000" eggs, or two
            $this->other = [$other, null];
        }

        return $count;
    }

    /** The other reading of the quantity, shown beside the one taken. */
    private function doubtCount(): void
    {
        [$count, $size] = [$this->count, $this->size];
        if ($count === null || $this->each === null) {
            return;
        }
        // "Рис 25 кг", and 2 of "кг"; "Яйцо, 30 шт", and 2 of "шт": two, or two of those
        $alone = $this->pack === null && $size !== null && !$size->counted && $size->base === $this->unit->base() && $this->each->isEqualTo(1) && $count->isLessThan($size->each)
            && $count->isEqualTo($count->toScale(0, RoundingMode::Down)) && $this->unit !== StockRowUnit::BUNCH;
        if ($alone && ($this->amount === null || $this->known === null || StockReceipts::jumps((string) $this->amount->dividedBy($count, 4, RoundingMode::HalfUp), (string) $this->known))) {
            $this->mark(StockLineMark::UNSURE);
            $this->other ??= [$count, $size->each];
        }
        if ($this->other !== null) {
            [$other, $each] = $this->other;
            $paid = $this->amount !== null && $this->money($this->row['sum']) === null && $each === null
                ? $this->amount->multipliedBy($other)->dividedBy($count, 2, RoundingMode::HalfUp) : $this->amount;
            $this->options([$count, null, $this->amount], [$other, $each, $paid]);
        }
    }

    // --- What was paid ------------------------------------------------------------------------------------------------

    private function readMoney(?BigDecimal $olderCount): void
    {
        [$price, $olderPrice, $shortPrice] = $this->sums($this->row['price']);
        [$sum, $olderSum, $shortSum] = $this->sums($this->row['sum']);
        $count = $this->count;

        if ($count !== null && $price !== null && $sum !== null && !$this->fits($count, $price, $sum)) {
            // "102" beside "1 530 000": the line's own arithmetic tells which one left its thousands out
            if ($shortPrice && $this->fits($count, $price->multipliedBy(1000), $sum)) {
                [$price, $shortPrice] = [$price->multipliedBy(1000), false];
            } elseif ($shortSum && $this->fits($count, $price, $sum->multipliedBy(1000))) {
                [$sum, $shortSum] = [$sum->multipliedBy(1000), false];
            }
        } elseif ($count !== null && $price !== null && !$shortPrice) {
            $shortSum = false; // it fits as it stands
        }

        $corrected = in_array(Paper::CORRECTED, [$this->row['price']['state'], $this->row['sum']['state']], true);
        if ($corrected) {
            $this->mark(StockLineMark::CORRECTED);
        }

        if ($olderSum !== null || $olderCount !== null || $olderPrice !== null) {
            $this->afterCorrection($price, $sum, $olderCount, $olderPrice, $olderSum);
        } elseif ($sum !== null) {
            $this->amount = $sum;
            if ($shortSum) {
                $this->doubtThousands($sum, $sum->multipliedBy(1000));
            } elseif ($this->thousands && $this->money($this->row['sum'])?->short === false && $this->money($this->row['sum'])->bare) {
                $this->doubtThousands($sum->dividedBy(1000, 2, RoundingMode::HalfUp), $sum); // "1 200" among sums like "760"
            } elseif ($price !== null && $count !== null && !$this->fits($count, $price, $sum)) {
                $this->mark(StockLineMark::SUM);
                $this->options([$count, null, $sum], [$count, null, $count->multipliedBy($price)]);
            }
        } elseif ($price !== null && $count !== null) {
            $this->amount = $this->priced($count, $price);
            if ($shortPrice) {
                $this->doubtThousands($this->amount, $this->amount->multipliedBy(1000));
            }
            if ($this->row['sum']['state'] === Paper::UNREADABLE || $this->row['sum']['seen'] !== []) {
                $this->mark(StockLineMark::UNSURE);
            }
        } elseif (!$this->isBlank($this->row['sum']) || !$this->isBlank($this->row['price'])) {
            $this->mark(StockLineMark::UNSURE); // money stands there, and nobody can read it
        }
    }

    /** A number was changed by hand: the sum follows the new one, unless somebody corrected the sum too. */
    private function afterCorrection(?BigDecimal $price, ?BigDecimal $sum, ?BigDecimal $olderCount, ?BigDecimal $olderPrice, ?BigDecimal $olderSum): void
    {
        $count = $this->count;
        if ($count === null) {
            $this->amount = $sum;

            return;
        }
        $wasCount = $olderCount ?? $count;
        if ($price === null && $sum !== null && $olderCount !== null && $olderSum === null) {
            $price = $sum->dividedBy($olderCount, 6, RoundingMode::HalfUp); // the paper's sum belongs to the printed count
        }
        $follows = $price === null ? $sum : $this->priced($count, $price);
        $this->amount = $olderSum !== null ? $sum : $follows;
        $was = $olderSum ?? ($price === null ? $sum : $this->priced($wasCount, $olderPrice ?? $price));
        $this->options([$count, null, $this->amount], [$wasCount, null, $was]);
    }

    /** What so many cost: the price of a sack, or of a kilogram beside a count of sacks, when only that is like the last one. */
    private function priced(BigDecimal $count, BigDecimal $price): BigDecimal
    {
        $amount = $count->multipliedBy($price);
        if ($this->pack !== null && $this->each !== null && $this->known !== null && !$this->isForeign()) {
            $ofPack = $price->dividedBy($this->each, 4, RoundingMode::HalfUp);
            if (StockReceipts::jumps((string) $ofPack, (string) $this->known) && !StockReceipts::jumps((string) $price, (string) $this->known)) {
                $amount = $amount->multipliedBy($this->each);
            }
        }

        return $amount->toScale(2, RoundingMode::HalfUp);
    }

    /** A sum with its thousands left out, or a slip of the pen: a person sees that a thousandfold stands between the two. */
    private function doubtThousands(BigDecimal $amount, BigDecimal $thousandfold): void
    {
        $this->amount = $thousandfold;
        $this->mark(StockLineMark::UNSURE);
        if ($this->count !== null) {
            $this->options([$this->count, null, $this->amount], [$this->count, null, $amount]);
        }
    }

    /**
     * The newest number, the older one when it was changed by hand, and whether the newest may leave its thousands out.
     *
     * @param  Field  $field
     * @return array{BigDecimal|null, BigDecimal|null, bool}
     */
    private function sums(array $field): array
    {
        $newest = $this->money($field);
        $older = $newest !== null && $field['state'] === Paper::CORRECTED ? PrintedMoney::read($field['seen'][1] ?? '')?->som($this->thousands) : null;

        return [$newest?->som($this->thousands), $older, $newest !== null && $newest->short && !$this->thousands];
    }

    /**
     * @param  Field  $field
     */
    private function money(array $field): ?PrintedMoney
    {
        return PrintedMoney::read($field['seen'][0] ?? '');
    }

    /**
     * @param  Field  $field
     */
    private function isBlank(array $field): bool
    {
        return $field['state'] === Paper::CLEAR && $field['seen'] === [];
    }

    private function fits(BigDecimal $count, BigDecimal $price, BigDecimal $sum): bool
    {
        $total = $count->multipliedBy($price);
        // The price of a kilogram beside a count of sacks fits too
        $totals = $this->each === null ? [$total] : [$total, $total->multipliedBy($this->each)];
        $least = BigDecimal::min(self::ROUNDED_SOM, $sum->multipliedBy(self::ROUNDED_MOST));
        $most = BigDecimal::max($least, $sum->multipliedBy(self::ROUNDED));
        foreach ($totals as $one) {
            foreach ([$one, $one->multipliedBy(self::VAT)] as $with) {
                if ($with->minus($sum)->abs()->isLessThanOrEqualTo($most)) {
                    return true;
                }
            }
        }

        return false;
    }

    // --- A pack nobody knows ------------------------------------------------------------------------------------------

    /** How much a sack holds, from what it cost and the last price; what the store said of it stands, and is doubted aloud. */
    private function guessPack(): void
    {
        if (($this->each !== null && !$this->remembered) || $this->count === null || $this->amount === null || $this->known === null) {
            return;
        }
        $sizes = UsualPack::of($this->amount->dividedBy($this->count, 4, RoundingMode::HalfUp), $this->known, $this->base);
        if ($sizes === null) {
            return;
        }
        if ($this->each !== null) {
            // As far from it as from a usual size (UsualPack): the price moved, or these are other sacks
            $worked = BigRational::of($this->amount)->dividedBy($this->count)->dividedBy($this->known);
            if (!$this->each->isEqualTo($sizes[0]) && !UsualPack::isNear($worked, $this->each)) {
                $this->mark(StockLineMark::PACK_DIFFERS);
                $this->options([$this->count, null, $this->amount], [$this->count, BigDecimal::of($sizes[0]), $this->amount]);
            }

            return;
        }
        $this->each = BigDecimal::of($sizes[0]);
        $this->mark(StockLineMark::PACK_FROM_PRICE);
        $this->options([$this->count, null, $this->amount], [$this->count, BigDecimal::of($sizes[1]), $this->amount]);
    }

    // --- The answer ---------------------------------------------------------------------------------------------------

    /**
     * @return Numbers
     */
    private function answer(bool $priced, bool $seesMoney): array
    {
        $foreign = $this->isForeign();
        $weight = $foreign ? $this->weight($this->unit) : null;
        $quantity = $this->count === null || $this->each === null ? null : self::rounded($this->count->multipliedBy($this->each));
        $inBase = $quantity === null || ($foreign && $weight === null) ? null : self::inBase($quantity, $this->unit, $this->base, $weight);
        $unitPrice = $this->amount === null || $inBase === null || !$inBase->isPositive() ? null
            : BigRational::of($this->amount)->dividedBy($inBase)->toScale(4, RoundingMode::HalfUp);

        if ($unitPrice !== null && $this->known !== null && StockReceipts::jumps((string) $unitPrice, (string) $this->known)) {
            $this->mark(StockLineMark::PRICE);
        }
        if ($this->keptIn !== null && !$priced && $unitPrice !== null && ($this->worked || $foreign)) {
            $this->mark(StockLineMark::FIRST_PRICE);
        }
        if (!$this->row['sure']) {
            $this->mark(StockLineMark::UNSURE);
        }

        // One of a base unit's price is one of the row's
        $ofRow = $this->known === null || !$seesMoney ? null : self::perUnit($this->known, $this->unit, $this->base, $weight);
        $pack = $foreign ? match ($this->unit) {
            StockRowUnit::BUNCH => StockPackUnit::BUNCH, StockRowUnit::PIECE => StockPackUnit::PIECE,
            StockRowUnit::KG => StockPackUnit::KG, StockRowUnit::LITRE => StockPackUnit::LITRE,
        } : $this->pack;

        return [
            'printed_pack' => $this->printedPack === null || $this->count === null ? null : self::plain($this->count) . ' × ' . $this->printedPack,
            'quantity' => self::plain($quantity),
            'unit' => $this->unit,
            'unit_label' => $this->unit->label(),
            'units' => $this->units(),
            'amount' => self::som($this->amount),
            'unit_price' => $this->amount === null || $quantity === null || !$quantity->isPositive() ? null
                : self::plain(BigRational::of($this->amount)->dividedBy($quantity)->toScale(2, RoundingMode::HalfUp)),
            'last_price' => self::plain($ofRow),
            'marks' => array_values($this->marks),
            'options' => array_map(function (array $option): array {
                $each = $option[1] ?? $this->each;

                return ['quantity' => $each === null ? null : self::plain(self::rounded($option[0]->multipliedBy($each))), 'amount' => self::som($option[2])];
            }, $this->options),
            'ask' => match (true) {
                $this->count === null => StockLineAsk::QUANTITY,
                $this->each === null || ($foreign && $weight === null) => StockLineAsk::PACK,
                default => null,
            },
            'pack' => $pack === null || $this->count === null ? null
                : ['count' => (string) self::plain($this->count), 'unit' => $pack, 'label' => $pack->label(), 'each' => self::plain($foreign ? $weight : $this->each)],
            'lesson' => $foreign ? null : $this->lesson,
        ];
    }

    /**
     * A quantity in the ingredient's own unit. $weight: as units[].each.
     */
    public static function inBase(BigDecimal $quantity, StockRowUnit $unit, MenuUnit $base, ?BigDecimal $weight): ?BigDecimal
    {
        return match (true) {
            $unit->base() === $base => $quantity,
            $weight === null => null,
            $base === MenuUnit::PIECE => $quantity->dividedBy($weight, 6, RoundingMode::HalfUp),
            default => $quantity->multipliedBy($weight)->toScale(6, RoundingMode::HalfUp),
        };
    }

    /** What one of $unit costs when a base unit costs $price. */
    private static function perUnit(BigDecimal $price, StockRowUnit $unit, MenuUnit $base, ?BigDecimal $weight): ?BigDecimal
    {
        return match (true) {
            $unit->base() === $base => $price->toScale(2, RoundingMode::HalfUp),
            $weight === null => null,
            $base === MenuUnit::PIECE => $price->dividedBy($weight, 2, RoundingMode::HalfUp),
            default => $price->multipliedBy($weight)->toScale(2, RoundingMode::HalfUp),
        };
    }

    private function mark(StockLineMark $mark): void
    {
        $this->marks[$mark->value] = $mark;
    }

    /**
     * What was taken and the other likely reading; the first doubt of a line has the word.
     *
     * @param  array{BigDecimal, BigDecimal|null, BigDecimal|null}  $taken
     * @param  array{BigDecimal, BigDecimal|null, BigDecimal|null}  $other
     */
    private function options(array $taken, array $other): void
    {
        $this->options = $this->options === [] ? [$taken, $other] : $this->options;
    }

    private static function decimal(?string $number): ?BigDecimal
    {
        return $number === null ? null : BigDecimal::of($number);
    }

    private static function rounded(BigDecimal $quantity): BigDecimal
    {
        return $quantity->toScale(6, RoundingMode::HalfUp);
    }

    /** "28", "4.8" */
    private static function plain(?BigDecimal $number): ?string
    {
        return $number === null ? null : (string) $number->strippedOfTrailingZeros()->toScale(max(0, $number->strippedOfTrailingZeros()->getScale()));
    }

    private static function som(?BigDecimal $money): ?string
    {
        return $money === null ? null : (string) $money->toScale(2, RoundingMode::HalfUp);
    }
}
