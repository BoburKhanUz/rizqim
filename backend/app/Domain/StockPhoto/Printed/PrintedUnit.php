<?php

namespace App\Domain\StockPhoto\Printed;

use App\Domain\PhotoImport\NameKey;
use App\Enums\MenuUnit;
use App\Enums\StockPackUnit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What a paper counts in, in Uzbek or Russian: a measure ("кг", "gramm", "т", "л"), pieces ("шт", "dona", "десяток"), bunches
 * ("пучок", "bog'lam") or something that holds an amount of its own ("мешок", "quti", "упак").
 */
final readonly class PrintedUnit
{
    /** The unit without spaces, dots and apostrophes, in Latin letters (NameKey) => base unit, how many of it */
    private const MEASURES = [
        'kg' => ['kg', '1'], 'kilo' => ['kg', '1'], 'kilogramm' => ['kg', '1'], 'kilogram' => ['kg', '1'], 'kgr' => ['kg', '1'], 'kilogramma' => ['kg', '1'], 'kilogrammov' => ['kg', '1'],
        'g' => ['kg', '0.001'], 'gr' => ['kg', '0.001'], 'gramm' => ['kg', '0.001'], 'gram' => ['kg', '0.001'], 'gramma' => ['kg', '0.001'], 'grammov' => ['kg', '0.001'],
        't' => ['kg', '1000'], 'tn' => ['kg', '1000'], 'tonna' => ['kg', '1000'], 'tonni' => ['kg', '1000'], 'tonn' => ['kg', '1000'],
        'l' => ['l', '1'], 'lt' => ['l', '1'], 'litr' => ['l', '1'], 'litrov' => ['l', '1'], 'litra' => ['l', '1'],
        'ml' => ['l', '0.001'], 'millilitr' => ['l', '0.001'],
        'sht' => ['piece', '1'], 'shtuk' => ['piece', '1'], 'shtuka' => ['piece', '1'], 'shtuki' => ['piece', '1'], 'dona' => ['piece', '1'], 'ta' => ['piece', '1'], 'pcs' => ['piece', '1'], 'ed' => ['piece', '1'],
        'des' => ['piece', '10'], 'desyatok' => ['piece', '10'], 'desyatka' => ['piece', '10'], 'desyatkov' => ['piece', '10'],
    ];

    /** How the names of what holds something begin */
    private const PACKS = [
        // The small ones first: a little bag is not the sack whose weight the store has said
        'meshoch' => StockPackUnit::PACK, 'qopch' => StockPackUnit::PACK, 'kopch' => StockPackUnit::PACK, 'korobochk' => StockPackUnit::PACK, 'qutich' => StockPackUnit::PACK, 'kutich' => StockPackUnit::PACK, 'yashikch' => StockPackUnit::PACK,
        'meshok' => StockPackUnit::SACK, 'meshk' => StockPackUnit::SACK, 'mesh' => StockPackUnit::SACK, 'qop' => StockPackUnit::SACK, 'kop' => StockPackUnit::SACK,
        'korob' => StockPackUnit::BOX, 'kor' => StockPackUnit::BOX, 'yash' => StockPackUnit::BOX, 'quti' => StockPackUnit::BOX, 'kuti' => StockPackUnit::BOX, 'lotok' => StockPackUnit::BOX, 'lot' => StockPackUnit::BOX,
        'upak' => StockPackUnit::PACK, 'up' => StockPackUnit::PACK, 'pach' => StockPackUnit::PACK, 'paket' => StockPackUnit::PACK, 'pak' => StockPackUnit::PACK, 'blok' => StockPackUnit::PACK, 'bl' => StockPackUnit::PACK,
        'but' => StockPackUnit::BOTTLE, 'bank' => StockPackUnit::BOTTLE, 'ban' => StockPackUnit::BOTTLE, 'shisha' => StockPackUnit::BOTTLE, 'idish' => StockPackUnit::BOTTLE, 'kanistr' => StockPackUnit::BOTTLE, 'vedr' => StockPackUnit::BOTTLE, 'chelak' => StockPackUnit::BOTTLE,
        'puch' => StockPackUnit::BUNCH, 'bog' => StockPackUnit::BUNCH, 'dasta' => StockPackUnit::BUNCH,
    ];

    private function __construct(
        /** A measure or pieces: its base unit; null: a pack or a bunch */
        public ?MenuUnit $base,
        public BigDecimal $factor,
        public ?StockPackUnit $pack,
        /** As it stands on the paper */
        public string $text,
    ) {}

    /** null: nothing we know */
    public static function read(string $text): ?self
    {
        $key = NameKey::of($text);
        if (isset(self::MEASURES[$key])) {
            [$base, $factor] = self::MEASURES[$key];

            return new self(MenuUnit::from($base), BigDecimal::of($factor), null, $text);
        }
        foreach (self::PACKS as $begins => $pack) {
            if (str_starts_with($key, $begins)) {
                return new self(null, BigDecimal::one(), $pack, $text);
            }
        }

        return null;
    }

    /** One of a base unit, for a number whose unit stands nowhere */
    public static function ofBase(MenuUnit $base): self
    {
        return new self($base, BigDecimal::one(), null, $base->label());
    }

    /** Grams of kilograms, millilitres of litres, kilograms of tons */
    public function thousandth(): self
    {
        return new self($this->base, $this->factor->dividedBy(1000, 6, RoundingMode::HalfUp), null, '');
    }

    public function isSame(self $other): bool
    {
        return $this->base === $other->base && $this->pack === $other->pack && $this->factor->isEqualTo($other->factor);
    }

    /** Kilograms, grams, litres */
    public function isMeasure(): bool
    {
        return $this->base !== null && !$this->isPiece();
    }

    /** Grams, millilitres */
    public function isSmall(): bool
    {
        return $this->isMeasure() && $this->factor->isLessThan(1);
    }

    public function isPiece(): bool
    {
        return $this->base === MenuUnit::PIECE;
    }

    public function isBunch(): bool
    {
        return $this->pack === StockPackUnit::BUNCH;
    }
}
