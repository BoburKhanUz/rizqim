<?php

namespace App\Domain\Pos\Sync;

use App\Domain\Pos\Billing\BillableOrder;
use App\Domain\Pos\Billing\BillFiscalizer;
use App\Domain\Pos\Billing\BillService;
use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Billing\CoveredOrders;
use App\Domain\Pos\Billing\OrderCloser;
use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Contracts\PosTender;
use App\Domain\Pos\Shifts\CashMovementType;
use App\Domain\Pos\Shifts\OrderStamp;
use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Domain\Pos\Shifts\ShiftService;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\Broadcast\BillChangedBroadcast;
use App\Models\CashMovement;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Models\PosSyncOperation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Wave X (audit au3 H1): the way out for money a till took offline that could not go onto its bill at sync
 * (PosSyncApplier::unallocated(): `payments.bill_id` null, the order flagged `payment_unallocated`, `staff_unverified`,
 * `payment_unverified` or `refund_needed`). Such a payment could be neither refunded (POST /pos/refunds takes a bill's
 * payment) nor left behind by a cancel (409 `has_payments`), and no bill of the order knew of it, so the order stayed
 * open for good. A manager now settles it, from the sync errors screen:
 *
 *  - attach(): the payment goes onto a bill of the order — the one named, else the order's one unpaid bill, else a
 *    new single bill (BillService::create, as "Hisob" at the till makes it). The bill's receipt and the order's close
 *    then follow the usual path (BillFiscalizer::issue; a payment smaller than the bill leaves the rest to be paid at
 *    the till). A payment larger than what the bill still owes is split: the bill's part stays on this payment, the
 *    rest becomes a second unallocated payment of the same shift (the drawer's cash rows are split the same way, their
 *    sum unchanged), to be given back with refund().
 *  - refund(): the money goes back to the guest as it came — cash from an open shift's drawer (a cash-out row of that
 *    shift), a card payment reversed on the bank terminal. No fiscal refund: no sale receipt was ever issued for it.
 *    The payment becomes `refunded`; an order whose every payment is refunded can be cancelled the usual way.
 *
 * Both lock in the money path's order (the shift's row, the order, the bill, the payment), are safe to repeat (a
 * payment already on a bill, or already refunded, answers what was done), are audited
 * (`pos.unallocated_payment_attached` / `pos.unallocated_payment_refunded`) and settle the sync errors that recorded
 * the payment (PosSyncErrors::resolve). Neither ever refuses to keep money that was recorded.
 *
 * The closed-shift route (adoptLate()): a payment that reached the server when its till had no open shift (the shift
 * was force-closed while the queue was still on the till) is recorded with no shift, marked `late_sync` in its
 * payload; the till's next shift takes it when it opens, so it never stays without a shift.
 *
 * Wave X round 2: an adopted late payment is NOT the adopting shift's takings and has NO drawer row. The money was
 * physically taken during the closed shift: its cash was counted at that close, or is inside the opening cash the
 * next shift started with; a `sale` row would raise that shift's expected cash and show a shortage of exactly the
 * amount. ShiftReport shows it as its own line `late_payments` {count, amount, cash}, outside `sales`, `by_tender`
 * and `cash.expected`; DayReport carries the line and counts it once in the adopting day's `grand_total`.
 * The business day: every till report dates money by its shift (basis `shifts`), and the closed shift's Z is frozen
 * (its day report may be sent already), so the revenue belongs to the ADOPTING shift's business day; until a shift
 * adopts it, it is the day report's `unassigned_payments` (no total).
 * After adoption attach() and refund() work as for any payment of the shift: split() finds no drawer row to split
 * (both parts stay late), and a cash refund — here or POST /pos/refunds once it is on a bill — writes the drawer's
 * `refund` row, which lowers the open shift's expected cash: that cash does leave the open drawer.
 *
 * Refunds given while no shift was open (a card reversal: cash always needs an open drawer) keep no shift, with
 * `origin_shift_id` = the closed shift the money was in (when it had one), and join the till's next shift as it opens
 * (ShiftService::open for those with an origin, adoptLate() for those of money that never had a shift): once, shown
 * in `refunds` and `refunds.late` of that shift.
 */
