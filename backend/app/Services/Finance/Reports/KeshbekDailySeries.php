<?php

namespace App\Services\Finance\Reports;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 18: the keshbek liability by day (keshbek_daily_snapshots), beside the month report
 * (KeshbekLiabilityReport). One row per closed Asia/Tashkent day (MonthlyRevenueReport::timezoneName):
 *
 * - the day's movements — issued, clawed_back, legacy_store_paid, redeemed (the month report's `spent`), returned —
 *   from KeshbekLiabilityReport::dailyMovements: the month report's own rows and SQL, grouped by day, so the days of a
 *   month add up to that month's report. Transfers between accounts are no movement (net 0) and have no column;
 * - `liability`: SUM(users.balance) at the day's end — every balance, the debts after a clawback included (the month
 *   report's `live` / `closing`; with the positive balances alone the day check could not hold) — and `holders`, the
 *   customers with a positive balance.
 *
 * How a row gets its liability:
 * - measured (`backfilled` false): the latest closed day (yesterday), when a run first writes it: the live sum at the
 *   run − the movements since the day's end, both of one REPEATABLE READ READ ONLY snapshot (the month report's
 *   method), exact whenever the run is. `holders` is the live count at the run, so it is the day's only when the run
 *   is right after the day's end (the nightly job at 00:07 and its retries): a run later than
 *   HOLDERS_WINDOW_SECONDS after it (review K4: the 06:07 schedule after a failed night, the backfill by hand) stores
 *   HOLDERS_UNKNOWN (the column is NOT NULL) and read() gives null, as for a backfilled day. Never rewritten
 *   afterwards: it is what the balances were, whatever the ledgers say later;
 * - backfilled (`backfilled` true): any earlier day without a measured row, computed afterwards from the day after
 *   it: liability(d) = liability(d+1) − net movement(d+1). `holders` is 0 (who held what on a past day is not
 *   recorded; read() gives null). A day the nightly job missed is filled in this way by the next run.
 *
 * Every run (refresh) restates the movement columns of every stored day from the ledgers as they are now, in one
 * grouped pass: a movement dated back (the keshbek payment row written at the refund of a legacy order, spent at the
 * order's placing: KeshbekLiabilityReport, owner decision B) reaches its day's row at the next run, exactly as it
 * reaches the month report. So after each run: the stored days of a month add up to that month's report.
 *
 * The day check (read): unexplained(d) = liability(d) − [liability(d−1) + issued − clawed_back + legacy_store_paid −
 * redeemed + returned − erased]: 0.00 while every balance change is recorded. It can only show between measured rows: the day
 * after a backfilled day is 0 by construction, and a balance change without a record made in days that were
 * backfilled shows on the first backfilled day after a measured one (or nowhere, before the first measured row) —
 * `backfilled_from` tells the screen from which day the check means something. Even between measured rows the day is
 * the day the change was MEASURED, not made: a balance edited after midnight but before that night's run (00:00–00:07)
 * is in the liability the run measures for the day just closed, and shows on that day.
 *
 * The first day a series can have is the platform's first day (firstDay(): the day of its first user or order), also
 * for the backfill: a payload time is any ISO 8601 time, and a movement dated to the year 1900 by one must not make a
 * row per day since. Such a movement is in no stored day (the month report still counts it in its own month).
 *
 * Written with the query builder only (inserts and per-day updates), in one transaction under an advisory lock: a run
 * repeated or run next to another writes the same rows. The ledgers are read BEFORE the lock is taken (a read-only
 * snapshot cannot wait for a lock and then write; the stored rows are read under the lock): of two runs side by side
 * the second may write from a snapshot older than the first one's — at most the movement columns of a day (and the
 * liabilities backfilled from it) one run behind. The next run restates every stored day from the ledgers, so it
 * heals itself, and a measured liability is never rewritten. No personal data; not under row-level security; the writers are the queue
 * and the console (the login role).
 */
class KeshbekDailySeries
{
    public const TABLE = 'keshbek_daily_snapshots';

