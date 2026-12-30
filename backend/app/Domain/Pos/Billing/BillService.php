<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Pos\Shifts\OrderStamp;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Events\Broadcast\BillChangedBroadcast;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Making, splitting and printing an order's bills (POS_SPEC 2.9, 2.10, R17, L2):
 *
 *  - bills are made from what is left to bill (BillableOrder): bills already being paid stay as they are, the other
 *    bills (open or printed, no payment yet) are voided and made again, so adding a round after a bill was printed
 *    just means billing again;
 *  - one bill needs orders.manage or pos.take_payment; splitting needs pos.take_payment;
 *  - the first print hands the bill to the guest and locks the order (`bill_locked_at`: voids and discounts need a
 *    manager from then on, P3-12); printing again is a copy ("NUSXA") and needs pos.reprint_bill or a manager's
 *    approval;
 *  - every change moves the order's `version` (409 for a terminal that holds an older one) and is audited;
 *  - a waiter bills and prints only their own orders (WaiterAccess, POS_SPEC 11; another waiter's needs a manager's
 *    approval token for orders.manage).
 */
final class BillService
{
    public function __construct(
        private readonly BillSplitter $splitter,
        private readonly PermissionService $permissions,
        private readonly ManagerApprovalService $approvals,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  'single'|'equal'|'items'|'by_guest'  $mode
     * @param  list<array{items: list<array{order_item_id: int, quantity: string}>, guests?: int|null}>  $billsSpec
     * @return list<OrderBill>
     *
     * @throws PosActionException
     */
    public function create(User $user, Order $order, string $mode, int $parts, array $billsSpec, int $version, ?Device $device, ?Closure $applied = null, ?string $approvalToken = null): array
    {
        $splits = ($mode === 'equal' && $parts > 1) || ($mode === 'items' && count($billsSpec) > 1) || $mode === 'by_guest';
        if ($splits && !$this->permissions->allows($user, Permission::POS_TAKE_PAYMENT, $order)) {
            throw PosActionException::forbidden('permission_denied', "Hisobni bo'lish uchun to'lov qabul qilish ruxsati kerak.", ['permission' => Permission::POS_TAKE_PAYMENT->value]);
        }

        [$order, $bills, $voided] = DB::transaction(function () use ($user, $order, $mode, $parts, $billsSpec, $version, $device, $applied, $approvalToken) {
            $order = self::lockOpenOrder($order, $version);
            // Review P6 wave 5 (C1): an in-progress banquet event's order is billed by its settlement only
            \App\Domain\Pos\Banquet\Ops\BanquetBillingGuard::assertBillable($order);
            app(\App\Domain\Pos\Orders\WaiterAccess::class)->guard($order, $user, $approvalToken);
            self::assertWeighed($order);

            $unclaimed = $this->voidUnclaimed($order, $device);
            if ($unclaimed !== []) {
                // A split that names such a line (the till still showed it) is taken without it, never refused for it
                $billsSpec = array_values(array_filter(array_map(function (array $spec) use ($unclaimed) {
                    $spec['items'] = array_values(array_filter($spec['items'], fn (array $item) => !in_array((int) $item['order_item_id'], $unclaimed, true)));

                    return $spec;
                }, $billsSpec), fn (array $spec) => $spec['items'] !== []));
            }
            $this->chargesOfFlagged($order);
            $voided = $this->voidPayable($order);

            $billable = BillableOrder::of($order);
            $plans = $this->splitter->plan($billable, $mode, $parts, $billsSpec);
            $bills = $this->splitter->save($order, $mode, $plans, $billable->basis, $user->id);

            OrderCloser::bumpVersion($order);
            $order->save();

            $this->audit->record('pos.bills_created', $order, [], [], array_filter([
                'mode' => $mode,
                'bills' => array_map(fn (OrderBill $bill) => ['uuid' => $bill->uuid, 'total' => $bill->total], $bills),
                'voided' => $voided ?: null,
            ]), ['actor' => $user, 'device' => $device]);

            if ($applied) {
                $applied();
            }

            return [$order, $bills, $voided];
        });

        event(new BillChangedBroadcast($order, null, $voided === [] ? 'created' : 'rebilled'));

        return $bills;
    }

    /**
     * Round 2 review: a flagged pre-order line that counts after all (it reached the kitchen with its flag) may
     * have got there on a path that did not take the order's charges again: a bill is never built on a stale order
     * row. Only for an order that has such a line; the caller holds the order's row lock.
     */
    private function chargesOfFlagged(Order $order): void
    {
        $counts = \App\Models\OrderItem::where('order_id', $order->id)
            ->whereNotNull('unavailable_reason')
            ->whereNotNull('sent_at')
            ->whereNull('voided_at')
            ->exists();
        if ($counts) {
            app(\App\Domain\Pos\Orders\PosChargesCalculator::class)->recalculate($order);
        }
    }

    /**
     * Money review: the order is being billed, so its pre-order lines flagged at "Keldi" that nobody sent
     * (`unavailable_reason`: nothing taken from the stock or the kazan, never cooked) are voided by the system: the
     * guests are not billed for them, and the order can close once its bills are paid. They were not in the totals
     * already (BillableOrder::claimed). No stock or kazan movement and no write-off (the line took nothing); the
     * line keeps its reason, so the X/Z and the day report do not count it among the lines the staff voided.
     * Audited (`pos.item_auto_voided`, no actor). The caller holds the order's row lock. Returns the voided line ids.
     *
     * @return list<int>
     */
    private function voidUnclaimed(Order $order, ?Device $device): array
    {
        $lines = \App\Models\OrderItem::where('order_id', $order->id)
            ->whereNotNull('unavailable_reason')
            ->whereNull('sent_at')
            ->whereNull('voided_at')
            ->where('kitchen_status', '!=', \App\Enums\KitchenItemStatus::VOID->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        if ($lines->isEmpty()) {
            return [];
        }

        foreach ($lines as $line) {
            $was = $line->kitchen_status;
            $line->forceFill([
                'kitchen_status' => \App\Enums\KitchenItemStatus::VOID->value,
                'voided_at' => now(),
                'voided_by' => null,
                'void_reason' => mb_substr("Mavjud emas, schyotga kiritilmadi (avtomatik): {$line->unavailable_reason}", 0, 255),
                'void_restock' => false,
            ])->save();
            // The last line its course still waited for may be this one (as a staff void)
            app(\App\Domain\Pos\Orders\PosCourses::class)->lineVoided($order, $line, $was);
        }
        // The totals did not count them; recalculated all the same, so the order's row is what its lines say
        app(\App\Domain\Pos\Orders\PosChargesCalculator::class)->recalculate($order);

        $this->audit->record('pos.item_auto_voided', $order, [], [], [
            'items' => $lines->map(fn (\App\Models\OrderItem $line) => [
                'item_id' => (int) $line->id,
                'line' => $line->displayLine(),
                'amount' => (string) $line->total_price,
                'reason' => (string) $line->unavailable_reason,
            ])->all(),
            'restocked' => false,
        ], ['actor' => null, 'device' => $device]);
        $ids = $lines->pluck('id')->map(fn ($id) => (int) $id)->all();
        event(new \App\Events\Broadcast\OrderItemsChangedBroadcast($order, 'voided', $ids));

        return $ids;
    }

    /**
     * Bills that are not being paid yet (open or printed, no payment) are voided so the order can be billed again.
     *
     * @return list<array{uuid: string, printed_count: int, total: string}>
     */
    private function voidPayable(Order $order): array
    {
        $voided = [];
        $payable = OrderBill::where('order_id', $order->id)
            ->whereIn('status', [BillStatus::OPEN->value, BillStatus::PRINTED->value])
            ->whereNotExists(fn ($payments) => $payments->selectRaw('1')->from('payments')->whereColumn('payments.bill_id', 'order_bills.id'))
            ->lockForUpdate()
            ->get();
        foreach ($payable as $old) {
            $old->forceFill(['status' => BillStatus::VOID->value, 'voided_at' => now()])->save();
            $voided[] = ['uuid' => $old->uuid, 'printed_count' => $old->printed_count, 'total' => $old->total];
        }

        return $voided;
    }

    /**
     * The bill to print as a pre-check when the waiter asks for it (BillPrintRequests): the order's one unpaid bill when
     * it is still up to date, else the order billed again as one bill (older unpaid bills are voided). No permission or
     * waiter check here (the request that asked was checked), the order's version does not move and the bill is not
     * "printed" (no copy count, no lock): the till's paper is a pre-check, never the hand-over of the bill. Null when
     * the order is already being paid or split into several bills: the till works on those.
     *
     * @throws PosActionException nothing to bill, a weight pending, the order closed
     */
    public function ensureForPrint(User $actor, Order $order, ?Device $device): ?OrderBill
    {
        $result = DB::transaction(function () use ($actor, $order, $device) {
            $order = self::lockOpenOrder($order, null);
            self::assertWeighed($order);

            $active = OrderBill::where('order_id', $order->id)->where('status', '!=', BillStatus::VOID->value)->lockForUpdate()->orderBy('number')->get();
            if ($active->contains(fn (OrderBill $bill) => $bill->status === BillStatus::PAID || $bill->payments()->exists())) {
                return [null, null];
            }
            if ($active->count() === 1 && $active->first()->basis === BillableOrder::fingerprint($order)) {
                return [$active->first(), null];
            }
            if ($active->count() > 1 && $active->every(fn (OrderBill $bill) => $bill->basis === BillableOrder::fingerprint($order))) {
                return [null, null]; // a split the till made
            }

            \App\Domain\Pos\Banquet\Ops\BanquetBillingGuard::assertBillable($order);
            $this->voidUnclaimed($order, $device);
            $this->chargesOfFlagged($order);
            $voided = $this->voidPayable($order);
            $billable = BillableOrder::of($order);
            $plans = $this->splitter->plan($billable, 'single', 1, []);
            $bills = $this->splitter->save($order, 'single', $plans, $billable->basis, $actor->id);

            $this->audit->record('pos.bills_created', $order, [], [], array_filter([
                'mode' => 'single',
                'auto' => true,
                'bills' => array_map(fn (OrderBill $bill) => ['uuid' => $bill->uuid, 'total' => $bill->total], $bills),
                'voided' => $voided ?: null,
            ]), ['actor' => $actor, 'device' => $device]);

            return [$bills[0], [$order, $voided === [] ? 'created' : 'rebilled']];
        });

        [$bill, $announce] = $result;
        if ($announce !== null) {
            event(new BillChangedBroadcast($announce[0], null, $announce[1]));
        }

        return $bill;
    }

    /**
     * Prints the bill: the first time locks the order, later times are copies ("NUSXA", pos.reprint_bill or a
     * manager's approval).
     *
     * @return array{bill: OrderBill, copy: bool, approved_by: int|null}
     *
     * @throws PosActionException
     */
    public function print(User $user, OrderBill $bill, ?string $approvalToken, ?Device $device, ?int $version, ?Closure $applied = null): array
    {
        $result = DB::transaction(function () use ($user, $bill, $approvalToken, $device, $version, $applied) {
            $order = Order::whereKey($bill->order_id)->lockForUpdate()->firstOrFail();
            $bill = OrderBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            self::checkVersion($order, $version);

            if ($bill->status === BillStatus::VOID) {
                throw PosActionException::conflict('bill_void', "Bu schyot bekor qilingan: buyurtmaning joriy schyotini chiqaring.");
            }
            if ($bill->status !== BillStatus::PAID) {
                self::assertWeighed($order);
            }

            $copy = $bill->printed_count > 0;
            $approvedBy = null;
            if ($copy) {
                $approvedBy = $this->approvals->authorize($user, Permission::POS_REPRINT_BILL, $order, $approvalToken, $device);
            }
            // P3-37: a copy too (cashiers print copies alone now): a bill the order outgrew is billed again, not reprinted
            if ($bill->status !== BillStatus::PAID && !$bill->payments()->exists() && $bill->basis !== BillableOrder::fingerprint($order)) {
                throw self::orderChanged();
            }
            // A manager who approved the copy also covers another waiter's order
            $approvedBy = app(\App\Domain\Pos\Orders\WaiterAccess::class)->guard($order, $user, $approvedBy === null ? $approvalToken : null, $approvedBy) ?? $approvedBy;

            $bill->forceFill([
                'printed_count' => $bill->printed_count + 1,
                'printed_at' => $bill->printed_at ?? now(),
                'status' => $bill->status === BillStatus::OPEN ? BillStatus::PRINTED->value : $bill->status->value,
            ])->save();

            if ($order->bill_locked_at === null) {
                $order->forceFill(['bill_locked_at' => now()]);
                OrderCloser::bumpVersion($order);
                $order->save();
            }

            $this->audit->record($copy ? 'pos.bill_reprinted' : 'pos.bill_printed', $order, [], [], array_filter([
                'bill' => $bill->uuid,
                'number' => $bill->number,
                'total' => $bill->total,
                'printed_count' => $bill->printed_count,
                'approved_by' => $approvedBy,
            ], fn ($value) => $value !== null), ['actor' => $user, 'device' => $device]);

            if ($applied) {
                $applied();
            }

            return ['bill' => $bill, 'copy' => $copy, 'approved_by' => $approvedBy, 'order' => $order];
        });

        event(new BillChangedBroadcast($result['order'], $result['bill'], 'printed'));

        return ['bill' => $result['bill'], 'copy' => $result['copy'], 'approved_by' => $result['approved_by']];
    }

    /**
     * The order, locked, open for billing (a POS order not closed or cancelled; an online pickup whose cash the till
     * takes: OnlineTillPayment), at the version the terminal holds.
     *
     * @throws PosActionException
     */
    public static function lockOpenOrder(Order $order, ?int $version): Order
    {
        $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

        if (!in_array($order->channel, OrderStamp::CHANNELS, true)) {
            // Review L: a cash pickup of the Mini App or the customer app is paid here; every other online order says why not
            OnlineTillPayment::assertPayable($order);
        } elseif ($order->closed_at !== null || !in_array($order->status, [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY], true)) {
            throw PosActionException::conflict('order_closed', 'Buyurtma yopilgan yoki bekor qilingan.');
        }
        // Money a payment provider already receipted online (P3-14, subject `order`) never gets a second sale receipt
        if (\App\Models\FiscalReceipt::forSubject('order', (int) $order->id)->where('type', 'sale')->exists()) {
            throw PosActionException::conflict('order_receipted_online', "Bu buyurtma uchun onlayn to'lovda fiskal chek chiqqan: kassada qayta hisoblanmaydi.");
        }
        self::checkVersion($order, $version);

        return $order;
    }

    /**
     * P6-25: no bill is made or printed while a "weight later" line waits for its real weight (PosWeights): 409
     * `weight_pending` with the lines (`items`: id and name). Weighing or voiding the line frees the bill.
     *
     * @throws PosActionException
     */
    public static function assertWeighed(Order $order): void
    {
        $pending = \App\Models\OrderItem::query()
            ->where('order_id', $order->id)
            ->where('weight_status', \App\Domain\Pos\Orders\WeightStatus::AWAITING->value)
            ->where('kitchen_status', '!=', 'void')
            ->whereNull('voided_at')
            ->orderBy('id')
            ->get(['id', 'product_name', 'variant_name']);
        if ($pending->isEmpty()) {
            return;
        }

        throw PosActionException::conflict('weight_pending', "Og'irligi kiritilmagan taom bor: avval uni torting va og'irligini kiriting.", [
            'items' => $pending->map(fn (\App\Models\OrderItem $item) => [
                'id' => (int) $item->id,
                'name' => $item->product_name . ($item->variant_name ? " ({$item->variant_name})" : ''),
            ])->all(),
        ]);
    }

    /**
     * @throws PosActionException 409 with the current version when the terminal's is older
     */
    public static function checkVersion(Order $order, ?int $version): void
    {
        if ($version !== null && $version !== (int) $order->getAttribute('version')) {
            throw PosActionException::conflict('version_conflict', "Buyurtma boshqa qurilmada o'zgartirildi. Yangilab, qayta urinib ko'ring.", [
                'version' => (int) $order->getAttribute('version'),
            ]);
        }
    }

    public static function orderChanged(): PosActionException
    {
        return PosActionException::conflict('order_changed', "Schyot chiqqandan keyin buyurtma o'zgardi. Schyotni qayta tuzing.");
    }
}
