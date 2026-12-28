<?php

namespace App\Services\Order;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds orders by their number as people read and type it (GET /staff/orders?q=): the start of it, in any case, a
 * marketplace order's `ORD-` with or without the prefix and the dash. The families of numbers: Order::drawShortCode
 * (`ORD-AB12CD`, `POSAB12CD`) and Order::generateShortCode (`A1B2C3D`, and older shorter ones).
 */
final class OrderCodeSearch
{
    private const MARKETPLACE = 'ORD';

    /** A whole number of today's families, not the start of one. */
    private const WHOLE = '/^(?:ORD-[A-Z0-9]{6}|POS[A-Z0-9]{6}|A[0-9A-F]{6})(?:[A-Z0-9]{2})?$/D';

    /**
     * The whole number $typed is, if it is one (validated by the caller: letters and digits, one dash; the families
     * differ in length, so it is one at most). The order that has it is what was looked for: it comes first, asked of the
     * unique index of the numbers alone. It is not the only answer: after ten taken draws a number is two characters
     * longer, and begins with somebody else's.
     */
    public static function whole(string $typed): ?string
    {
        return array_values(array_filter(self::starts($typed), fn (string $start) => preg_match(self::WHOLE, $start) === 1))[0] ?? null;
    }

    /**
     * Narrows $query to the orders whose number begins with $typed, without the one of whole(). Nothing in it is a wildcard
     * of LIKE. The start is compared along the store's own index, newest first, as the list is read anyway.
     *
     * @param  Builder<Order>  $query
     */
    public static function narrow(Builder $query, string $typed): void
    {
        $whole = self::whole($typed);
        $query->when($whole !== null, fn (Builder $query) => $query->where('orders.short_code', '<>', $whole))->where(function (Builder $query) use ($typed) {
            foreach (self::starts($typed) as $start) {
                $query->orWhere('orders.short_code', 'like', $start . '%');
            }
        });
    }

    /**
     * What a number may begin with for $typed to be its start: as typed, and as a marketplace order's.
     *
     * @return list<string>
     */
    private static function starts(string $typed): array
    {
        $typed = strtoupper(ltrim($typed, '#'));
        $plain = str_replace('-', '', $typed);
        if (str_starts_with($typed, self::MARKETPLACE . '-')) {
            return [$typed];
        }
        $starts = [$plain, self::MARKETPLACE . '-' . $plain];
        if (str_starts_with($plain, self::MARKETPLACE)) {
            $starts[] = self::MARKETPLACE . '-' . substr($plain, strlen(self::MARKETPLACE));
        }

        return array_values(array_unique($starts));
    }
}