    /** GET /admin/finance/reports/keshbek/daily, `data` (AdminFinanceReportController::keshbekDaily). */
    public const SHAPE = 'array{period: array{from: string, to: string, days: int, timezone: string, basis: \App\Enums\ReportBasis}, backfilled_from: string|null, computed_at: string|null, '
        . 'days: list<array{date: string, liability: string, holders: int|null, issued: string, clawed_back: string, legacy_store_paid: string, redeemed: string, returned: string, erased: string, unexplained: string|null, backfilled: bool}>}';

    /** The longest range read() serves. */
    public const MAX_DAYS = 366;

    /** Review K1: the days the endpoint accepts (Y-m-d); nothing is stored outside them. */
    public const FIRST_DAY = '2020-01-01';

    public const LAST_DAY = '2100-12-31';

    /**
     * Review K4: a run measures `holders` only when it starts at most this long after the day's end (the 00:07 run
     * and its retries); later the live count is another day's.
     */
    public const HOLDERS_WINDOW_SECONDS = 3600;

    /** `holders` of a measured row whose holders were not measured (the column is NOT NULL): read() gives null. */
    public const HOLDERS_UNKNOWN = -1;

    /** The movement columns of a row; `erased` (Phase 9): KeshbekLiabilityReport::ERASED_REASONS */
    private const MOVEMENTS = ['issued', 'clawed_back', 'legacy_store_paid', 'redeemed', 'returned', 'erased'];

    private const INSERT_CHUNK = 500;

    public function __construct(private readonly KeshbekLiabilityReport $report) {}

    /** The report's zone: the days are its days. */
    public static function timezone(): string
    {
        return MonthlyRevenueReport::timezoneName();
    }

    /** The latest closed day (Y-m-d): yesterday in timezone(). */
    public static function lastClosedDay(): string
    {
        return CarbonImmutable::now(self::timezone())->subDay()->format('Y-m-d');
    }

