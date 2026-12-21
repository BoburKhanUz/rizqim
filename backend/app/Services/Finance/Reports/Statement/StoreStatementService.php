<?php

namespace App\Services\Finance\Reports\Statement;

use App\Models\Store;
use App\Support\Money;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * T2 (docs/ANALYTICS_PLAN.md 4.5, docs/BILLING.md "Davr akti"): a store's money statement for a period — a pure read
 * of the two ledgers (wallet: store_wallet_transactions, debt: store_transactions). It never recomputes money from
 * orders and never writes.
 *
 * Period: the days `from`..`to` of the store's timezone, [from 00:00, to + 1 day 00:00) compared in UTC; a row belongs
 * to the period its `created_at` falls in (the day the money moved). The cut itself is a row id (the last row dated
 * before the boundary), so a period is always an unbroken run of the ledger: see StatementQuery::snapshot(). Per account: opening, the period's lines
 * (StatementLine), closing. A statement that does not prove itself is refused (StatementUnbalanced), never shown:
 *
 *  - balance: opening + the period's movements = closing;
 *  - partition: every row falls in a known line;
 *  - chain: every row starts where the previous one ended, also across the period's start;
 *  - amount: a row's amount is its movement (a platform referral bonus: its movement is 0);
 *  - netting_mirror: the netted part of each payout left the wallet and paid the debt by the same amount;
 *  - live_balance: with no row after the period, the closing balance is the store's balance now;
 *  - pre_ledger_balance: an account's first row starts at zero (a balance older than the ledger is proven by nothing);
 *  - chronology: no row is dated far from its place in the ledger (the period is cut by row id, StatementQuery);
 *  - net: the summary rows add up to the change of the net position (wallet − debt).
 *
 * No rounding anywhere: the ledgers hold two decimals, the statement only adds and subtracts them (App\Support\Money).
 */
class StoreStatementService
{
    public const MAX_DAYS = 366;

    /**
     * A period stays open this long after its last day ended: a row dated 23:59:59 may still be committing (its
     * transaction waits for the store's ledger lock), and a statement read at 00:00:01 must not call itself final.
     */
    public const OPEN_GRACE_SECONDS = 600;

    public function __construct(
        private readonly StatementQuery $query,
        private readonly StatementInfoBlock $info,
    ) {}

    /**
     * @param  string  $from  first day, YYYY-MM-DD, of the store's timezone
     * @param  string  $to  last day (included)
     *
     * @throws StatementUnbalanced
     */
    public function build(Store $store, string $from, string $to, ?CarbonInterface $now = null): StatementResult
    {
        $timezone = StoreTimezone::of($store);
        $first = self::day($from, $timezone);
        $last = self::day($to, $timezone);
        $now = CarbonImmutable::instance($now ?? now());
        $start = $first->startOfDay()->utc();
        $end = $last->addDay()->startOfDay()->utc();

        [$accounts, $summary, $net, $referralBonus, $violations] = $this->compute((int) $store->id, StatementQuery::timestamp($start), StatementQuery::timestamp($end));
        if ($violations !== []) {
            throw new StatementUnbalanced((int) $store->id, $violations);
        }

        return new StatementResult(
            store: [
                'id' => (int) $store->id,
                'name' => (string) $store->name,
                'legal_name' => $store->legal_name !== null && $store->legal_name !== '' ? (string) $store->legal_name : null,
                'tax_number' => $store->tax_number !== null && $store->tax_number !== '' ? (string) $store->tax_number : null,
                'status' => (string) ($store->status->value ?? $store->status),
            ],
            period: [
                'from' => $first->format('Y-m-d'),
                'to' => $last->format('Y-m-d'),
                'timezone' => $timezone,
                // The period's last day has not ended (or ended a moment ago: OPEN_GRACE_SECONDS): rows may still join it
                'is_open' => $end->addSeconds(self::OPEN_GRACE_SECONDS)->greaterThan($now),
                'generated_at' => $now->utc()->toIso8601String(),
            ],
            bounds: ['start' => StatementQuery::timestamp($start), 'end' => StatementQuery::timestamp($end)],
            accounts: $accounts,
            summary: $summary,
            net: $net,
            info: $this->info->build($store, $first, $last),
            referralBonus: $referralBonus,
        );
    }