final class UnallocatedPayments
{
    /** One payment as the sync errors list and these actions show it. */
    public const PAYMENT = 'array{uuid: string, tender: string, amount: string, status: string, allocated: bool, bill_uuid: string|null, shift_uuid: string|null, late_sync: bool, remainder: bool, order_uuid: string|null, order_status: string|null, order_closed: bool}';

    /** The bill a payment was put on. */
    public const BILL = 'array{uuid: string, number: int, status: string, total: string, paid: string, due: string, fiscal_status: string|null, fiscal_receipt_uuid: string|null}';

    public const ORDER = 'array{uuid: string, status: string, version: int, closed_at: string|null}';

    public const REFUND = 'array{uuid: string, amount: string, method: string, reason: string, shift_uuid: string|null, created_at: string|null}';

    /** payments.payload key of money that came after its shift was closed. */
    public const LATE = 'late_sync';

    /** SQL: the payment is not late money (for readers of `payments` that add up to a shift's takings). */
    public const NOT_LATE_SQL = "(payments.payload -> 'late_sync') is null";

    public function __construct(
        private readonly BillService $bills,
        private readonly BillFiscalizer $fiscalizer,
        private readonly ShiftService $shifts,
        private readonly ShiftReport $report,
        private readonly PosSyncErrors $errors,
        private readonly AuditLogger $audit,
        private readonly ShiftOwnerSummary $owner,
    ) {}

    /**
     * Puts the unallocated payment onto a bill of its order.
     *
     * @return array{payment: Payment, bill: OrderBill, order: Order, remainder: Payment|null}
     *
     * @throws PosActionException
     */
    public function attach(User $manager, Payment $payment, ?string $billUuid, ?Device $device): array
    {
        [$bill, $remainder, $attached] = DB::transaction(function () use ($manager, $payment, $billUuid, $device) {
            // Round 2 review: money of a shift closed meanwhile. That shift's Z is frozen, so a bill stamped with it
            // was in no report: the bill is the sales of the open shift of the till the money was taken on (else of
            // the till the manager acts on); none open: left without a shift for that till's next one (adoptBills())
            $moneyShift = $payment->shift_id !== null ? PosShift::find((int) $payment->shift_id) : null;
            $open = null;
            if ($moneyShift !== null && !$moneyShift->isOpen()) {
                $till = $payment->getAttribute('device_id') !== null ? Device::find((int) $payment->getAttribute('device_id')) : null;
                $open = ($till !== null ? $this->shifts->current($till) : null) ?? ($device !== null ? $this->shifts->current($device) : null);
            }
            // The money path's lock order: the shifts (in id order), the order, the bill, the payment
            $shift = null;
            $ids = array_values(array_unique(array_filter([$payment->shift_id !== null ? (int) $payment->shift_id : null, $open !== null ? (int) $open->id : null])));
            sort($ids);
            foreach ($ids as $id) {
                $locked = PosShift::lockForMoney($id);
                if ($id === (int) $payment->shift_id) {
                    $shift = $locked;
                } else {
                    $open = $locked;
                }
            }
            // The shift the bill is the sales of: the money's own while it is open
            $salesShift = $shift === null || $shift->isOpen() ? $shift : ($open !== null && $open->isOpen() ? $open : null);
            $order = Order::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $current = Payment::whereKey($payment->id)->firstOrFail();
            if ($current->bill_id !== null) {
                // Done already (a repeated request): what it is on now
                return [OrderBill::whereKey($current->bill_id)->firstOrFail(), null, false];
            }
            if (!in_array($order->channel, OrderStamp::CHANNELS, true)) {
                throw PosActionException::conflict('not_pos_order', "Bu buyurtma kassada hisob-kitob qilinmaydi (POS buyurtmasi emas).");
            }
            if ($order->closed_at !== null || !in_array($order->status, [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY], true)) {
                throw PosActionException::conflict('order_closed', "Buyurtma yopilgan yoki bekor qilingan: bu pulni schyotga qo'yib bo'lmaydi, mijozga qaytaring.", ['order_status' => $order->status->value]);
            }

            $bill = $this->billFor($manager, $order, $billUuid, $device);
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status !== PaymentStatus::PAID || PosRefund::where('payment_id', $payment->id)->exists()) {
                throw PosActionException::conflict('payment_refunded', "Bu to'lov mijozga qaytarilgan.");
            }

            $total = Money::of($bill->total);
            $paid = Money::sum(...Payment::where('bill_id', $bill->id)->where('status', 'paid')->pluck('amount')->all());
            $due = $total->minus($paid);
            if (!$due->isPositive() || CoveredOrders::isWaiting($bill)) {
                throw PosActionException::conflict('bill_awaiting_fiscal', "Schyot to'liq to'langan, fiskal chek kutilmoqda: bu pulni mijozga qaytaring.");
            }

            $amount = Money::of($payment->amount);
            $remainder = $amount->isGreaterThan($due) ? $this->split($payment, $due, $amount->minus($due)) : null;
            $payment->forceFill(['bill_id' => $bill->id])->save();

            $covered = !Money::of($payment->amount)->isLessThan($due);
            if ($covered) {
                // As PaymentService stamps a bill its payments cover: the shift it is the sales of, the waiter at payment
                $bill->forceFill(['shift_id' => $salesShift?->id, 'fiscal_status' => 'pending', 'waiter_id' => $order->waiter_id])->save();
            }
            if ($order->getAttribute('shift_id') === null && $salesShift !== null) {
                $order->forceFill(['shift_id' => $salesShift->id]);
            }
            OrderCloser::bumpVersion($order);
            $order->save();

            $this->audit->record('pos.unallocated_payment_attached', $order, [], [], array_filter([
                'payment' => $payment->uuid,
                'bill' => $bill->uuid,
                'tender' => $payment->provider,
                'amount' => Money::of($payment->amount)->toString(),
                'covered' => $covered,
                'remainder' => $remainder?->uuid,
                'remainder_amount' => $remainder !== null ? Money::of($remainder->amount)->toString() : null,
            ], fn ($value) => $value !== null), ['actor' => $manager, 'device' => $device]);
            $this->settle($payment, $manager, "To'lov schyotga qo'yildi.");

            return [$bill, $remainder, true];
        });