    /**
     * [start, end) of the days $from..$to as timestamps in the app's time zone, the way
     * MonthlyRevenueReport::monthBounds gives a month's.
     *
     * @return array{0: string, 1: string}
     */
    public static function bounds(string $from, string $to): array
    {
        $appTz = (string) config('app.timezone');
        $day = fn (string $date) => CarbonImmutable::createFromFormat('!Y-m-d', $date, self::timezone());

        return [
            $day($from)->setTimezone($appTz)->format('Y-m-d H:i:s'),
            $day($to)->addDay()->setTimezone($appTz)->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Bring the series up to the latest closed day (the class comment): yesterday's row is measured if it is not there
     * yet, missing earlier days are backfilled, every stored day's movements are restated.
     *
     * The nightly job calls it bare: from the first stored day (an empty table: yesterday alone). The backfill
     * (`analytics:keshbek-backfill`) passes $backfill: the series is extended back to $from, or to the day of the
     * first keshbek movement when $from is null or earlier than that (the days before it have nothing to show) — and
     * never before the platform's first day (firstDay()).
     * $dryRun computes and counts, writes nothing.
     *
     * @return array{from: string, to: string, inserted: int, updated: int, unchanged: int, backfilled: int}
     */
    public function refresh(bool $backfill = false, ?string $from = null, bool $dryRun = false): array
    {
        $to = self::lastClosedDay();
        $read = $this->snapshot($to, $backfill, $from);

        return DB::transaction(function () use ($read, $to, $dryRun) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::TABLE]);

            return $this->write($read, $to, $dryRun);
        });
    }

    /**
     * Everything a run reads from the ledgers and the balances, in one snapshot (KeshbekLiabilityReport::build's
     * rule: SET TRANSACTION only as the outermost transaction's first statement).
     *
     * @return array{from: string, days: array<string, array<string, Money>>, liability: Money, holders: int} `holders`: HOLDERS_UNKNOWN when the run is too late to count them
     */
    private function snapshot(string $to, bool $backfill, ?string $from): array
    {
        return DB::transaction(function () use ($to, $backfill, $from) {
            if (DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            }

            $stored = DB::table(self::TABLE)->where('date', '<=', $to)->min('date');
            $first = $stored === null ? $to : (string) $stored;
            [$dayStart, $end] = self::bounds($to, $to);

            if ($backfill) {
                // Unbounded below: the first day with a movement is where a series can start
                $days = $this->report->dailyMovements(null, $end);
                $firstMovement = array_key_first($days) ?? $to;
                $first = min($first, max($from ?? $firstMovement, $firstMovement, $this->firstDay() ?? $to));
            } else {
                $days = $this->report->dailyMovements(self::bounds($first, $first)[0], $end);
            }
            $first = min($first, $to);

            // The anchor: what the balances were at the end of $to = what they are now − what moved since
            $since = $this->report->movements($dayStart, $end);
            $after = KeshbekLiabilityReport::net($since['issued']['after'], $since['clawed_back']['after'], $since['legacy_store_paid']['after'], $since['spent']['after'], $since['returned']['after'], $since['erased']['after']);
            $live = DB::table('users')->selectRaw('COALESCE(SUM(balance), 0) AS total, COUNT(CASE WHEN balance > 0 THEN 1 END) AS holders')->first();

            return [
                'from' => $first,
                'days' => array_filter($days, fn (string $day) => $day >= $first && $day <= $to, ARRAY_FILTER_USE_KEY),
                'liability' => Money::of((string) ($live->total ?? '0'))->minus($after),
                // Review K4: the live count is the day's only right after the day's end
                'holders' => Carbon::now()->getTimestamp() - Carbon::parse($end, (string) config('app.timezone'))->getTimestamp() <= self::HOLDERS_WINDOW_SECONDS
                    ? (int) ($live->holders ?? 0)
                    : self::HOLDERS_UNKNOWN,
            ];
        });
    }

    /**
     * The platform's first day (Y-m-d in timezone()): the day its first user or order was created, null when it has
     * neither. No keshbek can have moved before it. Read in the run's snapshot; orders through
     * orders_admin_created_at_index, users by one pass (the backfill is run by hand, once).
     */
    private function firstDay(): ?string
    {
        $first = array_filter([DB::table('orders')->min('created_at'), DB::table('users')->min('created_at')], fn (mixed $at) => $at !== null);

        return $first === []
            ? null
            : CarbonImmutable::parse((string) min($first), (string) config('app.timezone'))->setTimezone(self::timezone())->format('Y-m-d');
    }

    /**
     * The rows of $read['from']..$to, newest first (each backfilled day follows from the day after it), compared with
     * what is stored and written where they differ. Called under the advisory lock.
     *
     * @param  array{from: string, days: array<string, array<string, Money>>, liability: Money, holders: int}  $read
     * @return array{from: string, to: string, inserted: int, updated: int, unchanged: int, backfilled: int}
     */
    private function write(array $read, string $to, bool $dryRun): array
    {
        $existing = DB::table(self::TABLE)->where('date', '>=', $read['from'])->where('date', '<=', $to)->get()->keyBy(fn (object $row) => (string) $row->date);
        $zero = array_fill_keys(self::MOVEMENTS, Money::zero());
        $now = Carbon::now();
        $done = ['from' => $read['from'], 'to' => $to, 'inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'backfilled' => 0];
        $inserts = [];

        /** @var Money|null $next the liability of the day after, and that day's net movement */
        $next = null;
        $nextNet = Money::zero();
        for ($day = CarbonImmutable::createFromFormat('!Y-m-d', $to, 'UTC'); $day->format('Y-m-d') >= $read['from']; $day = $day->subDay()) {
            $date = $day->format('Y-m-d');
            $row = $existing->get($date);
            $movements = $read['days'][$date] ?? $zero;

            if ($row !== null && !$row->backfilled) {
                [$liability, $holders, $backfilled] = [Money::of((string) $row->liability), (int) $row->holders, false];
            } elseif ($next === null) {
                [$liability, $holders, $backfilled] = [$read['liability'], $read['holders'], false];
            } else {
                [$liability, $holders, $backfilled] = [$next->minus($nextNet), 0, true];
            }
            $next = $liability;
            $nextNet = KeshbekLiabilityReport::net($movements['issued'], $movements['clawed_back'], $movements['legacy_store_paid'], $movements['redeemed'], $movements['returned'], $movements['erased']);
            $done['backfilled'] += $backfilled ? 1 : 0;

            $values = ['liability' => $liability->toString(), 'holders' => $holders, 'backfilled' => $backfilled];
            foreach (self::MOVEMENTS as $column) {
                $values[$column] = $movements[$column]->toString();
            }

            if ($row === null) {
                $inserts[] = ['date' => $date] + $values + ['computed_at' => $now];
                $done['inserted']++;
            } elseif (self::differs($row, $values)) {
                if (!$dryRun) {
                    DB::table(self::TABLE)->where('date', $date)->update($values + ['computed_at' => $now]);
                }
                $done['updated']++;
            } else {
                $done['unchanged']++;
            }
        }

        if (!$dryRun) {
            foreach (array_chunk($inserts, self::INSERT_CHUNK) as $chunk) {
                DB::table(self::TABLE)->insert($chunk);
            }
        }

        return $done;
    }

    /**
     * @param  array<string, string|int|bool>  $values
     */
    private static function differs(object $row, array $values): bool
    {
        if ((int) $row->holders !== $values['holders'] || (bool) $row->backfilled !== $values['backfilled']) {
            return true;
        }
        foreach (['liability', ...self::MOVEMENTS] as $column) {
            if (!Money::of((string) $row->{$column})->equals((string) $values[$column])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The stored days of $from..$to (Y-m-d, at most MAX_DAYS; a day without a row is not in the list), oldest first,
     * each with its day check `unexplained` (the class comment) — null when the day before has no row (the first day
     * of the series, or a gap) — and `holders` null on a backfilled day and on a day measured too late to count them
     * (HOLDERS_UNKNOWN). `backfilled_from`: the first measured day
     * after the last backfilled one (null when no day is backfilled, or none is measured after them);
     * `computed_at`: when the newest row of the range was last written.
     *
     * @return array{backfilled_from: string|null, computed_at: string|null, days: list<array{date: string, liability: Money, holders: int|null, issued: Money, clawed_back: Money, legacy_store_paid: Money, redeemed: Money, returned: Money, erased: Money, unexplained: Money|null, backfilled: bool}>}
     */
    public function read(string $from, string $to): array
    {
        $before = CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC')->subDay()->format('Y-m-d');
        $rows = DB::table(self::TABLE)->where('date', '>=', $before)->where('date', '<=', $to)->orderBy('date')->get();

        $days = [];
        $previous = null;
        $computedAt = null;
        foreach ($rows as $row) {
            $date = (string) $row->date;
            if ($date >= $from) {
                $money = fn (string $column) => Money::of((string) $row->{$column});
                $unexplained = null;
                if ($previous !== null && CarbonImmutable::createFromFormat('!Y-m-d', (string) $previous->date, 'UTC')->addDay()->format('Y-m-d') === $date) {
                    $unexplained = $money('liability')->minus(Money::of((string) $previous->liability))
                        ->minus(KeshbekLiabilityReport::net($money('issued'), $money('clawed_back'), $money('legacy_store_paid'), $money('redeemed'), $money('returned'), $money('erased')));
                }
                $days[] = [
                    'date' => $date,
                    'liability' => $money('liability'),
                    'holders' => $row->backfilled || (int) $row->holders < 0 ? null : (int) $row->holders,
                    'issued' => $money('issued'),
                    'clawed_back' => $money('clawed_back'),
                    'legacy_store_paid' => $money('legacy_store_paid'),
                    'redeemed' => $money('redeemed'),
                    'returned' => $money('returned'),
                    'erased' => $money('erased'),
                    'unexplained' => $unexplained,
                    'backfilled' => (bool) $row->backfilled,
                ];
                $computedAt = max($computedAt ?? '', (string) $row->computed_at);
            }
            $previous = $row;
        }

        $lastBackfilled = DB::table(self::TABLE)->where('backfilled', true)->max('date');
        $backfilledFrom = $lastBackfilled === null ? null : DB::table(self::TABLE)->where('backfilled', false)->where('date', '>', $lastBackfilled)->min('date');

        return [
            'backfilled_from' => $backfilledFrom === null ? null : (string) $backfilledFrom,
            'computed_at' => $computedAt === null ? null : Carbon::parse($computedAt, (string) config('app.timezone'))->toIso8601String(),
            'days' => $days,
        ];
    }
}