    /**
     * finance:statement-check: the invariants over the store's whole history, without building a statement.
     *
     * @return list<array{invariant: string, account: string|null, row_id: int|null, detail: string}>  empty: the ledgers prove themselves
     */
    public function verifyHistory(int $storeId): array
    {
        return $this->compute($storeId, StatementQuery::HISTORY_START, StatementQuery::HISTORY_END)[4];
    }

    /**
     * The invariants over the days `from`..`to` of the store's timezone (the period a statement was refused for),
     * without building a statement. An unreadable day is no period: nothing to verify.
     *
     * @return list<array{invariant: string, account: string|null, row_id: int|null, detail: string}>
     */
    public function verifyDays(Store $store, string $from, string $to): array
    {
        $timezone = StoreTimezone::of($store);
        try {
            $start = self::day($from, $timezone)->startOfDay()->utc();
            $end = self::day($to, $timezone)->addDay()->startOfDay()->utc();
        } catch (\Throwable) {
            return [];
        }

        return $this->verifyPeriod((int) $store->id, $start, $end);
    }

    /**
     * finance:statement-check: the invariants over one period given as UTC timestamps, [start, end).
     *
     * @return list<array{invariant: string, account: string|null, row_id: int|null, detail: string}>
     */
    public function verifyPeriod(int $storeId, CarbonInterface $start, CarbonInterface $end): array
    {
        return $this->compute($storeId, StatementQuery::timestamp($start), StatementQuery::timestamp($end))[4];
    }

