<?php

namespace App\Domain\Pos\Shifts;

use App\Support\Money;

/**
 * Wave L (finding 6): a shift report's cash as lines a person can add up with a pencil: the opening sum, what came into
 * the drawer, what went out of it, the expected cash. Money handed to the owner or collected, and money given back to
 * a courier, stand apart from the expenses: the store did not spend them.
 *
 * Read from a report as built or as kept (a frozen Z summary): a figure an older Z lacks counts as zero. The split of
 * the cash out is read from the report's movements, so every kept Z has it. opening + IN - OUT = expected, as
 * ShiftReport counts it.
 */
final class DrawerLedger
{
    /** Lines into the drawer: key => label (the owner's messages). */
    public const IN = [
        'sales' => 'Naqd savdo',
        'repayments' => 'Qarzdan naqd',
        'deposits' => 'Bron zakladidan naqd',
        'vouchers' => 'Sertifikatdan naqd',
        'banquets' => 'Tadbir zakladidan naqd',
        'tips' => 'Naqd choy puli',
        'couriers_in' => 'Kuryerlardan olindi',
        'cash_in' => "Kassaga qo'yildi",
        // Between two shifts of one till (ofDay()): never on one shift's own report
        'count_over' => 'Sanoqda ortiqcha chiqdi',
        'between_in' => "Smenalar orasida qo'yildi",
    ];

    /** Lines out of it. */
    public const OUT = [
        'refunds' => 'Naqd qaytarildi',
        'deposit_refunds' => 'Bron zakladi qaytarildi (naqd)',
        'banquet_refunds' => 'Tadbir zakladi qaytarildi (naqd)',
        'tip_payouts' => 'Choy puli berildi',
        'expenses' => 'Kassadan chiqim',
        'couriers_out' => 'Kuryerlarga qaytarildi (xarajat emas)',
        'owner' => 'Restoran egasiga berildi, xarajat emas',
        'collection' => 'Inkassatsiya, xarajat emas',
        'count_short' => 'Sanoqda kam chiqdi',
        'between_out' => 'Smenalar orasida olindi',
    ];

    /** DayReport `cash.drawer`: the day's drawers (ofDay()). */
    public const SHAPE = 'array{opening: string, sales: string, repayments: string, deposits: string, vouchers: string, banquets: string, tips: string, couriers_in: string, cash_in: string, refunds: string, deposit_refunds: string, banquet_refunds: string, tip_payouts: string, expenses: string, couriers_out: string, owner: string, collection: string, count_over: string, between_in: string, count_short: string, between_out: string, expected: string}';

    /**
     * @param  array<string, mixed>  $report  ShiftReport::build(), or the summary a closed shift kept
     * @return array<string, Money> by the keys of SHAPE
     */
    public static function of(array $report): array
    {
        $cash = is_array($report['cash'] ?? null) ? $report['cash'] : [];
        $of = fn (string $key) => self::amount($cash[$key] ?? null);

        $moved = ['cash_in' => [], 'cash_out' => []];
        foreach (is_array($report['movements'] ?? null) ? $report['movements'] : [] as $row) {
            $type = is_array($row) ? (string) ($row['type'] ?? '') : '';
            if (isset($moved[$type])) {
                $category = (string) ($row['category'] ?? '');
                $moved[$type][$category] = ($moved[$type][$category] ?? Money::zero())->plus(self::amount($row['amount'] ?? null));
            }
        }
        $couriersIn = $moved['cash_in'][CashMovementType::COURIER_CATEGORY] ?? Money::zero();
        $couriersOut = $moved['cash_out'][CashMovementType::COURIER_CATEGORY] ?? Money::zero();
        $owner = $moved['cash_out'][CashMovementType::OWNER_CATEGORY] ?? Money::zero();
        $collection = $moved['cash_out'][CashMovementType::COLLECTION_CATEGORY] ?? Money::zero();

        return [
            'opening' => $of('opening'),
            'sales' => $of('sales'),
            'repayments' => $of('repayments'),
            'deposits' => $of('deposits'),
            'vouchers' => $of('vouchers'),
            'banquets' => $of('banquets'),
            'tips' => $of('tips'),
            'couriers_in' => $couriersIn,
            'cash_in' => $of('cash_in')->minus($couriersIn),
            'refunds' => $of('refunds'),
            'deposit_refunds' => $of('deposit_refunds'),
            'banquet_refunds' => $of('banquet_refunds'),
            'tip_payouts' => $of('tip_payouts'),
            'expenses' => $of('cash_out')->plus($of('wages'))->plus($of('purchases'))->minus($couriersOut)->minus($owner)->minus($collection),
            'couriers_out' => $couriersOut,
            'owner' => $owner,
            'collection' => $collection,
            'expected' => $of('expected'),
        ];
    }

