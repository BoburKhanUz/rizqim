<?php

namespace App\Services\Finance\Reports;

use App\Support\Money;
use Illuminate\Database\Query\Builder;

/**
 * The sums of one query's sources before the report's month, in it (and how many rows) and after it, as FILTERed
 * aggregates of one SELECT: add() a source ($at a timestamp in the app's time zone, $amount the row's positive effect
 * on the balances or NULL when the row is not one of it, both SQL), select() the query, read() each source.
 *
 * daily() is the same sources by Asia/Tashkent day instead (T4 step 18, the daily series): one grouped pass over the
 * rows of a range, every expression evaluated once per row. A day is the local date of `$at`; the month report's
 * bounds are that zone's midnights, so the days of a month add up to its `within` exactly
 * (KeshbekDailySeriesTest::test_the_days_of_a_month_add_up_to_the_month_report).
 *
 * @internal KeshbekLiabilityReport
 */
final class KeshbekBuckets
{
    /** @var list<string> */
    private array $columns = [];

    /** @var list<string> */
    private array $bindings = [];

    public function __construct(private readonly string $start, private readonly string $end) {}

    public function add(string $name, string $at, string $amount): void
    {
        $this->columns[] = "COALESCE(SUM({$amount}) FILTER (WHERE {$at} < ?), 0) AS {$name}_before";
        $this->columns[] = "COALESCE(SUM({$amount}) FILTER (WHERE {$at} >= ? AND {$at} < ?), 0) AS {$name}_within";
        $this->columns[] = "COUNT({$amount}) FILTER (WHERE {$at} >= ? AND {$at} < ?) AS {$name}_count";
        $this->columns[] = "COALESCE(SUM({$amount}) FILTER (WHERE {$at} >= ?), 0) AS {$name}_after";
        array_push($this->bindings, $this->start, $this->start, $this->end, $this->start, $this->end, $this->end);
    }

    /**
     * @param  array<string, string>  $extra  further columns, name => SQL (no bindings)
     */
    public function select(Builder $query, array $extra = []): Builder
    {
        $columns = $this->columns;
        foreach ($extra as $name => $sql) {
            $columns[] = "{$sql} AS {$name}";
        }

        return $query->selectRaw(implode(', ', $columns), $this->bindings);
    }

    /**
     * @return array{before: Money, within: Money, count: int, after: Money}
     */
    public function read(?object $row, string $name): array
    {
        $value = fn (string $column): string => (string) ($row->{"{$name}_{$column}"} ?? '0');

        return [
            'before' => Money::of($value('before')),
            'within' => Money::of($value('within')),
            'count' => (int) $value('count'),
            'after' => Money::of($value('after')),
        ];
    }

    /**
     * The sums of $amounts (name => SQL, each the row's amount or NULL) per local day of $at: the rows whose $at is in
     * [$start, $end) — timestamps in the app's time zone, either may be null (unbounded) —, grouped by the date $at
     * falls on in $zone. $at is a timestamp in the app's time zone ($appZone); both zones are SQL string literals.
     *
     * @param  array<string, string>  $amounts
     * @return array<string, array<string, Money>> day (Y-m-d) => name => sum; only days with a row
     */
    public static function daily(Builder $query, string $at, array $amounts, ?string $start, ?string $end, string $appZone, string $zone): array
    {
        $day = "(({$at}) AT TIME ZONE {$appZone} AT TIME ZONE {$zone})::date";
        $columns = ["{$day} AS day"];
        foreach ($amounts as $name => $amount) {
            $columns[] = "COALESCE(SUM({$amount}), 0) AS {$name}";
        }
        $query->selectRaw(implode(', ', $columns))->whereRaw("({$at}) IS NOT NULL");
        if ($start !== null) {
            $query->whereRaw("({$at}) >= ?", [$start]);
        }
        if ($end !== null) {
            $query->whereRaw("({$at}) < ?", [$end]);
        }

        $days = [];
        foreach ($query->groupByRaw($day)->get() as $row) {
            foreach (array_keys($amounts) as $name) {
                $days[(string) $row->day][$name] = Money::of((string) $row->{$name});
            }
        }

        return $days;
    }
}
