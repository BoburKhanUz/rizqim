<?php

namespace App\Domain\Delivery;

use App\Domain\Fleet\Models\FleetTariff;
use App\Models\BranchDeliveryTariff;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * The fee of a delivery by the kilometre (docs/ZONES.md "Km bo'yicha narx"):
 *
 *     km  = straight line x detour factor, rounded to 0.1
 *     fee = (base + per_km x max(0, km - included_km)) x busy factor, rounded to 500 so'm, at most max_fee
 *
 * The one calculator: the quote, the preview, the order and the panel's price table all read it. Decimals only. The km is
 * rounded before it is priced, so the km a customer is shown always explains the fee; the money is rounded once, at the end.
 */
final class DistanceFee
{
    /** The fee's step, in so'm. A tariff's base and maximum are multiples of it, so neither is moved by the rounding */
    public const STEP = 500;

    private function __construct(
        /** What the customer pays before the free-delivery rule */
        public readonly Money $fee,
        /** "4.6": the km the fee is counted from */
        public readonly string $km,
        /** "3.500": the straight line it came from; null when the km was given (the price table) */
        public readonly ?string $straightKm,
        public readonly ?string $detourFactor,
        public readonly string $busyFactor,
        /** The sum before the step and the maximum, as it was counted */
        public readonly string $beforeRounding,
    ) {}

    /**
     * The fee for a straight line of $straightKm (haversine). It is read to the metre: from the stored metre the whole
     * sum can be counted again.
     *
     * @param  string  $busyFactor  how much dearer a busy hour is ("1.2"). A store's tariff has none and its screens do not
     *                              offer one: it is for RIZQIM's own tariff
     */
    public static function between(BranchDeliveryTariff|FleetTariff $tariff, float $straightKm, string $busyFactor = '1'): self
    {
        if (!is_finite($straightKm) || $straightKm < 0) {
            throw new InvalidArgumentException('A distance must be a finite number of kilometres, not below zero.');
        }
        $straight = BigDecimal::of(sprintf('%.6F', $straightKm))->toScale(3, RoundingMode::HalfUp);
        // The factor the arrival time is counted with too: one distance, one factor
        $detour = self::plain((string) config('courier.eta.detour_factor'));

        return self::count($tariff, $straight->multipliedBy($detour), $busyFactor, $straight->toString(), $detour);
    }

    /** The fee for a given distance by road, as the price table shows it. */
    public static function forKm(BranchDeliveryTariff|FleetTariff $tariff, string|int $km, string $busyFactor = '1'): self
    {
        return self::count($tariff, BigDecimal::of($km), $busyFactor);
    }

    private static function count(BranchDeliveryTariff|FleetTariff $tariff, BigDecimal $km, string $busyFactor, ?string $straightKm = null, ?string $detourFactor = null): self
    {
        if (BigDecimal::of($busyFactor)->isLessThan(1)) {
            // The base is the lowest fee: a busy hour only adds to it
            throw new InvalidArgumentException('The busy factor cannot be below 1.');
        }

        $km = $km->toScale(1, RoundingMode::HalfUp);
        $paidKm = $km->minus($tariff->included_km);
        $sum = BigDecimal::of($tariff->base_fee)
            ->plus($paidKm->isPositive() ? $paidKm->multipliedBy($tariff->per_km_fee) : 0)
            ->multipliedBy($busyFactor);
        $stepped = $sum->dividedBy(self::STEP, 0, RoundingMode::HalfUp)->multipliedBy(self::STEP);

        return new self(
            fee: Money::min(Money::of($stepped), $tariff->max_fee),
            km: $km->toString(),
            straightKm: $straightKm,
            detourFactor: $detourFactor,
            busyFactor: self::plain($busyFactor),
            beforeRounding: self::plain($sum->toString(), 2),
        );
    }

    /** "1.30" as "1.3"; at least $scale decimals. */
    private static function plain(string $number, int $scale = 0): string
    {
        $plain = BigDecimal::of($number)->strippedOfTrailingZeros();

        return ($plain->getScale() < $scale ? $plain->toScale($scale) : $plain)->toString();
    }
}
