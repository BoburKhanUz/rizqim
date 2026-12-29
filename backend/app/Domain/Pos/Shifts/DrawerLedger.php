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
        'deposits' => 'Bron avansidan naqd',
        'vouchers' => 'Sertifikatdan naqd',
        'banquets' => 'Tadbir avansidan naqd',
        'tips' => 'Naqd choy puli',
        'couriers_in' => 'Kuryerlardan olindi',
        'cash_in' => "Kassaga qo'yildi",
    ];

    /** Lines out of it. */
    public const OUT = [
        'refunds' => 'Naqd qaytarildi',
        'deposit_refunds' => 'Bron avansi qaytarildi (naqd)',
        'banquet_refunds' => 'Tadbir avansi qaytarildi (naqd)',
        'tip_payouts' => 'Choy puli berildi',
        'expenses' => 'Kassadan chiqim',
        'couriers_out' => 'Kuryerlarga qaytarildi (xarajat emas)',
        'owner' => 'Egasiga berildi, xarajat emas',
        'collection' => 'Inkassatsiya, xarajat emas',
    ];

    /** DayReport `cash.drawer`: the sum of the day's shifts. */
    public const SHAPE = 'array{opening: string, sales: string, repayments: string, deposits: string, vouchers: string, banquets: string, tips: string, couriers_in: string, cash_in: string, refunds: string, deposit_refunds: string, banquet_refunds: string, tip_payouts: string, expenses: string, couriers_out: string, owner: string, collection: string, expected: string}';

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

    private static function amount(mixed $amount): Money
    {
        return Money::of(is_numeric($amount) ? (string) $amount : 0);
    }
}