        if ($attached) {
            event(new BillChangedBroadcast(Order::findOrFail($bill->order_id), $bill, 'payment'));
        }
        // The usual path from here: the receipt of a covered bill, which pays the bill and closes the order (a receipt
        // the provider does not give now stays "fiskal kutmoqda" and is retried). Asked again by a repeated request too
        $bill = $this->fiscalizer->issue($bill, $manager);

        return ['payment' => $payment->refresh(), 'bill' => $bill->refresh(), 'order' => Order::findOrFail($payment->order_id), 'remainder' => $remainder];
    }

    /**
     * Gives the unallocated payment back to the guest, whole (what is left of it).
     *
     * @throws PosActionException
     */
    public function refund(User $manager, Payment $payment, string $reason, ?string $shiftUuid, ?Device $device): PosRefund
    {
        $reason = mb_substr(trim($reason), 0, 500);
        $tender = PosTender::tryFrom((string) $payment->provider);
        if ($payment->bill_id !== null) {
            throw PosActionException::invalid('payment_allocated', "Bu to'lov schyotga tegishli: uni odatdagi qaytarish (qaytarish cheki bilan) orqali qaytaring.");
        }
        if (!in_array($tender, [PosTender::CASH, PosTender::CARD], true)) {
            throw PosActionException::invalid('refund_tender_invalid', "Bu to'lovni kassada qaytarib bo'lmaydi (naqd yoki karta to'lovi emas).");
        }
        $order = Order::findOrFail($payment->order_id);
        $shift = $this->refundShift($manager, $payment, $order, $shiftUuid, $device);
        if ($shift === null && $tender === PosTender::CASH && $payment->status === PaymentStatus::PAID) {
            // Cash leaves a drawer: a shift has to be open to count it
            throw PosActionException::conflict('shift_not_open', "Ochiq smena yo'q: naqd pul qaysi kassadan qaytarilishini bilish uchun avval smenani oching.");
        }

        return DB::transaction(function () use ($manager, $payment, $order, $tender, $reason, $shift, $device) {
            $shift = $shift !== null ? PosShift::lockForMoney((int) $shift->id) : null;
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->bill_id !== null) {
                throw PosActionException::invalid('payment_allocated', "Bu to'lov schyotga tegishli: uni odatdagi qaytarish (qaytarish cheki bilan) orqali qaytaring.");
            }
            $done = PosRefund::where('payment_id', $payment->id)->orderBy('id')->first();
            if ($done !== null || $payment->status !== PaymentStatus::PAID) {
                if ($done === null) {
                    throw PosActionException::conflict('payment_refunded', "Bu to'lov qaytarilgan.");
                }

                // Given back already (a repeated request): that refund
                return $done;
            }
            $amount = Money::of($payment->amount);
            // The drawer the cash leaves (a shift closed meanwhile gives none)
            $drawer = null;
            if ($tender === PosTender::CASH) {
                if ($shift === null || !$shift->isOpen()) {
                    throw PosActionException::conflict('shift_closed', 'Smena yopilgan.');
                }
                if ($amount->isGreaterThan($this->report->expectedCash($shift))) {
                    throw PosActionException::conflict('not_enough_cash', "Kassada buncha naqd pul yo'q.");
                }
                $drawer = $shift;
            } elseif ($shift !== null && !$shift->isOpen()) {
                $shift = null;
            }

            $refund = PosRefund::create(array_filter([
                'store_id' => $order->store_id,
                'branch_id' => $order->branch_id,
                'order_id' => $order->id,
                'payment_id' => $payment->id,
                'shift_id' => $shift?->id,
                // Round 2: given back outside the shift the money was in (that one is closed) — it is kept as the
                // origin; with no shift open the till's next shift takes the refund as it opens (as a late QR
                // refund: audit au1 F3)
                'origin_shift_id' => $payment->shift_id !== null && (int) $payment->shift_id !== (int) $shift?->id ? (int) $payment->shift_id : null,
                'amount' => $amount->toString(),
                'method' => $tender->value,
                'reason' => $reason,
                'user_id' => $manager->id,
                'approved_by' => $manager->id,
                'device_id' => $device?->id,
                // Money review: no sale receipt was ever issued for this money, so no refund receipt is due. Without
                // it the Z took the refund for a pending receipt (ShiftService::pendingReceipts) and refused to close
                'fiscal_status' => BillFiscalizer::NO_RECEIPT,
            ], fn ($value) => $value !== null));
            if ($drawer !== null) {
                $this->shifts->recordRefund($drawer, $refund, $manager, $device, (int) $manager->id);
            }

            $payment->forceFill(['status' => PaymentStatus::REFUNDED->value])->save();
            $open = Payment::where('order_id', $order->id)->where('status', PaymentStatus::PAID->value)
                ->whereIn('provider', array_map(fn (PosTender $t) => $t->value, PosTender::cases()))->exists();
            if (!$open && $order->closed_at === null) {
                // Nothing of the order is paid any more: it may be cancelled (PosOrderService::cancel)
                Order::whereKey($order->id)->update(['payment_status' => $order->status === OrderStatus::CANCELED ? PaymentStatus::REFUNDED->value : PaymentStatus::PENDING->value]);
            }

            $this->audit->record('pos.unallocated_payment_refunded', $order, [], [], [
                'refund' => $refund->uuid,
                'payment' => $payment->uuid,
                'amount' => $amount->toString(),
                'method' => $tender->value,
                'reason' => $reason,
            ], ['actor' => $manager, 'device' => $device]);
            $this->settle($payment, $manager, "To'lov mijozga qaytarildi: {$reason}");
            $this->owner->refund($refund, $manager, (int) $manager->id);

            return $refund;
        });
    }

    /**
     * The `late_sync` mark of money taken in a closed shift that is in `$shift` now: what adoptLate() leaves on an
     * adopted payment, also written when the money syncs after the till's next shift was already opened.
     *
     * @return array<string, mixed>
     */
    public static function lateIn(PosShift $shift, ?string $closedShift): array
    {
        return array_filter([
            'pending' => false,
            'shift' => (string) $shift->uuid,
            'adopted_at' => now()->toJSON(),
            'closed_shift' => $closedShift !== null ? strtolower($closedShift) : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * The closed-shift route: what reached the server while this shift's till had no open shift joins the shift as it
     * opens (PosShift::created, PosSyncServiceProvider) — the payments, a `sale` row of the drawer for each cash one,
     * and the bills those payments already cover. Returns how many payments it took.
     */
    public function adoptLate(PosShift $shift): int
    {
        $this->adoptRefunds($shift);
        $this->adoptBills($shift);

        $waiting = fn () => Payment::query()
            ->where('store_id', $shift->store_id)
            ->where('device_id', $shift->device_id)
            ->whereNull('shift_id')
            ->whereNotNull('offline_paid_at')
            ->whereIn('status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value])
            ->where('payload->' . self::LATE . '->pending', true);
        // Money review: the money path's lock order — the order's row before its payments, as attach() and refund()
        // take them (payment first could deadlock against either). The orders in id order, then their payments
        $orderIds = $waiting()->distinct()->orderBy('order_id')->pluck('order_id')->all();
        if ($orderIds === []) {
            return 0;
        }
        Order::whereIn('id', $orderIds)->orderBy('id')->lockForUpdate()->get(['id']);
        $payments = $waiting()->whereIn('order_id', $orderIds)->orderBy('id')->lockForUpdate()->get();
        if ($payments->isEmpty()) {
            return 0;
        }

        $device = Device::find($shift->device_id);
        foreach ($payments as $payment) {
            $late = ['pending' => false, 'shift' => (string) $shift->uuid, 'adopted_at' => now()->toJSON()] + (array) (($payment->payload ?? [])[self::LATE] ?? []);
            $payment->forceFill(['shift_id' => $shift->id, 'payload' => [self::LATE => $late] + (array) ($payment->payload ?? [])])->save();
            // Round 2: no drawer row. The cash was taken during the closed shift (counted at its close, or inside
            // this shift's opening cash): a `sale` row here would be a shortage of exactly this amount
            if ($payment->bill_id !== null) {
                OrderBill::whereKey($payment->bill_id)->whereNull('shift_id')->update(['shift_id' => $shift->id]);
            }
            Order::whereKey($payment->order_id)->whereNull('shift_id')->update(['shift_id' => $shift->id]);
        }

        $this->audit->record('pos.late_sync_payments_adopted', $shift, [], [], [
            'payments' => $payments->map(fn (Payment $payment) => (string) $payment->uuid)->all(),
            'amount' => Money::sum(...$payments->pluck('amount')->all())->toString(),
            'cash' => Money::sum(...$payments->where('provider', PosTender::CASH->value)->pluck('amount')->all())->toString(),
        ], ['actor' => null, 'device' => $device]);

        return $payments->count();
    }

    /**
     * Round 2 review: bills covered by money of a closed shift while no shift was open on the till (attach()): they
     * have no shift, so no report had them. They are bills of this shift, each once (a bill with a shift is never
     * taken again). The money stays in the shift that counted it.
     */
    private function adoptBills(PosShift $shift): int
    {
        if ($shift->device_id === null) {
            return 0;
        }
        $bills = OrderBill::query()
            ->whereNull('shift_id')
            ->whereNotNull('fiscal_status')
            ->where('status', '!=', BillStatus::VOID->value)
            ->whereIn('id', Payment::where('store_id', $shift->store_id)
                ->where('device_id', $shift->device_id)
                ->whereNotNull('bill_id')
                ->whereNotNull('shift_id')
                ->select('bill_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        foreach ($bills as $bill) {
            $bill->forceFill(['shift_id' => $shift->id])->save();
            Order::whereKey($bill->order_id)->whereNull('shift_id')->update(['shift_id' => $shift->id]);
        }
        if ($bills->isNotEmpty()) {
            $this->audit->record('pos.late_bills_adopted', $shift, [], [], [
                'bills' => $bills->map(fn (OrderBill $bill) => (string) $bill->uuid)->all(),
            ], ['actor' => null, 'device' => Device::find($shift->device_id)]);
        }

        return $bills->count();
    }

    /**
     * Round 2: refunds of unallocated money given back while no shift was open (a card reversal), of money that never
     * had a shift (no `origin_shift_id`: ShiftService::open takes those with one), taken on this shift's till: they
     * join the shift, each once (a refund with a shift is never taken again).
     */
    private function adoptRefunds(PosShift $shift): int
    {
        if ($shift->device_id === null) {
            return 0;
        }
        $refunds = PosRefund::query()
            ->where('store_id', $shift->store_id)
            ->where('branch_id', $shift->branch_id)
            ->whereNull('shift_id')
            ->whereNull('origin_shift_id')
            ->whereNull('bill_id')
            ->whereIn('payment_id', Payment::where('store_id', $shift->store_id)->where('device_id', $shift->device_id)->select('id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        foreach ($refunds as $refund) {
            $refund->forceFill(['shift_id' => $shift->id])->save();
        }
        if ($refunds->isNotEmpty()) {
            $this->audit->record('pos.late_refunds_adopted', $shift, [], [], [
                'refunds' => $refunds->map(fn (PosRefund $refund) => (string) $refund->uuid)->all(),
                'amount' => Money::sum(...$refunds->pluck('amount')->all())->toString(),
            ], ['actor' => null, 'device' => Device::find($shift->device_id)]);
        }

        return $refunds->count();
    }

    /** Whether the payment came after its shift was closed (waiting for, or adopted by, the till's next shift). */
    public static function isLate(Payment $payment): bool
    {
        return isset(((array) ($payment->payload ?? []))[self::LATE]);
    }

    /**
     * adoptLate() for a shift being opened, never in its way: a failure is reported and leaves the shift to open (the
     * payments stay marked and join the next one). It runs under a savepoint of the opening transaction; a deadlock
     * inside it is rolled back to that savepoint too (RevisionPostgresConnection::handleTransactionException does it
     * for a nested level, which stock Laravel does not), so the shift's own transaction stays usable.
     */
    public static function adoptInto(PosShift $shift): void
    {
        try {
            DB::transaction(fn () => app(self::class)->adoptLate($shift));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The payments an offline operation recorded (its result's `payments`) that were unallocated when recorded, and
     * the remainders split off them, as they are now: for the sync errors list (which action is left to offer).
     *
     * @return list<array<string, mixed>>
     */
    public static function ofOperation(PosSyncOperation $op): array
    {
        $uuids = array_values(array_filter((array) (((array) ($op->result ?? []))['payments'] ?? []), 'is_string'));
        if ($uuids === [] || !in_array($op->reason, ['payment_unallocated', 'refund_needed', 'staff_unverified', SignaturePolicy::REASON_PAYMENT], true)) {
            return [];
        }

        // ...and what attach() split off one of them: a restarted till learns of that remainder only here
        return Payment::where('store_id', $op->store_id)
            ->where(fn ($query) => $query->whereIn('uuid', $uuids)->orWhereIn('payload->split_from', $uuids))
            ->orderBy('id')->get()
            ->map(fn (Payment $payment) => self::present($payment))->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(Payment $payment): array
    {
        $order = Order::find($payment->order_id);

        return [
            'uuid' => (string) $payment->uuid,
            'tender' => (string) $payment->provider,
            'amount' => Money::of($payment->amount)->toString(),
            'status' => $payment->status->value,
            'allocated' => $payment->bill_id !== null,
            'bill_uuid' => $payment->bill_id !== null ? OrderBill::whereKey($payment->bill_id)->value('uuid') : null,
            'shift_uuid' => $payment->shift_id !== null ? PosShift::whereKey($payment->shift_id)->value('uuid') : null,
            // Came after its shift was closed and waits for the till's next shift
            'late_sync' => (bool) ((($payment->payload ?? [])[self::LATE] ?? [])['pending'] ?? false),
            // Split off a larger payment when that was put on a bill (attach()): only to be given back or attached
            'remainder' => is_string((($payment->payload ?? [])['split_from'] ?? null)),
            'order_uuid' => $order?->uuid,
            'order_status' => $order?->status->value,
            'order_closed' => $order !== null && ($order->closed_at !== null || $order->status === OrderStatus::CANCELED),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentBill(OrderBill $bill): array
    {
        $total = Money::of($bill->total);
        $paid = Money::sum(...(CoveredOrders::isWaiting($bill)
            ? array_map(fn (Payment $payment) => $payment->amount, CoveredOrders::payments($bill))
            : Payment::where('bill_id', $bill->id)->where('status', 'paid')->pluck('amount')->all()));

        return [
            'uuid' => (string) $bill->uuid,
            'number' => (int) $bill->number,
            'status' => $bill->status->value,
            'total' => $total->toString(),
            'paid' => $paid->toString(),
            'due' => ($paid->isGreaterThan($total) ? Money::zero() : $total->minus($paid))->toString(),
            'fiscal_status' => $bill->getAttribute('fiscal_status'),
            'fiscal_receipt_uuid' => $bill->getAttribute('fiscal_receipt_uuid'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentOrder(Order $order): array
    {
        return ['uuid' => (string) $order->uuid, 'status' => $order->status->value, 'version' => (int) $order->version, 'closed_at' => $order->closed_at?->toJSON()];
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentRefund(PosRefund $refund): array
    {
        return [
            'uuid' => (string) $refund->uuid,
            'amount' => Money::of($refund->amount)->toString(),
            'method' => (string) $refund->method,
            'reason' => (string) $refund->reason,
            'shift_uuid' => $refund->shift_id !== null ? PosShift::whereKey($refund->shift_id)->value('uuid') : null,
            'created_at' => $refund->created_at?->toJSON(),
        ];
    }

    /**
     * The bill the payment goes onto (the order locked): the named one, else the order's one unpaid bill, else a new
     * single bill. A bill nobody paid into yet that the order outgrew is made again, as the till would.
     *
     * @throws PosActionException
     */
    private function billFor(User $manager, Order $order, ?string $billUuid, ?Device $device): OrderBill
    {
        $payable = [BillStatus::OPEN->value, BillStatus::PRINTED->value];
        if ($billUuid !== null && $billUuid !== '') {
            $bill = OrderBill::where('order_id', $order->id)->where('uuid', $billUuid)->lockForUpdate()->first();
            if ($bill === null) {
                throw PosActionException::invalid('bill_not_found', 'Schyot topilmadi.');
            }
            if (!$bill->status->isPayable()) {
                throw PosActionException::conflict($bill->status === BillStatus::PAID ? 'bill_paid' : 'bill_void', $bill->status === BillStatus::PAID ? "Schyot to'langan." : "Bu schyot bekor qilingan: buyurtmaning joriy schyotini oling.");
            }
            if ($this->stale($bill, $order)) {
                throw BillService::orderChanged();
            }

            return $bill;
        }

        $bills = OrderBill::where('order_id', $order->id)->whereIn('status', $payable)->orderBy('number')->lockForUpdate()->get();
        if ($bills->count() > 1) {
            throw PosActionException::invalid('bill_required', "Buyurtmada bir nechta ochiq schyot bor: to'lov qaysi biriga qo'yilishini tanlang.", [
                'bills' => $bills->map(fn (OrderBill $bill) => ['uuid' => (string) $bill->uuid, 'number' => (int) $bill->number, 'total' => Money::of($bill->total)->toString()])->all(),
            ]);
        }
        $bill = $bills->first();
        if ($bill !== null && !$this->stale($bill, $order)) {
            return $bill;
        }

        // No bill (its bill.create was lost or rejected), or one the order outgrew: billed as the till's "Hisob" does
        // (an unpaid stale bill is voided by it)
        $made = $this->bills->create($manager, $order, 'single', 1, [], (int) $order->version, $device);
        $order->refresh();

        return OrderBill::whereKey($made[0]->id)->lockForUpdate()->firstOrFail();
    }

    /** A bill nobody paid into yet whose order changed since it was made (PaymentService refuses it: order_changed). */
    private function stale(OrderBill $bill, Order $order): bool
    {
        return !Payment::where('bill_id', $bill->id)->where('status', 'paid')->exists() && $bill->basis !== BillableOrder::fingerprint($order);
    }

    /**
     * The payment keeps $keep (the bill's part); the rest becomes a new unallocated payment beside it, and the
     * drawer's `sale` row of a cash payment is split the same way (the shift's cash total does not move).
     */
    private function split(Payment $payment, Money $keep, Money $rest): Payment
    {
        $remainder = Payment::create([
            'order_id' => $payment->order_id,
            'store_id' => $payment->store_id,
            'bill_id' => null,
            'shift_id' => $payment->shift_id,
            'device_id' => $payment->getAttribute('device_id'),
            'received_by' => $payment->getAttribute('received_by'),
            'provider' => $payment->provider,
            'amount' => $rest->toString(),
            'status' => PaymentStatus::PAID->value,
            'paid_at' => $payment->paid_at,
            'card_type' => $payment->getAttribute('card_type'),
            'transaction_id' => $payment->getAttribute('transaction_id'),
            'card_last4' => $payment->getAttribute('card_last4'),
            'offline_paid_at' => $payment->getAttribute('offline_paid_at'),
            'synced_at' => $payment->getAttribute('synced_at'),
            // The root payment (the one its operation recorded), also when a remainder is split again: settle() and
            // ofOperation() find every part by it
            'payload' => ['split_from' => (string) ((($payment->payload ?? [])['split_from'] ?? null) ?: $payment->uuid)] + array_intersect_key((array) ($payment->payload ?? []), [self::LATE => true]),
        ]);
        $payment->forceFill(['amount' => $keep->toString()])->save();

        $movement = CashMovement::where('payment_id', $payment->id)->where('type', CashMovementType::SALE->value)->lockForUpdate()->first();
        if ($movement !== null) {
            $movement->forceFill(['amount' => $keep->toString()])->save();
            CashMovement::create([
                'store_id' => $movement->store_id,
                'branch_id' => $movement->branch_id,
                'shift_id' => $movement->shift_id,
                'type' => CashMovementType::SALE->value,
                'amount' => $rest->toString(),
                'note' => $movement->note,
                'payment_id' => $remainder->id,
                'user_id' => $movement->user_id,
                'device_id' => $movement->device_id,
                'created_at' => $movement->created_at,
            ]);
        }

        return $remainder;
    }

    /**
     * The open shift a refund leaves from: the named one, else the manager's till's, else the till's that took the
     * money, else the payment's own shift while it is open. None: null (cash is then refused, a card reversal is not).
     *
     * @throws PosActionException
     */
    private function refundShift(User $manager, Payment $payment, Order $order, ?string $shiftUuid, ?Device $device): ?PosShift
    {
        if ($shiftUuid !== null && $shiftUuid !== '') {
            return $this->shifts->forAction($manager, $shiftUuid, (int) $order->branch_id);
        }
        $candidates = [
            $device !== null ? $this->shifts->current($device) : null,
            ($taker = $payment->getAttribute('device_id')) !== null && ($till = Device::find($taker)) !== null ? $this->shifts->current($till) : null,
            $payment->shift_id !== null ? PosShift::find($payment->shift_id) : null,
        ];
        foreach ($candidates as $shift) {
            if ($shift !== null && $shift->isOpen() && (int) $shift->branch_id === (int) $order->branch_id) {
                return $shift;
            }
        }

        return null;
    }

    /**
     * The sync errors that recorded this payment are settled with it, once none of their payments is left unallocated.
     */
    private function settle(Payment $payment, User $manager, string $note): void
    {
        /** @var Collection<int, PosSyncOperation> $ops */
        $ops = PosSyncOperation::where('store_id', $payment->store_id)
            ->where('order_id', $payment->order_id)
            ->where('status', '!=', PosSyncStatus::APPLIED->value)
            ->whereNull('resolved_at')
            ->get();
        $origin = (string) (((array) ($payment->payload ?? []))['split_from'] ?? '');
        foreach ($ops as $op) {
            $uuids = array_values(array_filter((array) (((array) ($op->result ?? []))['payments'] ?? []), 'is_string'));
            if (!in_array((string) $payment->uuid, $uuids, true) && ($origin === '' || !in_array($origin, $uuids, true))) {
                continue;
            }
            // The operation's payments and what was split off them
            $left = Payment::where('order_id', $payment->order_id)->where('status', PaymentStatus::PAID->value)->whereNull('bill_id')
                ->where(fn ($query) => $query->whereIn('uuid', $uuids)->orWhereIn('payload->split_from', $uuids))
                ->where('id', '!=', $payment->id)
                ->exists();
            if (!$left) {
                $this->errors->resolve($op, $manager, 'resolved', $note);
            }
        }
    }
}