    /**
     * The drawers of a day. The shifts of one till hand the same cash on, so it is counted once: the opening sum of the
     * till's first shift, the expected cash of its last, what came in and went out on all of them, and what changed from
     * the end of one to the start of the next: the count that did not match (`count_over`, `count_short`; the last
     * shift's own difference is its Z's) and the cash put in or taken out until the next one opened (`between_in`,
     * `between_out`). Different tills are added up. Still opening + IN - OUT = expected.
     *
     * @param  array<array-key, list<array{drawer: array<string, Money>, counted: Money|null}>>  $tills  per till its shifts, the oldest
     *         first: of() of each and what was counted at its close (null: open, or closed by force with nothing counted)
     * @return array<string, Money> by the keys of SHAPE
     */
    public static function ofDay(array $tills): array
    {
        $day = self::of([]) + array_fill_keys(['count_over', 'between_in', 'count_short', 'between_out'], Money::zero());
        $changed = function (Money $by, string $more, string $less) use (&$day): void {
            $key = $by->isNegative() ? $less : $more;
            $day[$key] = $day[$key]->plus($by->abs());
        };
        foreach ($tills as $shifts) {
            $left = null; // what the shift before this one left in the drawer
            foreach ($shifts as $index => $shift) {
                foreach ($shift['drawer'] as $key => $amount) {
                    if (($key !== 'opening' || $left === null) && ($key !== 'expected' || $index === count($shifts) - 1)) {
                        $day[$key] = $day[$key]->plus($amount);
                    }
                }
                if ($left !== null) {
                    $changed($shift['drawer']['opening']->minus($left), 'between_in', 'between_out');
                }
                $left = $shift['counted'] ?? $shift['drawer']['expected'];
                if ($index < count($shifts) - 1) {
                    $changed($left->minus($shift['drawer']['expected']), 'count_over', 'count_short');
                }
            }
        }

        return $day;
    }

    /**
     * The lines of a message between the opening sum and the expected cash: "Kirdi:" with what came in, "Chiqdi:" with
     * what went out, zero lines left out.
     *
     * @param  array<string, Money|string>  $drawer  of(), or DayReport `cash.drawer`
     * @param  callable(string): string  $money  the amount as the message writes it
     * @param  array<string, string>  $notes  text after a line's amount, by key
     * @param  list<string>  $always  keys shown at zero too
     * @return list<string>
     */
    public static function lines(array $drawer, callable $money, array $notes = [], array $always = []): array
    {
        $lines = [];
        foreach (['Kirdi:' => self::IN, 'Chiqdi:' => self::OUT] as $heading => $labels) {
            $rows = [];
            foreach ($labels as $key => $label) {
                $amount = Money::of($drawer[$key] ?? 0);
                if (!$amount->isZero() || in_array($key, $always, true)) {
                    $rows[] = $label . ': ' . $money($amount->toString()) . ($notes[$key] ?? '');
                }
            }
            if ($rows !== []) {
                array_push($lines, $heading, ...$rows);
            }
        }

        return $lines;
    }

    /**
     * The words of cash that left the drawer though the store did not spend it (handed to the owner, collected, given
     * back to a courier); null: an expense.
     */
    public static function handedOver(string $type, ?string $category): ?string
    {
        return $type !== CashMovementType::CASH_OUT->value ? null : match ($category) {
            CashMovementType::COURIER_CATEGORY => self::OUT['couriers_out'],
            CashMovementType::OWNER_CATEGORY => self::OUT['owner'],
            CashMovementType::COLLECTION_CATEGORY => self::OUT['collection'],
            default => null,
        };
    }

    private static function amount(mixed $amount): Money
    {
        return Money::of(is_numeric($amount) ? (string) $amount : 0);
    }
}
