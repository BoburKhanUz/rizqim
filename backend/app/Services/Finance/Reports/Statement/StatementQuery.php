<?php

namespace App\Services\Finance\Reports\Statement;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * T2: the statement's reads. snapshot() is ONE SQL statement over both ledgers and the store's row, so every figure
 * of a statement comes from one snapshot (under READ COMMITTED two statements could see a commit in between and the
 * statement would refuse itself for nothing). Always filtered by `store_id` explicitly, never by the tenant scope or
 * row-level security alone. Money leaves the database as text (never a float).
 *
 * The statement only groups rows by the features StatementLine::classify() reads; which line a row belongs to is
 * decided in PHP, in one place.
 */
class StatementQuery
{
    private const PAYOUT_REFERENCE_PATTERN = '^' . StatementLine::PAYOUT_REFERENCE_PREFIX . '([0-9]{1,18})$';

    /** The whole history, for finance:statement-check (timestamp bounds the ledgers never reach). */
    public const HISTORY_START = '1900-01-01 00:00:00';

    public const HISTORY_END = '9000-01-01 00:00:00';

    /** The export reads a ledger's rows this many at a time. */
    public const ROWS_CHUNK = 5000;

    /** finance:statement-check kinds no period statement reports (see diagnostics()). */
    public const BALANCE_WITHOUT_ROWS = 'balance_without_rows';

    public const NULL_CREATED_AT = 'null_created_at';

    public const CREATED_AT_BACKWARDS = 'created_at_backwards';

    /**
     * How far a row's `created_at` may disagree with its place in the ledger (hosts whose clocks differ, a row dated
     * a moment before the lock was won) before the statement refuses itself rather than date the row wrongly.
     */
    public const SKEW_SECONDS = 300;

