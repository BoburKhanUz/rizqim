<?php

namespace App\Domain\Courier\Earnings;

use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\CourierEarning;
use App\Domain\Courier\Models\Delivery;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * Phase 7, K2-S4: GET /courier/earnings. The courier's own, of the store they are signed in to.
 */
class CourierEarnings
{
    /** The business day of a courier (`courier_earnings.business_date`) */
    public const TIMEZONE = 'Asia/Tashkent';

    /**
     * The days $first..$last, both included. The deliveries are those the history shows as delivered on that day, paid or not; the
     * cash is what CourierDeliveryTracker::deliver() counts into the shift: what the courier's account took or still waits for.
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
            ->selectRaw('COALESCE(SUM(cash_to_collect) FILTER (WHERE cash_booking IN (?, ?)), 0) AS cash', [CashBooking::DUE->value, CashBooking::BOOKED->value])
            ->groupByRaw('1')->get()->keyBy('day');
        $earned = CourierEarning::query()->toBase()
            ->where('store_id', $courier->store_id)->where('courier_id', $courier->id)->whereBetween('business_date', [$from, $to])
            ->selectRaw('business_date AS day, SUM(amount) AS amount')->groupBy('business_date')->pluck('amount', 'day');

        $days = $delivered->keys()->merge($earned->keys())->unique()->sort()->values();

        return [
            'total' => Money::sum(...$earned->values())->toString(),
            'deliveries' => (int) $delivered->sum('deliveries'),
            'cash_collected' => Money::sum(...$delivered->pluck('cash'))->toString(),
            'days' => $days->map(fn (string $day) => [
                'date' => $day,
                'deliveries' => (int) ($delivered[$day]->deliveries ?? 0),
                'amount' => Money::of($earned[$day] ?? null)->toString(),
            ])->all(),
        ];
    }
}
