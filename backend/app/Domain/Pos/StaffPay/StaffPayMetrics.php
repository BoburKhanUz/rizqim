<?php

namespace App\Domain\Pos\StaffPay;

use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Billing\CoveredOrders;
use App\Domain\Pos\Booking\BookingStatus;
use App\Domain\Pos\Setup\PosSettings;
use App\Domain\Pos\Shifts\CashMovementType;
use App\Domain\Staff\FormerStaff;
use App\Models\Branch;
use App\Models\Store;
use App\Support\Money;
use App\Support\StoreTimezone;
use Illuminate\Support\Facades\DB;

/**
 * P6-23: the work and sales behind a pay statement, per person (FormerStaff::returned) and business day of the branch:
 *
 *  - worked: the person clocked in that day, opened a till shift of it, or had a paid bill attributed to them;
 *  - minutes: their work time (WorkTime::byDay);
 *  - sales and service charge: their paid bills — attributed to the waiter, or to whoever made the bill for an order
 *    without one — on the business day of the shift they were paid in; sales are the lines less the discount (no
 *    service charge, room fee, place fee or tips). The waiter follows the branch's SalesAttribution (owner decision
 *    30.10.2026): `at_payment` (default) — the order's waiter when the bill was paid (order_bills.waiter_id, else the
 *    order's for a bill stamped before it existed), so after a table is handed to another waiter (P6-24) the bills
 *    paid before stay with the first one; `current_waiter` — the order's waiter when the statement is computed, the
 *    whole order for the new one. A refund made in the period takes its share off both from the same person as the
 *    refunded bill, in the proportion of that bill (on the refund's business day);
 *  - events: completed bookings of the branch whose order the person served, by kind (BookingEventType), on the
 *    business day the booking started; P6-54: settled banquet events (kind `banquet`) for each staff member assigned
 *    to the event (none assigned: the event order's waiter), on the event's date — the event's bill itself is the
 *    waiter's sales and service charge like any other bill (the package, hall rent and extras are a charge, not sales);
 *  - tips: StaffTipsSource (P6-22);
 *  - advances: wage money given to them from the branch's tills in the period (cash movements `wage`, categories
 *    advance and daily_wage; a bonus is extra and not taken off; payroll payments of statements are not advances, but
 *    a `payroll` movement linked to no statement line — written by hand before review P6 wave 2 refused that — is);
 *  - tip_payouts: tips given to them from the branch's tills in the period (cash movements `wage`, category tips);
 *    StaffPayStatements takes them off a line whose rule pays the `tips` part, never off one without it (that money
 *    was the guest's tip, not a wage).
 *
 * `parts`: the same of those whose role was changed or who came back, each day by the job it belongs to
 * (StoreWorker::stintsOn): a bill by the moment it was paid, a refund by the bill it gives back, work by the clock, a
 * booking by its start; UNPLACED is what has only a date on a day of several roles (tips, banquets).
 *
 * @phpstan-type Day array{worked: bool, minutes: int, sales: Money, service_charge: Money, events: array<string, int>, tips: Money, bills: int}
 */
final class StaffPayMetrics
{
    /** Wage categories taken off a statement line as paid in advance. */
    public const ADVANCE_CATEGORIES = ['advance', 'daily_wage'];

    /** In `parts`, in place of the number of a job */
    public const UNPLACED = -1;

    public function __construct(
        private readonly WorkTime $workTime,
        private readonly StaffTipsSource $tips,
        private readonly StaffPaySettings $settings,
    ) {}