    /**
     * A period is cut by row id, never row by row: of each ledger it holds the rows after the last row dated before
     * its start (`lo`) up to the last row dated before its end (`hi`). The rows of a store are booked under one lock
     * in id order, so a period is always an unbroken run of the chain and two neighbouring periods share exactly one
     * cut — a clock that is a second off at midnight moves a row to the neighbouring day, it can never tear the chain
     * of both days. A row dated further than SKEW_SECONDS from where it stands is reported (`order`), never moved
     * silently.
     *
     * Rows of the snapshot, each with `section`:
     *  - `group` (per account): the period's rows grouped by type, sign of amount and the links / notes the classifier
     *    reads: `n` rows, `v1` = SUM(amount), `v2` = SUM(balance_after − balance_before), `id1` = the first row's id;
     *  - `payout` (per account): the same groups of the rows that belong to a payout, per payout (`id1`);
     *  - `straddle`: payouts (`id1`) of the period that also have a row just outside it;
     *  - `bounds` (per account): `n` rows in the period, `v1` the first row's balance_before, `v2` the last row's
     *    balance_after, `v3` the balance_after of the last row before the period, `v4` the balance_before of the
     *    first row after it, `id1` the last row's id, `id2` the id of the last row before the period (`lo`);
     *  - `chain` (per account): `n` rows whose balance_before is not the previous row's balance_after, `id1` the first;
     *  - `amount` (per account): `n` rows whose amount is not their movement (a referral bonus: whose movement is not
     *    0), `id1` the first;
     *  - `order` (per account): `n` rows of the period dated SKEW_SECONDS or more after its end, `id1` the first;
     *    `id2` a row before the period dated SKEW_SECONDS or more after its start; `v1` the id of a row in or after
     *    the period that has no date at all;
     *  - `store`: `v1` wallet_balance, `v2` debt_balance of the store now.
     *
     * @return list<object{section: string, account: string|null, type: string|null, sgn: int|null, f_order: bool|null, f_payout: bool|null, f_ref: bool|null, f_net: bool|null, n: int|null, v1: string|null, v2: string|null, v3: string|null, v4: string|null, id1: int|null, id2: int|null}>
     */
    public function snapshot(int $storeId, string $startUtc, string $endUtc): array
    {
        $bindings = [];
        $bind = function (mixed ...$values) use (&$bindings): void {
            foreach ($values as $value) {
                $bindings[] = $value;
            }
        };
        $skew = "interval '" . self::SKEW_SECONDS . " seconds'";

        $ctes = [];
        foreach (StatementAccount::cases() as $account) {
            $table = $account->table();
            $cut = $this->alias($account) . 'c';

            // One pass over the store's rows in the (store_id, created_at, id) index
            $ctes[] = "{$cut} AS MATERIALIZED (
                SELECT COALESCE(MAX(id) FILTER (WHERE created_at < ?), 0) AS lo,
                       COALESCE(MAX(id) FILTER (WHERE created_at < ?), 0) AS hi,
                       MIN(id) FILTER (WHERE created_at >= ?::timestamp + {$skew}) AS late,
                       MAX(id) FILTER (WHERE created_at IS NULL) AS undated
                FROM {$table}
                WHERE {$table}.store_id = ?
            )";
            $bind($startUtc, $endUtc, $startUtc, $storeId);

            // The period's rows, materialized once. Every row after `lo` is dated at or after the start (or not at
            // all), so the date condition only lets the planner use the index: it never drops a row of the cut
            $ctes[] = "{$this->alias($account)} AS MATERIALIZED (
                SELECT {$table}.id, {$table}.type, {$table}.amount, {$table}.balance_before, {$table}.balance_after, {$table}.created_at,
                       {$this->features($account)},
                       {$this->payoutKey($table)} AS payout_key,
                       LAG({$table}.balance_after) OVER (ORDER BY {$table}.id) AS prev_after
                FROM {$table}
                {$this->payoutJoin($account)}
                WHERE {$table}.store_id = ? AND {$table}.id > (SELECT lo FROM {$cut}) AND {$table}.id <= (SELECT hi FROM {$cut})
                  AND ({$table}.created_at >= ? OR {$table}.created_at IS NULL)
            )";
            $bind(...$this->featureBindings(), ...[$storeId, $startUtc]);
        }
        $ctes[] = 'payouts AS (SELECT payout_key FROM w WHERE payout_key IS NOT NULL UNION SELECT payout_key FROM d WHERE payout_key IS NOT NULL)';

        $none = 'NULL::text, NULL::int, NULL::boolean, NULL::boolean, NULL::boolean, NULL::boolean';
        $selects = [];
        foreach (StatementAccount::cases() as $account) {
            $rows = $this->alias($account);
            $cut = $rows . 'c';
            $table = $account->table();
            $name = "'{$account->value}'::text";

            $selects[] = "SELECT 'group'::text AS section, {$name} AS account, type::text AS type, SIGN(amount)::int AS sgn, f_order, f_payout, f_ref, f_net,
                    COUNT(*)::bigint AS n, SUM(amount)::text AS v1, SUM(balance_after - balance_before)::text AS v2, NULL::text AS v3, NULL::text AS v4, MIN(id)::bigint AS id1, NULL::bigint AS id2
                FROM {$rows} GROUP BY type, SIGN(amount), f_order, f_payout, f_ref, f_net";

            $selects[] = "SELECT 'payout'::text, {$name}, type::text, SIGN(amount)::int, f_order, f_payout, f_ref, f_net,
                    COUNT(*)::bigint, SUM(amount)::text, NULL::text, NULL::text, NULL::text, payout_key, NULL::bigint
                FROM {$rows} WHERE payout_key IS NOT NULL GROUP BY type, SIGN(amount), f_order, f_payout, f_ref, f_net, payout_key";

            // A payout's rows are written in one transaction; a row of the period's payout just outside the period
            // (the transaction ran over the boundary) is looked for within a day of it, never in the whole history
            $selects[] = "SELECT DISTINCT 'straddle'::text, {$name}, {$none}, NULL::bigint, NULL::text, NULL::text, NULL::text, NULL::text, x.payout_key, NULL::bigint
                FROM (SELECT {$this->payoutKey($table)} AS payout_key FROM {$table}
                      WHERE {$table}.store_id = ?
                        AND ((created_at >= ?::timestamp - interval '1 day' AND created_at < ?::timestamp + {$skew}) OR (created_at >= ?::timestamp - {$skew} AND created_at < ?::timestamp + interval '1 day'))
                        AND NOT (id > (SELECT lo FROM {$cut}) AND id <= (SELECT hi FROM {$cut}))) x
                WHERE x.payout_key IN (SELECT payout_key FROM payouts)";
            $bind($storeId, $startUtc, $startUtc, $endUtc, $endUtc);

            // The row before the period is the row `lo`; every row after `hi` is dated at or after the end (or not at
            // all), so the first row after the period is found in the index too
            $selects[] = "SELECT 'bounds'::text, {$name}, {$none},
                    (SELECT COUNT(*) FROM {$rows})::bigint,
                    (SELECT balance_before::text FROM {$rows} ORDER BY id ASC LIMIT 1),
                    (SELECT balance_after::text FROM {$rows} ORDER BY id DESC LIMIT 1),
                    (SELECT balance_after::text FROM {$table} WHERE {$table}.store_id = ? AND id = (SELECT lo FROM {$cut})),
                    (SELECT balance_before::text FROM {$table} WHERE {$table}.store_id = ? AND id = (
                        SELECT MIN(id) FROM {$table} WHERE {$table}.store_id = ? AND (created_at >= ? OR created_at IS NULL) AND id > (SELECT hi FROM {$cut}))),
                    (SELECT MAX(id) FROM {$rows})::bigint,
                    (SELECT NULLIF(lo, 0) FROM {$cut})::bigint";
            $bind($storeId, $storeId, $storeId, $endUtc);

            $selects[] = "SELECT 'chain'::text, {$name}, {$none}, COUNT(*)::bigint, NULL::text, NULL::text, NULL::text, NULL::text, MIN(id)::bigint, NULL::bigint
                FROM {$rows} WHERE prev_after IS NOT NULL AND balance_before <> prev_after";

            $selects[] = "SELECT 'amount'::text, {$name}, {$none}, COUNT(*)::bigint, NULL::text, NULL::text, NULL::text, NULL::text, MIN(id)::bigint, NULL::bigint
                FROM {$rows}
                WHERE (type <> 'referral_bonus' AND amount <> balance_after - balance_before) OR (type = 'referral_bonus' AND balance_after <> balance_before)";

            $selects[] = "SELECT 'order'::text, {$name}, {$none},
                    (SELECT COUNT(*) FROM {$rows} WHERE created_at >= ?::timestamp + {$skew})::bigint,
                    (SELECT CASE WHEN undated > lo THEN undated END FROM {$cut})::text, NULL::text, NULL::text, NULL::text,
                    (SELECT MIN(id) FROM {$rows} WHERE created_at >= ?::timestamp + {$skew})::bigint,
                    (SELECT CASE WHEN late <= lo THEN late END FROM {$cut})::bigint";
            $bind($endUtc, $endUtc);
        }

        $selects[] = "SELECT 'store'::text, NULL::text, {$none}, NULL::bigint, wallet_balance::text, debt_balance::text, NULL::text, NULL::text, id::bigint, NULL::bigint
            FROM stores WHERE id = ?";
        $bind($storeId);

        $sql = 'WITH ' . implode(",\n", $ctes) . "\n" . implode("\nUNION ALL\n", $selects);

        /** @var list<object{section: string, account: string|null, type: string|null, sgn: int|null, f_order: bool|null, f_payout: bool|null, f_ref: bool|null, f_net: bool|null, n: int|null, v1: string|null, v2: string|null, v3: string|null, v4: string|null, id1: int|null, id2: int|null}> $rows */
        $rows = DB::select($sql, $bindings);

        return $rows;
    }

    /**
     * The period's rows of one ledger, oldest first (the export's row lists): the very rows the statement counted,
     * after `$afterId` (the last row before the period) up to `$lastId` (the statement's last row), so a row booked
     * after the statement was computed never joins a file whose totals do not count it. Read in chunks by id (keyset),
     * never as one buffered result: a period may hold a couple of hundred thousand rows.
     *
     * @return LazyCollection<int, object{id: int, type: string, amount: string, balance_before: string, balance_after: string, order_id: int|null, payout_request_id: int|null, reference_id: string|null, notes: string|null, created_at: string|null, f_order: bool, f_payout: bool, f_ref: bool, f_net: bool, order_short_code: string|null, invoice_number: string|null, performed_by_name: string|null}>
     */
    public function rows(StatementAccount $account, int $storeId, string $startUtc, int $afterId, int $lastId, bool $withPerformer): LazyCollection
    {
        $table = $account->table();
        $query = DB::table($table)
            ->leftJoin('orders', 'orders.id', '=', "{$table}.order_id")
            ->where("{$table}.store_id", $storeId)
            ->where("{$table}.id", '>', $afterId)
            ->where("{$table}.id", '<=', $lastId)
            // Implied by the cut (see snapshot()); lets the planner use the (store_id, created_at, id) index
            ->where(fn ($dated) => $dated->where("{$table}.created_at", '>=', $startUtc)->orWhereNull("{$table}.created_at"))
            ->select([
                "{$table}.id", "{$table}.type", "{$table}.order_id", "{$table}.payout_request_id", "{$table}.reference_id", "{$table}.notes", "{$table}.created_at",
                // Money as text, exactly as stored
                DB::raw("{$table}.amount::text AS amount"),
                DB::raw("{$table}.balance_before::text AS balance_before"),
                DB::raw("{$table}.balance_after::text AS balance_after"),
                'orders.short_code as order_short_code',
            ])
            // The classifier's features, computed by the same SQL as the figures
            ->selectRaw($this->features($account), $this->featureBindings());

        if ($account === StatementAccount::WALLET) {
            $query->leftJoin('payout_requests as pr', function ($join) use ($table) {
                $join->on('pr.id', '=', DB::raw($this->payoutKey($table)))->on('pr.store_id', '=', "{$table}.store_id");
            });
        }

        if ($account === StatementAccount::DEBT) {
            $query->leftJoin('subscription_invoices', 'subscription_invoices.id', '=', "{$table}.subscription_invoice_id")
                ->addSelect('subscription_invoices.number as invoice_number');
        } else {
            $query->addSelect(DB::raw('NULL::text AS invoice_number'));
        }

        if ($withPerformer) {
            $query->leftJoin('users as performers', 'performers.id', '=', "{$table}.performed_by")->addSelect('performers.name as performed_by_name');
        } else {
            $query->addSelect(DB::raw('NULL::text AS performed_by_name'));
        }

        /** @var LazyCollection<int, object{id: int, type: string, amount: string, balance_before: string, balance_after: string, order_id: int|null, payout_request_id: int|null, reference_id: string|null, notes: string|null, created_at: string|null, f_order: bool, f_payout: bool, f_ref: bool, f_net: bool, order_short_code: string|null, invoice_number: string|null, performed_by_name: string|null}> $rows */
        $rows = $query->lazyById(self::ROWS_CHUNK, "{$table}.id", 'id');

        return $rows;
    }

    /**
     * finance:statement-check: what no period statement can see, per account — a balance on the store with no ledger
     * row at all, a first row that does not start at zero, rows with no date, rows dated before the row booked before
     * them. Reads only.
     *
     * @return list<array{kind: string, account: string, row_id: int|null, detail: string}>
     */
    public function diagnostics(int $storeId): array
    {
        $findings = [];
        foreach (StatementAccount::cases() as $account) {
            $table = $account->table();
            $row = DB::selectOne("WITH r AS (
                    SELECT id, created_at, balance_before, LAG(created_at) OVER (ORDER BY id) AS prev_at
                    FROM {$table} WHERE {$table}.store_id = ?
                )
                SELECT (SELECT COUNT(*) FROM r) AS n,
                       (SELECT (balance_before <> 0) FROM r ORDER BY id ASC LIMIT 1) AS first_not_zero,
                       (SELECT id FROM r ORDER BY id ASC LIMIT 1) AS first_id,
                       (SELECT COUNT(*) FROM r WHERE created_at IS NULL) AS undated, (SELECT MIN(id) FROM r WHERE created_at IS NULL) AS undated_id,
                       (SELECT COUNT(*) FROM r WHERE created_at < prev_at) AS backwards, (SELECT MIN(id) FROM r WHERE created_at < prev_at) AS backwards_id,
                       (SELECT ({$account->balanceColumn()} <> 0) FROM stores WHERE id = ?) AS has_balance", [$storeId, $storeId]);
            if ($row === null) {
                continue;
            }

            $add = function (string $kind, ?int $rowId, string $detail) use (&$findings, $account): void {
                $findings[] = ['kind' => $kind, 'account' => $account->value, 'row_id' => $rowId, 'detail' => $detail];
            };
            if ((int) $row->n === 0 && (bool) $row->has_balance) {
                $add(self::BALANCE_WITHOUT_ROWS, null, "the store's {$account->balanceColumn()} is not zero and the ledger has no row");
            }
            if ((bool) $row->first_not_zero) {
                $add(StatementUnbalanced::PRE_LEDGER_BALANCE, (int) $row->first_id, 'the first row of the ledger does not start at zero');
            }
            if ((int) $row->undated > 0) {
                $add(self::NULL_CREATED_AT, (int) $row->undated_id, "{$row->undated} row(s) have no created_at");
            }
            if ((int) $row->backwards > 0) {
                $add(self::CREATED_AT_BACKWARDS, (int) $row->backwards_id, "{$row->backwards} row(s) are dated before the row booked before them");
            }
        }

        return $findings;
    }

    /**
     * The first and the last date any ledger row of the store carries (UTC), or null when it has no dated row.
     *
     * @return array{0: string, 1: string}|null
     */
    public function span(int $storeId): ?array
    {
        $first = null;
        $last = null;
        foreach (StatementAccount::cases() as $account) {
            $table = $account->table();
            $row = DB::selectOne("SELECT MIN(created_at)::text AS first_at, MAX(created_at)::text AS last_at FROM {$table} WHERE {$table}.store_id = ?", [$storeId]);
            if ($row === null || $row->first_at === null) {
                continue;
            }
            $first = $first === null ? (string) $row->first_at : min($first, (string) $row->first_at);
            $last = $last === null ? (string) $row->last_at : max($last, (string) $row->last_at);
        }

        return $first === null || $last === null ? null : [$first, $last];
    }

    /**
     * The features StatementLine::classify() reads, as SQL over a ledger's row (and, on the wallet, its payout request
     * joined as `pr`): one definition for the figures and for the file's rows.
     *
     *  - f_order: the row carries its order — or, when the order row was deleted (the foreign key sets order_id to
     *    null), the note LedgerService writes for a platform-collected order's money;
     *  - f_payout: the row belongs to a payout (the link, or the reference that survives the request's deletion);
     *  - f_ref: a legacy store-paid referral reward;
     *  - f_net (wallet): the netted part of a payout. Read from the payout request (`netted_amount` against
     *    `transferred_amount`) whenever the two differ and the row is one of them; the note decides only when the
     *    request is gone, was never completed, or split the payout in two equal parts.
     */
    private function features(StatementAccount $account): string
    {
        $table = $account->table();
        $net = $account === StatementAccount::WALLET
            ? "CASE WHEN pr.netted_amount IS NOT NULL AND pr.transferred_amount IS NOT NULL AND pr.netted_amount <> pr.transferred_amount
                         AND -{$table}.amount IN (pr.netted_amount, pr.transferred_amount)
                    THEN -{$table}.amount = pr.netted_amount
                    ELSE COALESCE({$table}.notes LIKE ?, false) END"
            : 'COALESCE(false AND ?::text IS NULL, false)';

        return "({$table}.order_id IS NOT NULL OR COALESCE({$table}.notes LIKE ?, false)) AS f_order,
                ({$table}.payout_request_id IS NOT NULL OR COALESCE({$table}.reference_id LIKE ?, false)) AS f_payout,
                COALESCE({$table}.notes LIKE ?, false) AS f_ref,
                {$net} AS f_net";
    }

    /**
     * @return list<string>
     */
    private function featureBindings(): array
    {
        return [StatementLine::orderPaymentNoteLike(), StatementLine::PAYOUT_REFERENCE_PREFIX . '%', StatementLine::referralNoteLike(), StatementLine::nettedNoteLike()];
    }

    private function payoutKey(string $table): string
    {
        return "COALESCE({$table}.payout_request_id, NULLIF(substring({$table}.reference_id from '" . self::PAYOUT_REFERENCE_PATTERN . "'), '')::bigint)";
    }

    private function payoutJoin(StatementAccount $account): string
    {
        $table = $account->table();

        return $account === StatementAccount::WALLET
            ? "LEFT JOIN payout_requests pr ON pr.id = {$this->payoutKey($table)} AND pr.store_id = {$table}.store_id"
            : '';
    }

    public static function timestamp(CarbonInterface $moment): string
    {
        return $moment->copy()->utc()->format('Y-m-d H:i:s');
    }

    private function alias(StatementAccount $account): string
    {
        return $account === StatementAccount::WALLET ? 'w' : 'd';
    }
}