    /**
     * @return array{
     *   0: array<string, array{opening: string, closing: string, movement: string, rows_count: int, platform_rows: int, after_id: int, last_id: int|null, lines: array<string, array{amount: string, count: int}>}>,
     *   1: list<array{key: StatementSummaryRow, amount: string, net_effect: string}>,
     *   2: array{opening: string, closing: string, change: string},
     *   3: array{amount: string, count: int},
     *   4: list<array{invariant: string, account: string|null, row_id: int|null, detail: string}>
     * }
     */
    private function compute(int $storeId, string $startUtc, string $endUtc): array
    {
        $violations = [];
        $violate = function (string $invariant, ?StatementAccount $account, ?int $rowId, string $detail) use (&$violations): void {
            $violations[] = ['invariant' => $invariant, 'account' => $account?->value, 'row_id' => $rowId, 'detail' => $detail];
        };

        /** @var array<string, array<string, array{amount: Money, movement: Money, count: int, first_id: int|null}>> $lines */
        $lines = [];
        /** @var array<string, array{n: int, first_before: string|null, last_after: string|null, prev_after: string|null, next_before: string|null, last_id: int|null, after_id: int|null}> $bounds */
        $bounds = [];
        /** @var array<string, array{wallet: Money, debt: Money}> $payouts by payout id */
        $payouts = [];
        $straddling = [];
        $live = null;

        foreach ($this->query->snapshot($storeId, $startUtc, $endUtc) as $row) {
            $account = $row->account !== null ? StatementAccount::from($row->account) : null;

            switch ($row->section) {
                case 'group':
                case 'payout':
                    if ($account === null) {
                        break;
                    }
                    $line = StatementLine::classify($account, (string) $row->type, (int) $row->sgn, (bool) $row->f_order, (bool) $row->f_payout, (bool) $row->f_ref, (bool) $row->f_net);
                    if ($row->section === 'payout') {
                        $side = match ($line) {
                            StatementLine::WALLET_PAYOUT_NETTING => 'wallet',
                            StatementLine::DEBT_PAYOUT_NETTING => 'debt',
                            default => null,
                        };
                        if ($side !== null) {
                            $payouts[(string) $row->id1] ??= ['wallet' => Money::zero(), 'debt' => Money::zero()];
                            $payouts[(string) $row->id1][$side] = $payouts[(string) $row->id1][$side]->plus((string) $row->v1);
                        }
                        break;
                    }
                    $entry = $lines[$account->value][$line->value] ?? ['amount' => Money::zero(), 'movement' => Money::zero(), 'count' => 0, 'first_id' => null];
                    $lines[$account->value][$line->value] = [
                        'amount' => $entry['amount']->plus((string) $row->v1),
                        'movement' => $entry['movement']->plus((string) $row->v2),
                        'count' => $entry['count'] + (int) $row->n,
                        'first_id' => $entry['first_id'] === null ? (int) $row->id1 : min($entry['first_id'], (int) $row->id1),
                    ];
                    break;

                case 'straddle':
                    $straddling[(string) $row->id1] = true;
                    break;

                case 'bounds':
                    if ($account !== null) {
                        $bounds[$account->value] = [
                            'n' => (int) $row->n,
                            'first_before' => $row->v1,
                            'last_after' => $row->v2,
                            'prev_after' => $row->v3,
                            'next_before' => $row->v4,
                            'last_id' => $row->id1 !== null ? (int) $row->id1 : null,
                            'after_id' => $row->id2 !== null ? (int) $row->id2 : null,
                        ];
                    }
                    break;

                case 'chain':
                    if ((int) $row->n > 0) {
                        $violate(StatementUnbalanced::CHAIN, $account, (int) $row->id1, "{$row->n} row(s) do not start at the balance the previous row ended at");
                    }
                    break;

                case 'amount':
                    if ((int) $row->n > 0) {
                        $violate(StatementUnbalanced::AMOUNT, $account, (int) $row->id1, "{$row->n} row(s) whose amount is not their balance movement");
                    }
                    break;

                case 'order':
                    if ((int) $row->n > 0) {
                        $violate(StatementUnbalanced::CHRONOLOGY, $account, (int) $row->id1, "{$row->n} row(s) of the period are dated after its end");
                    } elseif ($row->id2 !== null) {
                        $violate(StatementUnbalanced::CHRONOLOGY, $account, (int) $row->id2, 'a row dated inside or after the period was booked before the last row dated before it');
                    } elseif ($row->v1 !== null) {
                        $violate(StatementUnbalanced::CHRONOLOGY, $account, (int) $row->v1, 'a row in or after the period has no created_at');
                    }
                    break;

                case 'store':
                    $live = [StatementAccount::WALLET->value => (string) $row->v1, StatementAccount::DEBT->value => (string) $row->v2];
                    break;
            }
        }

        $accounts = [];
        foreach (StatementAccount::cases() as $account) {
            $bound = $bounds[$account->value] ?? ['n' => 0, 'first_before' => null, 'last_after' => null, 'prev_after' => null, 'next_before' => null, 'last_id' => null, 'after_id' => null];
            $accountLines = $lines[$account->value] ?? [];

            // Opening: where the period's first row started; with no row in the period, where the last row before it
            // ended; with none before either, where the first row after it starts (nothing had moved yet); else zero
            $opening = Money::of($bound['first_before'] ?? $bound['prev_after'] ?? $bound['next_before'] ?? '0');
            $closing = $bound['last_after'] !== null ? Money::of($bound['last_after']) : $opening;

            $movement = Money::zero();
            foreach ($accountLines as $entry) {
                $movement = $movement->plus($entry['movement']);
            }

            // I2: nothing the statement cannot name
            $other = $accountLines[StatementLine::OTHER->value] ?? null;
            if ($other !== null && $other['count'] > 0) {
                $violate(StatementUnbalanced::PARTITION, $account, $other['first_id'], "{$other['count']} row(s) of a type or shape no statement line covers");
            }
            // I3 across the period's start: the first row continues the last row before the period
            if ($bound['first_before'] !== null && $bound['prev_after'] !== null && !Money::of($bound['first_before'])->equals($bound['prev_after'])) {
                $violate(StatementUnbalanced::CHAIN, $account, null, "the period's first row does not start at the balance the last row before the period ended at");
            }
            // No row before the period: its opening balance is where the account's first row starts (in the period or
            // after it), and nothing proves a balance older than the ledger — it must be zero
            if ($bound['after_id'] === null && !$opening->isZero()) {
                $violate(StatementUnbalanced::PRE_LEDGER_BALANCE, $account, null, "the account's first row does not start at zero");
            }
            // I1
            if (!$opening->plus($movement)->equals($closing)) {
                $violate(StatementUnbalanced::BALANCE, $account, null, 'opening + movements is not the closing balance');
            }
            // I6: no row after the period, so the closing balance is the store's balance in the same snapshot
            if ($bound['next_before'] === null) {
                if ($live === null) {
                    $violate(StatementUnbalanced::LIVE_BALANCE, $account, null, 'the store row was not found');
                } elseif (!$closing->equals($live[$account->value])) {
                    $violate(StatementUnbalanced::LIVE_BALANCE, $account, $bound['last_id'], "the closing balance is not the store's {$account->balanceColumn()}");
                }
            }

            $shown = [];
            foreach (StatementLine::shownFor($account) as $line) {
                $entry = $accountLines[$line->value] ?? null;
                $shown[$line->value] = ['amount' => ($entry['amount'] ?? Money::zero())->toString(), 'count' => $entry['count'] ?? 0];
            }

            $accounts[$account->value] = [
                'opening' => $opening->toString(),
                'closing' => $closing->toString(),
                'movement' => $movement->toString(),
                'rows_count' => $bound['n'],
                'platform_rows' => $accountLines[StatementLine::PLATFORM_REFERRAL_BONUS->value]['count'] ?? 0,
                'after_id' => $bound['after_id'] ?? 0,
                'last_id' => $bound['last_id'],
                'lines' => $shown,
            ];
        }

        // I5: a payout whose rows all fall in the period nets the same amount on both sides
        ksort($payouts);
        foreach ($payouts as $payoutId => $sides) {
            if (!isset($straddling[$payoutId]) && !$sides['wallet']->equals($sides['debt'])) {
                $violate(StatementUnbalanced::NETTING_MIRROR, null, null, "payout #{$payoutId}: the netted part of the wallet is not what paid the debt");
            }
        }

        // The summary: wallet lines minus debt lines of each row (signed ledger sums; + = in the store's favour)
        $amountOf = fn (StatementLine $line): Money => Money::of($accounts[(string) $line->account()?->value]['lines'][$line->value]['amount'] ?? '0');
        $summary = [];
        $effects = Money::zero();
        foreach (StatementSummaryRow::cases() as $summaryRow) {
            $effect = Money::zero();
            $debtSide = Money::zero();
            foreach ($summaryRow->lines() as $line) {
                if ($line->account() === StatementAccount::WALLET) {
                    $effect = $effect->plus($amountOf($line));
                } else {
                    $effect = $effect->minus($amountOf($line));
                    $debtSide = $debtSide->minus($amountOf($line));
                }
            }
            $summary[] = [
                'key' => $summaryRow,
                // A transfer is shown as what it paid off the debt; its two sides cancel in the net position
                'amount' => ($summaryRow->isTransfer() ? $debtSide : $effect)->toString(),
                'net_effect' => $effect->toString(),
            ];
            $effects = $effects->plus($effect);
        }

        $wallet = $accounts[StatementAccount::WALLET->value];
        $debt = $accounts[StatementAccount::DEBT->value];
        $netOpening = Money::of($wallet['opening'])->minus($debt['opening']);
        $netClosing = Money::of($wallet['closing'])->minus($debt['closing']);
        $net = [
            'opening' => $netOpening->toString(),
            'closing' => $netClosing->toString(),
            'change' => $netClosing->minus($netOpening)->toString(),
        ];
        // I8 (follows from I1 and I2; kept as a guard on the summary's own arithmetic)
        if ($violations === [] && !$effects->equals($net['change'])) {
            $violate(StatementUnbalanced::NET, null, null, 'the summary rows do not add up to the change of the net position');
        }

        $bonus = $lines[StatementAccount::DEBT->value][StatementLine::PLATFORM_REFERRAL_BONUS->value] ?? null;

        return [
            $accounts,
            $summary,
            $net,
            ['amount' => ($bonus['amount'] ?? Money::zero())->toString(), 'count' => $bonus['count'] ?? 0],
            $violations,
        ];
    }

    private static function day(string $date, string $timezone): CarbonImmutable
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);
        if (!$day instanceof CarbonImmutable) {
            throw new \InvalidArgumentException("Not a YYYY-MM-DD date: {$date}");
        }

        return $day;
    }
}