    /**
     * @return array{
     *     days: array<int, array<string, Day>>,
     *     parts: array<int, array<string, array<int, Day>>>,
     *     advances: array<int, Money>,
     *     tip_payouts: array<int, Money>,
     *     uncounted_sessions: array<int, int>
     * }
     */
    public function collect(Branch $branch, string $from, string $to): array
    {
        // Whoever left and came back with a new account is one person here, under the account they have now
        $returned = FormerStaff::returned((int) $branch->store_id);
        $person = fn (int $userId): int => $returned[$userId] ?? $userId;
        $history = FormerStaff::withHistory((int) $branch->store_id, $branch);
        $days = [];
        $parts = [];
        // One thing of a person's day, for the day and, where the person had more than one job, for the job it belongs to
        $add = function (int $userId, string $date, ?int $job, callable $change) use (&$days, &$parts, $history) {
            $days[$userId][$date] = $change($days[$userId][$date] ?? self::emptyDay());
            if (isset($history[$userId])) {
                $job ??= $history[$userId]->jobAt($date, null) ?? self::UNPLACED;
                $parts[$userId][$date][$job] = $change($parts[$userId][$date][$job] ?? self::emptyDay());
            }
        };
        $jobAt = fn (int $userId, string $date, ?string $moment): ?int => isset($history[$userId]) && $moment !== null
            ? $history[$userId]->jobAt($date, (new \DateTimeImmutable($moment, new \DateTimeZone('UTC')))->getTimestamp()) : null;

        $work = $this->workTime->byDay($branch, $from, $to, $returned);
        foreach ($work['days'] as $userId => $dates) {
            foreach (array_keys($dates) as $date) {
                $days[$userId][$date] = ['worked' => true, 'minutes' => $work['minutes'][$userId][$date] ?? 0] + self::emptyDay();
                $counted = 0;
                foreach (isset($history[$userId]) ? $history[$userId]->stintsOn($date) : [] as $job => $stint) {
                    $until = WorkTime::minutesBetween($work['intervals'][$userId][$date] ?? [], null, $stint['to']);
                    $parts[$userId][$date][$job] = ['minutes' => $until - $counted] + self::emptyDay();
                    $counted = $until;
                }
            }
        }

        $businessDate = $this->businessDateOf($branch);
        $atPayment = $this->settings->salesAttribution($branch) === SalesAttribution::AT_PAYMENT;
        // The person of a bill: its waiter (at payment, else the order's now), else the bill's maker
        $personOf = fn (object $row) => $person((int) (($atPayment ? ($row->bill_waiter_id ?? $row->waiter_id) : $row->waiter_id) ?? $row->created_by ?? 0));

        // Paid bills, and those that wait only for their receipt (CoveredOrders::sold): the shift's business day (a bill
        // paid outside a shift: its paid_at's)
        $bills = DB::table('order_bills')
            ->join('orders', 'orders.id', '=', 'order_bills.order_id')
            ->leftJoin('pos_shifts', 'pos_shifts.id', '=', 'order_bills.shift_id')
            ->where('order_bills.branch_id', $branch->id)
            ->tap(CoveredOrders::sold(...))
            ->where(fn ($query) => $query->whereBetween('pos_shifts.business_date', [$from, $to])
                ->orWhere(fn ($query) => $query->whereNull('order_bills.shift_id')->whereBetween('order_bills.paid_at', $this->window($from, $to))))
            ->get(['order_bills.subtotal', 'order_bills.discount', 'order_bills.service_charge_amount', 'order_bills.paid_at', 'order_bills.created_by', 'order_bills.waiter_id as bill_waiter_id', 'orders.waiter_id', 'pos_shifts.business_date']);
        foreach ($bills as $bill) {
            $userId = $personOf($bill);
            $date = $bill->business_date !== null ? substr((string) $bill->business_date, 0, 10) : ($bill->paid_at !== null ? $businessDate((string) $bill->paid_at) : null);
            if ($userId === 0 || $date === null || $date < $from || $date > $to) {
                continue;
            }
            $add($userId, $date, $jobAt($userId, $date, $bill->paid_at), fn (array $day) => [
                'worked' => true,
                'bills' => $day['bills'] + 1,
                'sales' => $day['sales']->plus(Money::of($bill->subtotal)->minus($bill->discount)),
                'service_charge' => $day['service_charge']->plus($bill->service_charge_amount),
            ] + $day);
        }

        // Refunds of those bills, on the refund's business day, in the refunded bill's proportions; not of a voided bill
        // (its payments all went back and it is billed again): its sales are in nobody's either
        $refunds = DB::table('pos_refunds')
            ->join('orders', 'orders.id', '=', 'pos_refunds.order_id')
            ->leftJoin('order_bills', 'order_bills.id', '=', 'pos_refunds.bill_id')
            ->join('pos_shifts', 'pos_shifts.id', '=', 'pos_refunds.shift_id')
            ->leftJoin('pos_shifts as sold_in', 'sold_in.id', '=', 'order_bills.shift_id')
            ->where('pos_refunds.branch_id', $branch->id)
            ->where(fn ($query) => $query->whereNull('order_bills.status')->orWhere('order_bills.status', '!=', BillStatus::VOID->value))
            ->whereBetween('pos_shifts.business_date', [$from, $to])
            ->get(['pos_refunds.amount', 'orders.waiter_id', 'order_bills.waiter_id as bill_waiter_id', 'order_bills.created_by', 'order_bills.subtotal', 'order_bills.discount', 'order_bills.service_charge_amount', 'order_bills.total', 'order_bills.paid_at', 'sold_in.business_date as sold_on', 'pos_shifts.business_date']);
        foreach ($refunds as $refund) {
            $userId = $personOf($refund);
            if ($userId === 0) {
                continue;
            }
            $date = substr((string) $refund->business_date, 0, 10);
            $amount = Money::of($refund->amount);
            $total = Money::of($refund->total ?? 0);
            if ($total->isPositive()) {
                $salesPart = Money::fromTiyin(intdiv($amount->toTiyin() * Money::of($refund->subtotal)->minus($refund->discount)->toTiyin() * 2 + $total->toTiyin(), 2 * $total->toTiyin()));
                $servicePart = Money::fromTiyin(intdiv($amount->toTiyin() * Money::of($refund->service_charge_amount)->toTiyin() * 2 + $total->toTiyin(), 2 * $total->toTiyin()));
            } else {
                [$salesPart, $servicePart] = [$amount, Money::zero()];
            }
            $soldOn = $refund->sold_on !== null ? substr((string) $refund->sold_on, 0, 10) : ($refund->paid_at !== null ? $businessDate((string) $refund->paid_at) : $date);
            $add($userId, $date, $jobAt($userId, $soldOn, $refund->paid_at), fn (array $day) => [
                'sales' => $day['sales']->minus($salesPart),
                'service_charge' => $day['service_charge']->minus($servicePart),
            ] + $day);
        }

        // Events: completed bookings the person served
        $bookings = DB::table('bookings')
            ->join('orders', 'orders.id', '=', 'bookings.order_id')
            ->where('bookings.branch_id', $branch->id)
            ->where('bookings.status', BookingStatus::COMPLETED->value)
            ->whereNotNull('orders.waiter_id')
            ->whereBetween('bookings.starts_at', $this->window($from, $to))
            ->get(['bookings.starts_at', 'bookings.event_type', 'orders.waiter_id']);
        foreach ($bookings as $booking) {
            $date = $businessDate((string) $booking->starts_at);
            if ($date < $from || $date > $to) {
                continue;
            }
            $userId = $person((int) $booking->waiter_id);
            $add($userId, $date, $jobAt($userId, $date, (string) $booking->starts_at), self::oneEvent((string) $booking->event_type));
        }

        // P6-54: settled banquet events, once for each staff member assigned (none assigned: the event order's waiter), on
        // the event's date
        $banquets = DB::table('banquet_events')
            ->leftJoin('orders', 'orders.id', '=', 'banquet_events.order_id')
            ->where('banquet_events.branch_id', $branch->id)
            ->where('banquet_events.status', 'settled')
            ->whereBetween('banquet_events.event_date', [$from, $to])
            ->get(['banquet_events.id', 'banquet_events.event_date', 'orders.waiter_id']);
        $assigned = DB::table('banquet_event_staff')->whereIn('banquet_event_id', $banquets->pluck('id')->all() ?: [0])->get(['banquet_event_id', 'user_id'])->groupBy('banquet_event_id');
        foreach ($banquets as $banquet) {
            $date = substr((string) $banquet->event_date, 0, 10);
            $staff = $assigned->get($banquet->id)?->pluck('user_id')->map(fn ($id) => (int) $id)->all() ?? [];
            if ($staff === [] && $banquet->waiter_id !== null) {
                $staff = [(int) $banquet->waiter_id];
            }
            foreach (array_unique(array_map($person, $staff)) as $userId) {
                $add($userId, $date, null, self::oneEvent(PayComponents::BANQUET_EVENT));
            }
        }

        foreach ($this->tips->tipsByDay($branch, $from, $to) as $userId => $byDate) {
            $userId = $person((int) $userId);
            foreach ($byDate as $date => $amount) {
                if ($date < $from || $date > $to) {
                    continue;
                }
                $add($userId, $date, null, fn (array $day) => ['tips' => $day['tips']->plus($amount)] + $day);
            }
        }

        $advances = [];
        $tipPayouts = [];
        $movements = DB::table('cash_movements')
            ->join('pos_shifts', 'pos_shifts.id', '=', 'cash_movements.shift_id')
            ->where('cash_movements.branch_id', $branch->id)
            ->where('cash_movements.type', CashMovementType::WAGE->value)
            ->where(fn ($query) => $query->whereIn('cash_movements.category', [...self::ADVANCE_CATEGORIES, 'tips'])
                // A legacy payroll movement written by hand: paid in advance of the statement
                ->orWhere(fn ($query) => $query->where('cash_movements.category', 'payroll')
                    ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('staff_pay_statement_lines')->whereColumn('staff_pay_statement_lines.cash_movement_id', 'cash_movements.id'))))
            ->whereNotNull('cash_movements.employee_id')
            ->whereBetween('pos_shifts.business_date', [$from, $to])
            ->get(['cash_movements.employee_id', 'cash_movements.category', 'cash_movements.amount']);
        foreach ($movements as $movement) {
            $employeeId = $person((int) $movement->employee_id);
            if ($movement->category === 'tips') {
                $tipPayouts[$employeeId] = ($tipPayouts[$employeeId] ?? Money::zero())->plus($movement->amount);
            } else {
                $advances[$employeeId] = ($advances[$employeeId] ?? Money::zero())->plus($movement->amount);
            }
        }

