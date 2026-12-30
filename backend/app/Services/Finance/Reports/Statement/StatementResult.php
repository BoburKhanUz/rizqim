<?php

namespace App\Services\Finance\Reports\Statement;

/**
 * T2: a computed, balanced statement (StoreStatementService::build). Immutable; every amount is a decimal string
 * with two decimals exactly as the ledgers hold it (never a float, never a Money object in an array).
 *
 * toArray() is what both API endpoints answer and what the export writes: the screens add nothing of their own.
 */
final class StatementResult
{
    private const ACCOUNT = 'array{opening: string, closing: string, movement: string, rows_count: int, lines: list<array{key: \\App\\Services\\Finance\\Reports\\Statement\\StatementLine, label: string, amount: string, count: int}>}';

    private const BODY = 'period: array{from: string, to: string, timezone: string, is_open: bool, generated_at: string}, '
        . 'accounts: array{wallet: ' . self::ACCOUNT . ', debt: ' . self::ACCOUNT . '}, '
        . 'summary: list<array{key: \\App\\Services\\Finance\\Reports\\Statement\\StatementSummaryRow, label: string, amount: string, net_effect: string}>, '
        . 'net: array{opening: string, closing: string, change: string}, '
        . 'info: ' . StatementInfoBlock::SHAPE . ', '
        . 'checks: array{balanced: true}';

    /** GET /owner/finance/statement */
    public const SHAPE = 'array{store: array{id: int, name: string, legal_name: string|null, tax_number: string|null}, ' . self::BODY . '}';

    /** GET /admin/finance/stores/{id}/statement */
    public const ADMIN_SHAPE = 'array{store: array{id: int, name: string, legal_name: string|null, tax_number: string|null, status: string}, ' . self::BODY
        . ', platform: array{referral_bonus: array{amount: string, count: int}}}';

    /**
     * @param  array{id: int, name: string, legal_name: string|null, tax_number: string|null, status: string}  $store
     * @param  array{from: string, to: string, timezone: string, is_open: bool, generated_at: string}  $period
     * @param  array{start: string, end: string}  $bounds  the period as UTC timestamps, [start, end); the rows themselves are
     *                                                    cut by id: after `after_id` up to `last_id` of each account
     * @param  array<string, array{opening: string, closing: string, movement: string, rows_count: int, platform_rows: int, after_id: int, last_id: int|null, lines: array<string, array{amount: string, count: int}>}>  $accounts  by StatementAccount value; lines by StatementLine value
     * @param  list<array{key: StatementSummaryRow, amount: string, net_effect: string}>  $summary
     * @param  array{opening: string, closing: string, change: string}  $net
     * @param  array{delivered_count: int, revenue: string, platform_collected: string, store_collected: string, by_method: list<array{method: string, collected_by: string, count: int, amount: string}>, discounts: string, delivery_fees: string, partially_refunded: string}  $info
     * @param  array{amount: string, count: int}  $referralBonus  the platform's referral bonuses on this store's orders (never the store's money)
     */
    public function __construct(
        public readonly array $store,
        public readonly array $period,
        public readonly array $bounds,
        public readonly array $accounts,
        public readonly array $summary,
        public readonly array $net,
        public readonly array $info,
        public readonly array $referralBonus,
    ) {}

    public function line(StatementLine $line): string
    {
        $account = $line->account();

        return $account === null ? '0.00' : ($this->accounts[$account->value]['lines'][$line->value]['amount'] ?? '0.00');
    }

    public function lineCount(StatementLine $line): int
    {
        $account = $line->account();

        return $account === null ? 0 : ($this->accounts[$account->value]['lines'][$line->value]['count'] ?? 0);
    }

    public function summaryAmount(StatementSummaryRow $row): string
    {
        foreach ($this->summary as $entry) {
            if ($entry['key'] === $row) {
                return $entry['amount'];
            }
        }

        return '0.00';
    }

    /**
     * How many rows the row list of an account holds: the store never sees the platform's referral bonus rows.
     */
    public function rowsCount(StatementAccount $account, bool $admin): int
    {
        $data = $this->accounts[$account->value];

        return $admin ? $data['rows_count'] : $data['rows_count'] - $data['platform_rows'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(bool $admin = false): array
    {
        $has = fn (StatementLine $line): bool => !$line->isDeliveryService() || $this->lineCount($line) > 0;
        $accounts = [];
        foreach (StatementAccount::cases() as $account) {
            $data = $this->accounts[$account->value];
            $accounts[$account->value] = [
                'opening' => $data['opening'],
                'closing' => $data['closing'],
                'movement' => $data['movement'],
                'rows_count' => $this->rowsCount($account, $admin),
                'lines' => array_map(fn (StatementLine $line) => [
                    'key' => $line->value,
                    'label' => $line->label(),
                    'amount' => $data['lines'][$line->value]['amount'] ?? '0.00',
                    'count' => $data['lines'][$line->value]['count'] ?? 0,
                ], array_values(array_filter(StatementLine::shownFor($account), $has))),
            ];
        }

        $store = $this->store;
        if (!$admin) {
            unset($store['status']);
        }

        return [
            'store' => $store,
            'period' => $this->period,
            'accounts' => $accounts,
            'summary' => array_map(fn (array $row) => [
                'key' => $row['key']->value,
                'label' => $row['key']->label(),
                'amount' => $row['amount'],
                'net_effect' => $row['net_effect'],
            ], array_values(array_filter($this->summary, fn (array $row) => array_filter($row['key']->lines(), $has) !== []))),
            'net' => $this->net,
            'info' => $this->info,
            'checks' => ['balanced' => true],
        ] + ($admin ? ['platform' => ['referral_bonus' => $this->referralBonus]] : []);
    }
}
