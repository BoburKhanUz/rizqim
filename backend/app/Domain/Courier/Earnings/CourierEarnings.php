<?php

namespace App\Domain\Courier\Earnings;

use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Enums\CashEntryType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\CourierEarning;
use App\Domain\Courier\Models\Delivery;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K2-S4: GET /courier/earnings. The courier's own, of the store they are signed in to.
 */
class CourierEarnings
{
    /** The business day of a courier (`courier_earnings.business_date`) */
    public const TIMEZONE = 'Asia/Tashkent';

    /**
     * The days $first..$last, both included. The deliveries are those the history shows as delivered on that day, paid or not; the
     * cash is the customers' cash on the courier's account of the orders that ended then, whoever the order is of (a decision may have put it
     * on another account: CourierCash::settledIssue), and what waits to be booked.
     *
     * @return array{total: string, deliveries: int, cash_collected: string, days: list<array{date: string, deliveries: int, amount: string}>}
     */
    public function between(User $courier, Carbon $first, Carbon $last): array
    {
        [$from, $to] = [$first->toDateString(), $last->toDateString()];
        $midnight = fn (string $day) => Carbon::parse($day, self::TIMEZONE)->startOfDay();

        $delivered = Delivery::query()->toBase()
            ->where('store_id', $courier->store_id)->where('courier_id', $courier->id)->where('state', DeliveryState::DELIVERED->value)
            ->where('ended_at', '>=', $midnight($from)->utc())->where('ended_at', '<', $midnight($to)->addDay()->utc())
            ->selectRaw("((ended_at AT TIME ZONE 'UTC') AT TIME ZONE ?)::date AS day, COUNT(*) AS deliveries", [self::TIMEZONE])
            ->selectRaw('COALESCE(SUM(cash_to_collect) FILTER (WHERE cash_booking = ?), 0) AS due', [CashBooking::DUE->value])
            ->groupByRaw('1')->get()->keyBy('day');
        $earned = CourierEarning::query()->toBase()
            ->where('store_id', $courier->store_id)->where('courier_id', $courier->id)->whereBetween('business_date', [$from, $to])
            ->selectRaw('business_date AS day, SUM(amount) AS amount')->groupBy('business_date')->pluck('amount', 'day');

        // A `collected` line with all that took it back and put it back (CashLines): together its sum, or nothing
        $collected = DB::selectOne(<<<'SQL'
            WITH RECURSIVE cash AS (
                SELECT e.id, e.amount FROM courier_cash_entries e JOIN deliveries d ON d.id = e.delivery_id
                WHERE e.store_id = ? AND e.courier_id = ? AND e.type = ? AND d.ended_at >= ? AND d.ended_at < ?
                UNION ALL
                SELECT r.id, r.amount FROM courier_cash_entries r JOIN cash ON r.reverses_id = cash.id
            )
            SELECT COALESCE(SUM(amount), 0) AS amount FROM cash
            SQL, [$courier->store_id, $courier->id, CashEntryType::COLLECTED->value, $midnight($from)->utc(), $midnight($to)->addDay()->utc()]);

        $days = $delivered->keys()->merge($earned->keys())->unique()->sort()->values();

        return [
            'total' => Money::sum(...$earned->values())->toString(),
            'deliveries' => (int) $delivered->sum('deliveries'),
            'cash_collected' => Money::sum($collected->amount, ...$delivered->pluck('due'))->toString(),
            'days' => $days->map(fn (string $day) => [
                'date' => $day,
                'deliveries' => (int) ($delivered[$day]->deliveries ?? 0),
                'amount' => Money::of($earned[$day] ?? null)->toString(),
            ])->all(),
        ];
    }
}