        return ['days' => $days, 'parts' => $parts, 'advances' => $advances, 'tip_payouts' => $tipPayouts, 'uncounted_sessions' => $work['uncounted']];
    }

    /** @return Day */
    public static function emptyDay(): array
    {
        return ['worked' => false, 'minutes' => 0, 'sales' => Money::zero(), 'service_charge' => Money::zero(), 'events' => [], 'tips' => Money::zero(), 'bills' => 0];
    }

    /**
     * Two parts of one day together.
     *
     * @param  Day  $a
     * @param  Day  $b
     * @return Day
     */
    public static function sum(array $a, array $b): array
    {
        $events = $a['events'];
        foreach ($b['events'] as $kind => $count) {
            $events[$kind] = ($events[$kind] ?? 0) + $count;
        }

        return ['worked' => $a['worked'] || $b['worked'], 'minutes' => $a['minutes'] + $b['minutes'], 'sales' => $a['sales']->plus($b['sales']),
            'service_charge' => $a['service_charge']->plus($b['service_charge']), 'events' => $events, 'tips' => $a['tips']->plus($b['tips']), 'bills' => $a['bills'] + $b['bills']];
    }

    /** @return \Closure(Day): Day */
    private static function oneEvent(string $kind): \Closure
    {
        return fn (array $day) => ['events' => [$kind => ($day['events'][$kind] ?? 0) + 1] + $day['events']] + $day;
    }

    /**
     * A moment's business date in the branch.
     *
     * @return \Closure(string): string
     */
    private function businessDateOf(Branch $branch): \Closure
    {
        $tz = StoreTimezone::of(Store::find($branch->store_id));
        $start = PosSettings::timeOf($branch->getAttribute('business_day_starts_at'));

        return fn (string $at) => PosSettings::businessDate(new \DateTimeImmutable($at, new \DateTimeZone('UTC')), $tz, $start);
    }

    /**
     * Moments (UTC) wide enough to hold every moment of the business days: a day either side.
     *
     * @return array{0: string, 1: string}
     */
    private function window(string $from, string $to): array
    {
        return [
            (new \DateTimeImmutable($from . ' 00:00:00', new \DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d H:i:s'),
            (new \DateTimeImmutable($to . ' 23:59:59', new \DateTimeZone('UTC')))->modify('+2 day')->format('Y-m-d H:i:s'),
        ];
    }
}
