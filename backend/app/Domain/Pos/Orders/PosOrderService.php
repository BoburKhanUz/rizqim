<?php

namespace App\Domain\Pos\Orders;

use App\Domain\Fiscal\RefusedWaysOut;
use App\Domain\Pos\Contracts\KitchenStationResolver;
use App\Domain\Pos\Contracts\ManagerApprovals;
use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Billing\BillableOrder;
use App\Domain\Pos\Billing\CoveredOrders;
use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Contracts\PosOrderOpener;
use App\Domain\Pos\Kitchen\Tickets\KitchenTicketRequests;
use App\Domain\Pos\Accounts\PosOwnerAlerts;
use App\Domain\Pos\Setup\PosSettings;
use App\Enums\DiningTableKind;
use App\Enums\FireMode;
use App\Enums\KitchenItemStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Events\Broadcast\KitchenItemStatusChangedBroadcast;
use App\Events\Broadcast\OrderBillRequestedBroadcast;
use App\Events\Broadcast\OrderCreatedBroadcast;
use App\Events\Broadcast\OrderItemsChangedBroadcast;
use App\Events\Broadcast\OrderStatusChangedBroadcast;
use App\Models\AutoGuestItem;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Modifier;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderChargeWaiver;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Support\Money;
use App\Support\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * POS hall orders (P3-12, docs/POS_SPEC.md §2.4–2.10, research R1–R4, R11, R26): open an order (a table, room or
 * tapchan, or none), add rounds of lines, send them to the kitchen (held lines only by name), void a line, change the
 * guests, move the order to another table, merge two orders, waive or restore a charge line. Every mutation runs under
 * the order's row lock, checks the version the client last saw (409 when another device changed it meanwhile), bumps
 * it, recalculates the charges (PosChargesCalculator), is audited (with the terminal) and announced on the branch's
 * channels (order.items_changed). P3-37: a discount (percent or amount) with the cashier's own limit.
 *
 * The staff member's access to the order's branch is the caller's check (StaffOrderScope); the permissions an action
 * needs beyond orders.manage (orders.void_item, orders.discount, orders.cancel) are checked here, where a one-time
 * manager approval token (ManagerApprovals, P3-18) stands in for a missing one. A waiter changes only their own
 * orders (WaiterAccess, POS_SPEC 11). Voids after sending, waived charges and cancellations alert the owner
 * (PosOrderAlerts, R20).
 */
class PosOrderService implements PosOrderOpener
{
    /** Statuses a POS order is still open (and editable) in. */
    public const OPEN_STATUSES = [OrderStatus::ACCEPTED, OrderStatus::PREPARING];

    public function __construct(
        protected PosLineBuilder $lines,
        protected PosChargesCalculator $charges,
        protected OrderStatusService $orderStatus,
        protected PermissionService $permissions,
        protected AuditLogger $audit,
        protected WaiterAccess $waiters,
        protected PosOrderAlerts $alerts,
    ) {}

    /**
     * The contract (P3-17's "Keldi" and the POS endpoints): `heldItems` are a booking's pre-ordered lines, added on
     * hold with their due time.
     */
    public function open(
        int $branchId,
        string $channel,
        ?int $tableId,
        int $guestsCount,
        ?int $waiterId,
        ?int $deviceId,
        int $openedByUserId,
        ?int $bookingId = null,
        array $heldItems = [],
    ): Order {
        $branch = Branch::findOrFail($branchId);
        $actor = User::findOrFail($openedByUserId);
        // The contract allows pos_hall and pos_takeaway only
        $orderChannel = OrderChannel::from($channel);

        $table = $tableId !== null ? DiningTable::where('branch_id', $branch->id)->find($tableId) : null;
        if ($tableId !== null && $table === null) {
            throw ValidationException::withMessages(['table_id' => 'Stol yoki xona topilmadi.']);
        }

        return $this->openOrder($branch, $orderChannel, $table, $guestsCount, $waiterId, $deviceId, $actor, [
            'booking_id' => $bookingId,
            'held' => $this->heldLines($branch, $heldItems),
        ]);
    }

    /**
     * Opens the order. Options: `booking_id` (P3-17's column), `held` (parsed held lines), `items` (parsed first round),
     * `external_id` (the device's own id for the order: a repeat returns the order already opened), `send` (send the
     * first round's `now` lines at once), `note`, `queue_number` (P6-13: the number the till took from its block;
     * kept when allowed, else the order gets the next one, QueueNumbers), `business_date` (Y-m-d: the business day the
     * order belongs to when it is not today's — an order taken offline before the day's start and synced after it;
     * OrderStamp numbers it within that day). P6-25: `table_label` (the table plate of a counter order carried to the
     * table, module table_service: checked by the caller). P6-34: `pickup_at` (a takeaway picked up later, module
     * scheduled_pickup: checked by the caller; its lines are held until pickup_at − the prep time, ScheduledPickup).
     *
     * @param  array{booking_id?: ?int, held?: list<array<string, mixed>>, items?: list<array<string, mixed>>, external_id?: ?string, send?: bool, note?: ?string, queue_number?: ?int, business_date?: ?string, table_label?: ?string, pickup_at?: ?\DateTimeInterface, also_lock?: list<string>, auto_guest?: bool}  $options
     */
    public function openOrder(Branch $branch, OrderChannel $channel, ?DiningTable $table, int $guests, ?int $waiterId, ?int $deviceId, User $actor, array $options = []): Order
    {
        if ($table !== null && $channel !== OrderChannel::POS_HALL) {
            throw ValidationException::withMessages(['table_id' => "Olib ketish buyurtmasi stolga bog'lanmaydi."]);
        }

        $waiter = $this->waiter($branch, $waiterId, $actor);

        return DB::transaction(function () use ($branch, $channel, $table, $guests, $waiter, $deviceId, $actor, $options) {
            $externalId = $options['external_id'] ?? null;
            if ($externalId !== null) {
                $existing = Order::where('store_id', $branch->store_id)->where('channel', $channel->value)->where('external_id', $externalId)->first();
                if ($existing !== null) {
                    // The device's retry of an order it already opened; another branch's id is not this order
                    if ((int) $existing->branch_id !== (int) $branch->id) {
                        throw new PosOrderException("Bu external_id boshqa buyurtmaga tegishli.", 422, 'external_id_conflict');
                    }

                    return $existing;
                }
            }

            if ($table !== null) {
                // Two tills opening the same room at once: the table row is the lock
                $table = DiningTable::whereKey($table->id)->lockForUpdate()->firstOrFail();
                $this->assertSeatable($table, null);
            }

            $order = Order::create(array_filter([
                'store_id' => $branch->store_id,
                'branch_id' => $branch->id,
                // The staff member who opened it: a POS order has no customer account
                'user_id' => $actor->id,
                // Wave X (au1 F2): drawn again while another order holds it (the unique index spans every store)
                'short_code' => Order::drawShortCode('POS'),
                'status' => OrderStatus::ACCEPTED,
                'order_type' => $channel === OrderChannel::POS_HALL ? OrderType::DINE_IN->value : OrderType::PICKUP->value,
                'payment_method' => 'cash',
                'payment_owner' => 'STORE',
                'payment_status' => PaymentStatus::PENDING,
                'channel' => $channel->value,
                'external_id' => $externalId,
                'notes' => $options['note'] ?? null,
                'guests_count' => $guests,
                'hall_id' => $table?->hall_id,
                'table_id' => $table?->id,
                'hall_ref' => $table?->hall?->name,
                'table_ref' => $table?->name,
                'waiter_id' => $waiter?->id,
                'device_id' => $deviceId,
                'version' => 1,
                'subtotal' => '0.00',
                'total_price' => '0.00',
                'commission_amount' => '0.00',
                'booking_id' => $options['booking_id'] ?? null,
                // P6-13: the till's number (OrderStamp checks it on `creating`) and, offline, the day it was taken
                'queue_number' => $options['queue_number'] ?? null,
                'business_date' => $options['business_date'] ?? null,
                // P6-25: the plate number of a counter order carried to the table
                'table_label' => $options['table_label'] ?? null,
                // P6-34: a counter order for a later pickup (checked by the caller): its lines wait (ScheduledPickup)
                'pickup_at' => $options['pickup_at'] ?? null,
            ], fn ($value) => $value !== null));

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'user_id' => $actor->id,
                'status' => OrderStatus::ACCEPTED->value,
                'notes' => "POS: buyurtma ochildi ({$actor->name})",
            ]);

            // Round 1: the booking's pre-orders (held), the first lines, and the guests' tea and bread
            $first = [...($options['held'] ?? []), ...($options['items'] ?? [])];
            // Review L (LH 7): a bill opened for a moved dish: its guests had their tea and bread at the first table
            $guestLines = ($options['auto_guest'] ?? true) ? $this->autoGuestLines($order, 0, $guests) : [];
            // Review M2 (40P01): both adds below (and the caller's later round, `also_lock`) in one lock order: all their
            // variants first, then the batches, each in id order (StockLocks); the adds' own locks then return at once
            app(\App\Services\Catalog\StockLocks::class)->lock((int) $branch->id, [
                ...array_map(fn (array $line) => (string) $line['variant_uuid'], [...$first, ...$guestLines]),
                ...array_map('strval', $options['also_lock'] ?? []),
            ]);
            // Audit au3 H3 (POS_SPEC 6.4): "Keldi" always opens the order: a pre-ordered line that cannot be taken now
            // is still added held, flagged, with nothing taken (addHeld); the first lines are strict as ever
            $added = $this->lines->addHeld($order, $branch, $options['held'] ?? [], 1, $actor)
                ->merge($this->lines->add($order, $branch, $options['items'] ?? [], 1, $actor));
            $auto = $this->lines->add($order, $branch, $guestLines, 1, $actor, true);

            $this->charges->recalculate($order);

            if (!empty($options['send'])) {
                $this->fire($order, $actor, null);
            }
            if (isset($options['pickup_at'])) {
                app(\App\Domain\Pos\Takeaway\ScheduledPickup::class)->schedule($order, $branch, $actor);
            }

            $this->audit->record('pos.order_opened', $order, [], [], array_filter([
                'channel' => $channel->value,
                'table' => $table?->name,
                'guests' => $guests,
                'waiter_id' => $waiter?->id,
                'booking_id' => $options['booking_id'] ?? null,
                'lines' => $added->count() + $auto->count(),
            ], fn ($value) => $value !== null), ['actor' => $actor, 'store_id' => (int) $branch->store_id, 'branch_id' => (int) $branch->id]);

            // Queued, after commit; ids and status only
            event(new OrderCreatedBroadcast($order));

            return $order->refresh();
        });
    }

    /**
     * Adds a round of lines (R2): `now` lines go with the next send (or at once with $send), `hold` lines only when
     * sent by name. Returns the order and the new lines.
     *
     * @param  list<array<string, mixed>>  $lines  PosLineBuilder::parse()
     * @return array{order: Order, items: Collection<int, OrderItem>}
     */
    public function addRound(Order $order, int $version, User $actor, array $lines, bool $send = false, ?string $approvalToken = null): array
    {
        $items = collect();

        $order = $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $lines, $send, &$items) {
            $round = (int) $order->items()->max('round_no') + 1;
            /** @var Branch $branch */
            $branch = $order->branch;
            $items = $this->lines->add($order, $branch, $lines, $round, $actor);

            $this->charges->recalculate($order);
            $sent = [];
            if ($send) {
                $sent = $this->fire($order, $actor, $items->filter(fn (OrderItem $item) => $item->fire_mode === FireMode::NOW)->pluck('id')->map(fn ($id) => (int) $id)->all());
            }
            $this->reschedulePickup($order, $branch, $actor);

            $this->audit->record('pos.round_added', $order, [], [], [
                'round_no' => $round,
                'lines' => $items->map(fn (OrderItem $item) => $item->displayLine())->all(),
                'sent' => $send,
            ], ['actor' => $actor]);

            // Review P3-35 (P3W3 #8): lines sent with the round are announced as sent too
            return ['round_added', $items->pluck('id')->map(fn ($id) => (int) $id)->all(), $sent !== [] ? [['sent', $sent]] : []];
        }, $approvalToken);

        return ['order' => $order, 'items' => $items];
    }

    /**
     * P3-31: a round a till sold offline, applied at sync (POS_SPEC 5.3): no version check (the till could not see the
     * server's version; additions never clash with what changed meanwhile), the device's prices (those the dish had
     * since $menuTakenAt, review P3-35) and an oversold kazan accepted (PosLineBuilder::addOffline), then the charges, the send when the till sent it, the audit and the
     * announcement as for any round. $roundNo: the round to add to (1 when it is the round the order was opened with).
     *
     * @param  list<array<string, mixed>>  $lines  PosLineBuilder::parse() lines with client_line_id, unit_price, modifier_prices
     * @return array{order: Order, items: Collection<int, OrderItem>, flags: list<array<string, mixed>>, sent: list<int>}
     */
    public function offlineRound(Order $order, User $actor, array $lines, bool $send, ?int $roundNo = null, ?Carbon $menuTakenAt = null): array
    {
        return DB::transaction(function () use ($order, $actor, $lines, $send, $roundNo, $menuTakenAt) {
            $locked = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $this->assertMutable($locked);

            $round = $roundNo ?? (int) $locked->items()->max('round_no') + 1;
            /** @var Branch $branch */
            $branch = $locked->branch;
            $added = $this->lines->addOffline($locked, $branch, $lines, $round, $actor, $menuTakenAt);
            $items = $added['items'];

            $this->charges->recalculate($locked);
            $sent = $send ? $this->fire($locked, $actor, $items->filter(fn (OrderItem $item) => $item->fire_mode === FireMode::NOW)->pluck('id')->map(fn ($id) => (int) $id)->all()) : [];
            $this->reschedulePickup($locked, $branch, $actor);

            $this->audit->record('pos.round_added', $locked, [], [], [
                'round_no' => $round,
                'lines' => $items->map(fn (OrderItem $item) => $item->displayLine())->all(),
                'sent' => $send,
                'offline' => true,
            ], ['actor' => $actor]);

            $locked->forceFill(['version' => (int) $locked->version + 1])->save();
            $locked->refresh();
            event(new OrderItemsChangedBroadcast($locked, 'round_added', $items->pluck('id')->map(fn ($id) => (int) $id)->all()));
            if ($sent !== []) {
                event(new OrderItemsChangedBroadcast($locked, 'sent', $sent));
            }

            return ['order' => $locked, 'items' => $items, 'flags' => $added['flags'], 'sent' => $sent];
        });
    }

    /**
     * P6-34 (review P6W3 C4): a round added to an order waiting for its pickup time re-runs its schedule — a slower dish
     * brings the kitchen time forward, and a time already passed fires the order now (ScheduledPickup::schedule).
     */
    protected function reschedulePickup(Order $order, Branch $branch, User $actor): void
    {
        if ($order->getAttribute('pickup_at') !== null && $order->getAttribute('kitchen_fired_at') === null) {
            app(\App\Domain\Pos\Takeaway\ScheduledPickup::class)->schedule($order, $branch, $actor);
        }
    }

    /**
     * Sends lines to the kitchen (docs/POS_SPEC.md §2.8): without ids every unsent `now` line; held lines only when
     * their ids are given. Each gets its station (KitchenStationResolver, P3-13) and sent_at; the order's first send
     * starts it (accepted → preparing). 422 `nothing_to_send` when nothing is left to send.
     *
     * @param  list<int>|null  $itemIds
     */
    public function send(Order $order, int $version, User $actor, ?array $itemIds, ?string $approvalToken = null, ?Closure $unavailable = null): Order
    {
        return $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $itemIds, $unavailable) {
            $sent = $this->fire($order, $actor, $itemIds, $unavailable);
            if ($sent === []) {
                throw new PosOrderException("Oshxonaga yuboriladigan yangi taom yo'q.", 422, 'nothing_to_send');
            }

            $this->audit->record('pos.items_sent', $order, [], [], ['items' => $sent], ['actor' => $actor]);

            return ['sent', $sent];
        }, $approvalToken);
    }

    /**
     * Voids a line ("O'CHIRILDI", docs/POS_SPEC.md §2.10). Before it reached the kitchen: orders.manage, the stock and
     * kazan portion go back. Once sent (or after the bill was printed): orders.void_item or a manager's approval token,
     * a reason is required, and the portion goes back only when $restock says so (it was not cooked yet). A line the
     * kitchen already made (`ready` or `served`) never goes back: a $restock asked for it is ignored, the void is taken.
     * A combo counts as made as soon as one of its parts is.
     *
     * A counter order whose number is already `ready` but that is not paid (not closed) takes a void by the same
     * rules: it is neither closed nor cancelled, and a wrong line must not force the whole order to be cancelled.
     *
     * The last dish nobody paid for, beside paid bills: the order ends (endIfPaid()). $endPaid false: the offline queue,
     * whose next operation may add a dish to this very order (PosSyncService ends it once the queue is empty).
     */
    public function void(Order $order, int $version, User $actor, int $itemId, ?string $reason, ?string $approvalToken, ?bool $restock = null, bool $endPaid = true): Order
    {
        return $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $itemId, $reason, $approvalToken, $restock) {
            $item = OrderItem::where('order_id', $order->id)->whereKey($itemId)->lockForUpdate()->first();
            if ($item === null) {
                throw new PosOrderException('Taom topilmadi.', 404, 'item_not_found');
            }
            if ($item->isVoid()) {
                throw new PosOrderException("Bu taom allaqachon o'chirilgan.", 422, 'already_void');
            }

            $sent = $item->sent_at !== null;
            $guarded = $sent || $this->billLocked($order);
            $reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null;
            $approvedBy = null;
            if ($guarded) {
                if ($reason === null) {
                    throw ValidationException::withMessages(['reason' => "Oshxonaga yuborilgan taomni o'chirish sababini yozing."]);
                }
                $approvedBy = $this->authorizeOrApprove($actor, $order, Permission::ORDERS_VOID_ITEM, $approvalToken);
            }
            // A manager who approved the void also covers another waiter's order; else the token is the waiter rule's
            $approvedBy = $this->waiters->guard($order, $actor, $approvedBy === null ? $approvalToken : null, $approvedBy) ?? $approvedBy;

            $was = $item->kitchen_status;
            // Wave S: a line the kitchen already bumped (ready) or handed over (served) was cooked. "Not cooked: give
            // it back" cannot be true for it, so a restock asked for is ignored (never refused: the void goes through)
            // and the line is written off as a cooked void (docs/STOCK.md 11)
            $cooked = $sent && in_array($was, [KitchenItemStatus::READY, KitchenItemStatus::SERVED], true);
            // A combo line is `ready` only when every part is (ComboKitchen::rollUp), so with one part made and one
            // still cooking it reads `sent`. One cooked part is enough: the combo is voided whole (its parts take
            // its void_restock, ComboKitchen::cascade), so the whole combo is not returned and the stock sweep writes
            // off every part that was sent, the ones still cooking too (docs/STOCK.md 11)
            if ($sent && !$cooked && $item->isComboLine()) {
                $cooked = $item->comboChildren()->get()->contains(
                    fn (OrderItem $part) => in_array($part->kitchen_status, [KitchenItemStatus::READY, KitchenItemStatus::SERVED], true),
                );
            }
            $restockIgnored = $cooked && $restock === true;
            // Whether the stock and the portion go back; kept on the line (void_restock) as the audit row says it
            $returned = $cooked ? false : ($restock ?? !$sent);
            $item->forceFill([
                'kitchen_status' => KitchenItemStatus::VOID->value,
                'voided_at' => now(),
                'voided_by' => $actor->id,
                'void_reason' => $reason,
                'void_restock' => $returned,
            ])->save();
            // P6-21 (review C9): the last line its course still waited for may be this one
            app(PosCourses::class)->lineVoided($order, $item, $was);

            if ($returned) {
                $this->lines->release($item);
            }

            $this->charges->recalculate($order);

            $this->audit->record('pos.item_voided', $order, [], [], array_filter([
                'item_id' => (int) $item->id,
                'line' => $item->displayLine(),
                'amount' => (string) $item->total_price,
                'sent' => $sent,
                'reason' => $reason,
                'approved_by' => $approvedBy,
                'restocked' => $returned,
                'restock_ignored' => $restockIgnored ? true : null,
            ], fn ($value) => $value !== null), ['actor' => $actor]);

            if ($sent) {
                // The kitchen shows it struck through ("O'CHIRILDI")
                event(new KitchenItemStatusChangedBroadcast($order, $item));
                app(KitchenTicketRequests::class)->voided($order, [(int) $item->id => $was], $actor);
                $this->alerts->voidedAfterSend($order, $item, $actor, $approvedBy, $reason);
            }

            return ['voided', [(int) $item->id]];
        }, null, false, true, $endPaid);
    }

    /**
     * Changes the number of guests: the per-guest charges follow, and guests who joined get the "choy-non" items
     * (AutoGuestItem) as a new round. Guests leaving take nothing off (it was served; void a line instead), and
     * guests coming back get only what the order's automatic lines do not hold yet (autoGuestLines).
     */
    public function setGuests(Order $order, int $version, User $actor, int $guests, ?string $approvalToken = null): Order
    {
        return $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $guests) {
            $before = (int) ($order->guests_count ?? 0);
            $order->forceFill(['guests_count' => $guests])->save();

            $items = collect();
            if ($guests > $before) {
                /** @var Branch $branch */
                $branch = $order->branch;
                $round = (int) $order->items()->max('round_no') + 1;
                $items = $this->lines->add($order, $branch, $this->autoGuestLines($order, $before, $guests), $round, $actor, true);
            }

            $this->charges->recalculate($order);
            $this->audit->record('pos.guests_changed', $order, ['guests_count' => $before], ['guests_count' => $guests], [], ['actor' => $actor]);

            return ['guests_changed', $items->pluck('id')->map(fn ($id) => (int) $id)->all()];
        }, $approvalToken);
    }

    /**
     * Moves the order to another table, room or tapchan of its branch (R26): the hall's service charge and the new
     * place's room tariff and minimum spend apply from now on (the day type stays the one the order opened on).
     */
    public function move(Order $order, int $version, User $actor, DiningTable $target, ?string $approvalToken = null): Order
    {
        return $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $target) {
            if ($order->channel !== OrderChannel::POS_HALL) {
                throw new PosOrderException("Olib ketish buyurtmasini stolga ko'chirib bo'lmaydi.", 422, 'not_hall_order');
            }
            if ((int) $target->branch_id !== (int) $order->branch_id) {
                throw new PosOrderException('Stol topilmadi.', 404, 'table_not_found');
            }
            if ($order->table_id !== null && (int) $order->table_id === (int) $target->id) {
                throw new PosOrderException('Buyurtma allaqachon shu stolda.', 422, 'same_table');
            }

            $target = DiningTable::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $this->assertSeatable($target, (int) $order->id);

            $before = ['table_id' => $order->table_id, 'table_ref' => $order->table_ref, 'hall_ref' => $order->hall_ref];
            $order->forceFill([
                'table_id' => $target->id,
                'hall_id' => $target->hall_id,
                'table_ref' => $target->name,
                'hall_ref' => $target->hall?->name,
            ])->save();

            $this->charges->recalculate($order);
            $this->audit->record('pos.order_moved', $order, $before, [
                'table_id' => (int) $target->id, 'table_ref' => $target->name, 'hall_ref' => $target->hall?->name,
            ], [], ['actor' => $actor]);
            app(KitchenTicketRequests::class)->moved($order, $before['table_ref']);

            return ['moved', []];
        }, $approvalToken);
    }

    /**
     * Review L (LH 7): moves one dish, or a part of its quantity, to another open hall order ($to) or to a new bill at a
     * free table ($table). The line goes as it is: kitchen state, sent and ready times, course, note, modifiers, price
     * and what it took from the stock or the qozon; nothing is cooked, sent or taken again. A part becomes a line of
     * its own whose quantity, sum and stock add up with the rest to what the line was.
     *
     * - Free until a guest bill of either order is printed; then as a void of a printed bill: orders.void_item or a
     *   manager's approval. The waiter rule holds for both orders, one approval covers the pair (as merge).
     * - A dish on a bill being paid (a part of it too) stays: 409 `paid_bill_affected`.
     * - The seat is dropped (its number is of the first table); the round is the target's next one.
     * - The last dish to a free table: the whole order moves (move()), with its guests, discount and booking.
     * - The last dish to another order: the emptied order is closed quietly, as merge does, and its guests go along,
     *   unless something is still owed or kept there (a booking, a payment, the room's fee or minimum spend).
     * - The last dish nobody paid for, beside paid bills: the order ends as a paid one (endIfPaid()).
     * - Both orders' charges and percent discounts are worked out again; an amount discount stays where it was given.
     *
     * No version of the target: a dish added there overwrites nothing. The source's version stops two devices moving
     * the same dish (409 `version_conflict`).
     *
     * L review F5: the emptied order's discount (of either kind) and its waived charges do not go along, as with a
     * merge. With $askLost that is refused before it happens (409 `move_loses` with MergePreview's answer; all is
     * rolled back, the approval still stands), so the device can name them and send the move again without it.
     *
     * @return array{source: Order, target: Order, item: OrderItem, source_closed: bool, lost_discount: string|null, lost_waived: list<array{charge: string, label: string, amount: string}>}
     */
    public function moveItem(Order $source, int $version, User $actor, int $itemId, ?Quantity $quantity, ?Order $to, ?DiningTable $table, ?int $guests = null, ?string $approvalToken = null, bool $askLost = false): array
    {
        if ($to !== null && (int) $to->id === (int) $source->id) {
            throw new PosOrderException('Taom allaqachon shu buyurtmada.', 422, 'same_order');
        }

        return DB::transaction(function () use ($source, $version, $actor, $itemId, $quantity, $to, $table, $guests, $approvalToken, $askLost) {
            // Both rows in id order, so two moves the other way round (or a merge) cannot deadlock
            $locked = Order::whereIn('id', array_filter([$source->id, $to?->id]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            /** @var Order $first */
            $first = $locked->get($source->id);
            $target = $to !== null ? $locked->get($to->id) : null;

            if ($table !== null) {
                if ((int) $table->branch_id !== (int) $first->branch_id) {
                    throw new PosOrderException('Stol topilmadi.', 404, 'table_not_found');
                }
                if ($first->table_id !== null && (int) $first->table_id === (int) $table->id) {
                    throw new PosOrderException('Taom allaqachon shu stolda.', 422, 'same_table');
                }
                // Two devices opening a bill there at once: the table row is the lock
                $table = DiningTable::whereKey($table->id)->lockForUpdate()->firstOrFail();
                if (CoveredOrders::without(Order::where('table_id', $table->id)->whereIn('status', array_map(fn (OrderStatus $status) => $status->value, self::OPEN_STATUSES)))->exists()) {
                    throw new PosOrderException("Bu stolda ochiq hisob bor. Ro'yxatni yangilab, taomni o'sha hisobga o'tkazing.", 409, 'table_has_order');
                }
                if ($this->isWholeOrder($first, $itemId, $quantity)) {
                    $moved = $this->move($first, $version, $actor, $table, $approvalToken);

                    return ['source' => $moved, 'target' => $moved, 'item' => OrderItem::whereKey($itemId)->firstOrFail(), 'source_closed' => false, 'lost_discount' => null, 'lost_waived' => []];
                }
            }

            $result = null;
            $after = $this->mutate($first, $version, $actor, function (Order $source) use ($actor, $itemId, $quantity, &$target, $table, $guests, $approvalToken, $askLost, &$result) {
                $item = OrderItem::where('order_id', $source->id)->whereKey($itemId)->lockForUpdate()->first();
                if ($item === null) {
                    throw new PosOrderException('Taom topilmadi.', 404, 'item_not_found');
                }
                if ($item->isVoid()) {
                    throw new PosOrderException("Bu taom allaqachon o'chirilgan.", 422, 'already_void');
                }
                $this->assertMovable($source, $item, $target);
                $part = $this->movedPart($item, $quantity);
                // What the source would lose, while its last dish still stands on it
                $loses = $target !== null && $this->isWholeOrder($source, $itemId, $quantity) ? app(MergePreview::class)->of($target, $source) : null;

                // The bill-lock rule of a void: printed for the guest, so a manager decides
                $approvedBy = null;
                if ($this->billLocked($source) || ($target !== null && $this->billLocked($target))) {
                    $approvedBy = $this->authorizeOrApprove($actor, $source, Permission::ORDERS_VOID_ITEM, $approvalToken);
                    $approvalToken = $approvedBy === null ? $approvalToken : null;
                }
                $approvedBy = $this->waiters->guard($source, $actor, $approvalToken, $approvedBy) ?? $approvedBy;

                if ($target === null) {
                    /** @var Branch $branch */
                    $branch = $source->branch;
                    $target = $this->openOrder($branch, OrderChannel::POS_HALL, $table, $guests ?? 1, $actor->role === \App\Enums\UserRole::WAITER ? null : ($source->waiter_id !== null ? (int) $source->waiter_id : null), $source->device_id !== null ? (int) $source->device_id : null, $actor, ['auto_guest' => false]);
                    // The guests who went there are not at the first table any more (never below one, and never under
                    // a bill already being paid)
                    if ($source->guests_count !== null && !$this->hasTakenBills($source)) {
                        $source->forceFill(['guests_count' => max(1, (int) $source->guests_count - ($guests ?? 1))])->save();
                    }
                } else {
                    $approvedBy = $this->waiters->guard($target, $actor, $approvedBy === null ? $approvalToken : null, $approvedBy) ?? $approvedBy;
                }

                $from = $source->table_ref ?? "#{$source->short_code}";
                $place = $target->table_ref ?? "#{$target->short_code}";
                $line = $item->displayLine();
                $was = $item->kitchen_status;
                $sent = $item->sent_at !== null;
                $moved = $item;
                $target = $this->mutate($target, (int) $target->version, $actor, function (Order $target) use ($item, $part, $from, $actor, $source, $approvedBy, $sent, &$moved) {
                    $round = (int) $target->items()->max('round_no') + 1;
                    $moved = $this->transferLine($item, $part, $target, $round, $from);
                    if ($sent && $target->status === OrderStatus::ACCEPTED) {
                        $this->startOrder($target, $actor, "POS: pishayotgan taom ko'chirildi ({$actor->name})");
                    }
                    $this->charges->recalculate($target);
                    $this->audit->record('pos.item_moved_in', $target, [], [], array_filter([
                        'item_id' => (int) $moved->id,
                        'line' => $moved->displayLine(),
                        'amount' => (string) $moved->total_price,
                        'from_order' => $source->uuid,
                        'from_place' => $from,
                        // From this version on a device knows of it (the offline void: PosSyncApplier::partsOf)
                        'version' => (int) $target->version + 1,
                        'approved_by' => $approvedBy,
                    ], fn ($value) => $value !== null), ['actor' => $actor]);

                    return ['item_moved', [(int) $moved->id]];
                }, null, false);

                // P6-21: what is left of its course may be ready now
                if ($part === null) {
                    app(PosCourses::class)->lineVoided($source, $item, $was);
                }
                $this->charges->recalculate($source);
                $closed = $part === null && $this->closeEmptied($source, $target, $actor);
                $lost = $closed && $loses !== null ? $loses['lost'] : null;
                $lostDiscount = $lost !== null && Money::of($lost['discount'])->isPositive() ? $lost['discount'] : null;
                if ($askLost && $loses !== null && $lost !== null && ($lostDiscount !== null || $lost['waived'] !== [])) {
                    throw new PosOrderException("Bu hisobdagi oxirgi taom: u ko'chsa hisob yopiladi, chegirmasi va olib tashlangan haqlari yangi hisobga o'tmaydi.", 409, 'move_loses', $loses);
                }
                $this->audit->record('pos.item_moved_out', $source, [], [], array_filter([
                    'item_id' => $itemId,
                    'moved_item_id' => (int) $moved->id,
                    'line' => $moved->displayLine(),
                    'of' => $part !== null ? $line : null,
                    'amount' => (string) $moved->total_price,
                    'to_order' => $target->uuid,
                    'to_place' => $place,
                    // From this version on a device knows of it (the offline send: PosSyncApplier::movedPieces)
                    'version' => (int) $source->version + 1,
                    'approved_by' => $approvedBy,
                    'lost_discount' => $lostDiscount,
                    'lost_discount_reason' => $lostDiscount !== null ? $lost['discount_reason'] : null,
                    'lost_waived' => ($lost['waived'] ?? []) ?: null,
                ], fn ($value) => $value !== null), ['actor' => $actor]);

                $result = ['item' => $moved, 'source_closed' => $closed, 'lost_discount' => $lostDiscount, 'lost_waived' => $lost['waived'] ?? []];

                app(KitchenTicketRequests::class)->dishMoved($source, $target, $itemId, $moved, $from, $place, $actor);
                \App\Events\OrderItemMoved::dispatch((int) $source->store_id, (int) $source->branch_id, (int) $source->id, (int) $target->id, $itemId, (int) $moved->id, (string) $moved->getRawOriginal('quantity'), $sent, $source->table_ref, $target->table_ref, (int) $actor->id);

                return ['item_moved', [$itemId]];
            }, null, false);

            // Nothing left there either when the rest had been paid: mutate() ended it as a paid order (endIfPaid)
            $result['source_closed'] = $result['source_closed'] || $after->getAttribute('closed_at') !== null;

            /** @var Order $target */
            return ['source' => $after, 'target' => $target->refresh()] + $result;
        });
    }

    /** Whether taking $quantity of the line leaves the order without a dish. */
    private function isWholeOrder(Order $order, int $itemId, ?Quantity $quantity): bool
    {
        $live = OrderItem::where('order_id', $order->id)->where('kitchen_status', '!=', KitchenItemStatus::VOID->value)->limit(2)->get(['id', 'quantity']);

        return $live->count() === 1 && (int) $live->first()->id === $itemId
            && ($quantity === null || $quantity->compareTo($live->first()->getRawOriginal('quantity')) === 0);
    }

    /**
     * What keeps a dish where it is: an order that is not an open hall order of the same branch, a banquet's dish, a
     * dish (or a share of it) on a bill being paid.
     */
    private function assertMovable(Order $source, OrderItem $item, ?Order $target): void
    {
        if ($source->channel !== OrderChannel::POS_HALL || ($target !== null && ($target->channel !== OrderChannel::POS_HALL || (int) $target->branch_id !== (int) $source->branch_id))) {
            throw new PosOrderException("Taomni faqat bitta filialdagi zal buyurtmalari orasida ko'chirish mumkin.", 422, 'move_not_allowed');
        }
        if ($target !== null && !in_array($target->status, self::OPEN_STATUSES, true)) {
            throw new PosOrderException("Tanlangan hisob yopilgan. Ro'yxatni yangilab, boshqasini tanlang.", 409, 'target_closed');
        }
        $banquet = array_filter([$source, $target], fn (?Order $order) => $order !== null && Money::of($order->getAttribute('banquet_amount') ?? '0')->isPositive());
        if ($banquet !== [] || \App\Models\BanquetEventLine::where('order_item_id', $item->id)->exists()) {
            throw new PosOrderException("Banket buyurtmasidagi taomni ko'chirib bo'lmaydi.", 422, 'banquet_order');
        }
        if ($this->isPaidFor($item)) {
            throw new PosOrderException("Bu taomning puli (yoki bir qismi) olingan: u shu hisobda qoladi. Ko'chirish uchun avval o'sha to'lovni qaytaring.", 409, 'paid_bill_affected');
        }
    }

    /** The dish, or a share of it, is on a bill being paid: it stays as it is until that payment is refunded. */
    public function isPaidFor(OrderItem $item): bool
    {
        return \App\Models\OrderBillItem::where('order_item_id', $item->id)
            ->whereHas('bill', fn ($bill) => $bill->where('status', '!=', BillStatus::VOID->value)
                ->where(fn ($query) => $query->where('status', BillStatus::PAID->value)
                    ->orWhereExists(fn ($payments) => $payments->selectRaw('1')->from('payments')->whereColumn('payments.bill_id', 'order_bills.id'))))
            ->exists();
    }

    /**
     * The part to take off the line; null: the whole line. A dish sold by the piece (a combo too) is divided in
     * whole pieces. By weight: not before it is weighed, and not with modifiers, which such a line has once for all
     * its weight (OrderLineBuilder::lineTotal, Consumption::soldLine): two lines would take them twice.
     */
    private function movedPart(OrderItem $item, ?Quantity $quantity): ?Quantity
    {
        $has = Quantity::of($item->getRawOriginal('quantity') ?? 0);
        if ($quantity === null || $quantity->compareTo($has) === 0) {
            return null;
        }
        $measured = $item->unit->isMeasured();
        if (!$quantity->isPositive() || $quantity->isGreaterThan($has) || (!$measured && !$quantity->isWhole())) {
            throw new PosOrderException("Miqdor noto'g'ri: buyurtmada {$item->quantityLabel()} bor.", 422, 'quantity_invalid', ['available' => $has->toString()]);
        }
        if ($item->weight_status === WeightStatus::AWAITING) {
            throw new PosOrderException("Taom hali tortilmagan: uni bo'lib bo'lmaydi. Butunligicha o'tkazing yoki avval og'irligini kiriting.", 422, 'weight_pending');
        }
        if ($measured && $item->modifiers) {
            throw new PosOrderException("Qo'shimchasi bor tortiladigan taomni bo'lib bo'lmaydi: butunligicha o'tkazing.", 422, 'not_divisible');
        }

        return $quantity;
    }

    /**
     * The line at its new order: the row itself ($part null; ComboKitchen takes a combo's parts along), or a new one
     * for the part, with the rest left on the old.
     */
    private function transferLine(OrderItem $item, ?Quantity $part, Order $target, int $round, string $from): OrderItem
    {
        $place = [
            'order_id' => (int) $target->id,
            'round_no' => $round,
            'seat_no' => null,
            // The automatic choy-non of the target counts its own guests' lines only (autoGuestLines)
            'auto_guest' => false,
            'moved_from' => mb_substr($from, 0, 120),
        ];
        if ($part === null) {
            $item->unsetRelation('order')->forceFill($place)->save();
            if ($item->isComboLine()) {
                OrderItem::withComboParts()->where('combo_parent_id', $item->id)->update(['moved_from' => $place['moved_from'], 'updated_at' => now()]);
            }

            return $item;
        }

        $has = Quantity::of($item->getRawOriginal('quantity'));
        $moved = $this->splitOff($item, $part, $has, $place);
        if ($item->isComboLine()) {
            $parts = $item->combo_parts ?? [];
            foreach ($item->comboChildren()->get() as $child) {
                $all = Quantity::of($child->getRawOriginal('quantity'));
                // A part's quantity is its pieces per combo × the combos (ComboKitchen::createParts)
                $share = Quantity::of($all->toBigDecimal()->multipliedBy($part->toBigDecimal())->dividedBy($has->toBigDecimal(), 3, RoundingMode::HalfUp));
                $new = $this->splitOff($child, $share, $all, ['combo_parent_id' => (int) $moved->id] + $place);
                foreach ($parts as $k => $row) {
                    if ((int) ($row['item_id'] ?? 0) === (int) $child->id) {
                        $parts[$k]['item_id'] = (int) $new->id;
                    }
                }
            }
            $moved->forceFill(['combo_parts' => $parts])->saveQuietly();
        }

        return $moved;
    }

    /**
     * Takes $part of $has off the line into a copy of it: the sums, and what the line took from the stock and the
     * qozon, add up to what they were. The copy keeps every time and state, `created_at` too (the moment it is costed at).
     *
     * @param  array<string, mixed>  $place
     */
    private function splitOff(OrderItem $item, Quantity $part, Quantity $has, array $place): OrderItem
    {
        $rest = $has->minus($part);
        $total = Money::of($item->total_price);
        $share = Money::of(BigDecimal::of($total->toString())->multipliedBy($part->toBigDecimal())->dividedBy($has->toBigDecimal(), 0, RoundingMode::HalfUp));
        // The rest keeps what it needs of the stock taken; the part has what was taken for it
        $stock = $item->stock_taken !== null ? Quantity::of($item->stock_taken) : null;
        $stockRest = $stock === null ? null : ($stock->isLessThan($rest) ? $stock : $rest);
        $batch = $item->batch_quantity !== null ? Quantity::of($item->batch_quantity) : null;
        $batchPart = $batch === null ? null : Quantity::of($batch->toBigDecimal()->multipliedBy($part->toBigDecimal())->dividedBy($has->toBigDecimal(), 3, RoundingMode::HalfUp));

        $batchRest = $batch !== null && $batchPart !== null ? $batch->minus($batchPart) : null;
        // Sold past the kazan's count: as the stock, the rest keeps what it needs of what the count gave
        [$counted, $countedRest] = [null, null];
        if ($batchRest !== null && $item->batch_taken !== null) {
            $counted = Quantity::of($item->batch_taken);
            $countedRest = $counted->isLessThan($batchRest) ? $counted : $batchRest;
        }

        $copy = $item->replicate();
        $copy->unsetRelations()->forceFill($place + [
            'quantity' => $part->toString(),
            'total_price' => $share->toString(),
            'stock_taken' => $stock !== null && $stockRest !== null && $stock->isGreaterThan($stockRest) ? $stock->minus($stockRest)->toString() : null,
            'batch_quantity' => $batchPart?->toString(),
            'batch_taken' => $counted?->minus($countedRest)->toString(),
            'split_from_id' => (int) $item->id,
            // A device's own id names one line: the rest keeps it
            'client_line_id' => null,
            'created_at' => $item->created_at,
        ])->save();

        $item->forceFill([
            'quantity' => $rest->toString(),
            'total_price' => $total->minus($share)->toString(),
            'stock_taken' => $stockRest !== null && $stockRest->isPositive() ? $stockRest->toString() : null,
            'batch_quantity' => $batchRest?->toString(),
            'batch_taken' => $countedRest?->toString(),
        ])->save();

        return $copy;
    }

    /**
     * Closes an order whose last dish went to $target, as merge closes its source, its guests with it. It stays open
     * when something is still owed or kept there: a booking, a payment, the room's fee, the minimum spend. Its discount
     * and waived charges end with it (moveItem() names them: MergePreview).
     */
    private function closeEmptied(Order $source, Order $target, User $actor): bool
    {
        $charged = fn (string $column) => Money::of($source->getAttribute($column) ?? '0')->isPositive();
        if (OrderItem::where('order_id', $source->id)->where('kitchen_status', '!=', KitchenItemStatus::VOID->value)->exists()
            || $source->getAttribute('booking_id') !== null || $charged('room_fee_amount') || $charged('min_spend_topup_amount')
            || $this->hasTakenBills($source) || Payment::where('order_id', $source->id)->where('status', PaymentStatus::PAID->value)->exists()) {
            return false;
        }

        OrderBill::where('order_id', $source->id)
            ->whereIn('status', [BillStatus::OPEN->value, BillStatus::PRINTED->value])
            ->update(['status' => BillStatus::VOID->value, 'voided_at' => now(), 'updated_at' => now()]);

        // The guests are at the other table now: its charges per guest follow
        Order::whereKey($target->id)->update(['guests_count' => (int) ($target->guests_count ?? 0) + (int) ($source->guests_count ?? 0)]);
        $this->charges->recalculate($target->refresh());

        OrderChargeWaiver::where('order_id', $source->id)->delete();
        $from = $source->status;
        $source->forceFill([
            'status' => OrderStatus::CANCELED->value,
            'cancel_reason' => \App\Enums\CancelReason::OTHER->value,
            'cancel_note' => "Taomlari #{$target->short_code} buyurtmasiga ko'chirildi",
            'cancelled_by' => $actor->id,
        ])->save();
        $this->charges->recalculate($source);
        OrderStatusHistory::create([
            'order_id' => $source->id,
            'user_id' => $actor->id,
            'from_status' => $from->value,
            'status' => OrderStatus::CANCELED->value,
            'notes' => "POS: taomlari #{$target->short_code} buyurtmasiga ko'chirildi ({$actor->name})",
        ]);
        event(new OrderStatusChangedBroadcast($source));

        return true;
    }

    /**
     * Merges $source into $target (R26: two tables become one bill): the source's lines move over (their rounds after
     * the target's), its guests are added, its charge waivers and its discount are dropped (MergePreview), and the source is cancelled quietly ("merged
     * into #…", no customer alert, no stock movement: the lines live on in the target). Both must be open POS hall
     * orders of the same branch with no printed bill and no payment.
     */
    public function merge(Order $target, int $version, Order $source, int $sourceVersion, User $actor, ?string $approvalToken = null): Order
    {
        if ((int) $target->id === (int) $source->id) {
            throw new PosOrderException("Buyurtmani o'zi bilan birlashtirib bo'lmaydi.", 422, 'same_order');
        }

        return DB::transaction(function () use ($target, $version, $source, $sourceVersion, $actor, $approvalToken) {
            // Both rows locked in id order, so two merges the other way round cannot deadlock
            $locked = Order::whereIn('id', [$target->id, $source->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            /** @var Order $source */
            $source = $locked->get($source->id);

            $sourceItems = [];
            $movedBooking = null;
            $target = $this->mutate($locked->get($target->id), $version, $actor, function (Order $target) use ($source, $sourceVersion, $actor, $approvalToken, &$sourceItems, &$movedBooking) {
                // The waiter rule for both orders: one manager's approval covers the pair
                $approvedBy = $this->waiters->guard($target, $actor, $approvalToken);
                $this->assertMutable($source);
                $this->waiters->guard($source, $actor, $approvedBy === null ? $approvalToken : null, $approvedBy);
                if ((int) $source->version !== $sourceVersion) {
                    throw new PosOrderException("Qo'shiladigan buyurtma boshqa qurilmada o'zgartirildi. Qayta yuklang.", 409, 'version_conflict', ['source_version' => (int) $source->version]);
                }
                if ((int) $source->branch_id !== (int) $target->branch_id || $source->channel !== OrderChannel::POS_HALL || $target->channel !== OrderChannel::POS_HALL) {
                    throw new PosOrderException("Faqat bitta filialdagi zal buyurtmalarini birlashtirish mumkin.", 422, 'merge_not_allowed');
                }
                if ($this->billLocked($source) || $this->billLocked($target)) {
                    throw new PosOrderException("Schyoti chiqarilgan buyurtmani birlashtirib bo'lmaydi.", 422, 'bill_locked');
                }
                if (Payment::where('order_id', $source->id)->where('status', PaymentStatus::PAID->value)->exists()) {
                    throw new PosOrderException("To'lovi bor buyurtmani birlashtirib bo'lmaydi.", 422, 'has_payments');
                }
                // Audit au3: the source's bills not handed out yet (open; a printed one refused the merge above) are
                // voided with it: its lines are the target's now and are billed there
                OrderBill::where('order_id', $source->id)
                    ->whereIn('status', [BillStatus::OPEN->value, BillStatus::PRINTED->value])
                    ->update(['status' => BillStatus::VOID->value, 'voided_at' => now(), 'updated_at' => now()]);

                // Review P3-35: a booking's order merged into another keeps its booking and deposits with the guests
                $sourceBooking = $source->getAttribute('booking_id') !== null ? (int) $source->getAttribute('booking_id') : null;
                $targetBooking = $target->getAttribute('booking_id') !== null ? (int) $target->getAttribute('booking_id') : null;
                if ($sourceBooking !== null && $targetBooking !== null && $sourceBooking !== $targetBooking) {
                    throw new PosOrderException("Ikkala buyurtma ham boshqa-boshqa bronga tegishli: ularni birlashtirib bo'lmaydi.", 422, 'merge_bookings_conflict');
                }
                if ($sourceBooking !== null && $targetBooking === null) {
                    $movedBooking = $this->moveBooking($sourceBooking, $source, $target, $actor);
                }

                $offset = (int) $target->items()->max('round_no');
                $sourceItems = $source->items()->pluck('id')->map(fn ($id) => (int) $id)->all();
                // P6-31: a combo's part lines move with it
                OrderItem::withComboParts()->where('order_id', $source->id)->update([
                    'order_id' => $target->id,
                    'round_no' => DB::raw('COALESCE(round_no, 1) + ' . $offset),
                    'updated_at' => now(),
                ]);

                $target->forceFill([
                    'guests_count' => (int) ($target->guests_count ?? 0) + (int) ($source->guests_count ?? 0),
                ])->save();
                $this->charges->recalculate($target);

                // Wave L: the journal keeps what the merge dropped (the till named it first: MergePreview)
                $dropped = [
                    'source_discount' => Money::of($source->discount)->isPositive() ? Money::of($source->discount)->toString() : null,
                    'source_waived' => OrderChargeWaiver::where('order_id', $source->id)->pluck('charge')->all() ?: null,
                ];
                OrderChargeWaiver::where('order_id', $source->id)->delete();
                $from = $source->status;
                $source->forceFill([
                    'status' => OrderStatus::CANCELED->value,
                    'cancel_reason' => \App\Enums\CancelReason::OTHER->value,
                    'cancel_note' => "#{$target->short_code} buyurtmasiga qo'shildi",
                    'cancelled_by' => $actor->id,
                    'version' => (int) $source->version + 1,
                ])->save();
                $this->charges->recalculate($source);
                OrderStatusHistory::create([
                    'order_id' => $source->id,
                    'user_id' => $actor->id,
                    'from_status' => $from->value,
                    'status' => OrderStatus::CANCELED->value,
                    'notes' => "POS: #{$target->short_code} buyurtmasiga birlashtirildi ({$actor->name})",
                ]);

                $this->audit->record('pos.orders_merged', $target, [], [], array_filter([
                    'source' => $source->uuid,
                    'source_table' => $source->table_ref,
                    'items' => count($sourceItems),
                    'booking_id' => $movedBooking?->id,
                ] + $dropped, fn ($value) => $value !== null), ['actor' => $actor]);

                event(new OrderStatusChangedBroadcast($source->refresh()));
                app(KitchenTicketRequests::class)->merged($target, $source, $sourceItems);

                return ['merged', $sourceItems];
            }, null, false);

            if ($movedBooking !== null) {
                // The booking's screens follow it to the order it lives on now (after commit)
                app(\App\Domain\Pos\Booking\BookingService::class)->changed($movedBooking);
            }

            return $target;
        });
    }

    /**
     * The merged-away order's booking moves to the order its guests sit at now: orders.booking_id, bookings.order_id
     * and the deposits not settled yet (booking_payments.order_id), so the target's bills can take the deposit and the
     * booking completes when the target ends. The source loses it: its quiet cancellation completes nothing.
     */
    protected function moveBooking(int $bookingId, Order $source, Order $target, User $actor): ?\App\Models\Booking
    {
        $booking = \App\Models\Booking::whereKey($bookingId)->lockForUpdate()->first();
        if ($booking === null) {
            return null;
        }

        $target->forceFill(['booking_id' => $booking->id])->save();
        $source->forceFill(['booking_id' => null])->save();
        \App\Models\BookingPayment::where('booking_id', $booking->id)
            ->where(fn ($query) => $query->where('order_id', $source->id)->orWhereNull('order_id'))
            ->update(['order_id' => $target->id, 'updated_at' => now()]);

        $booking->order_id = $target->id;
        $booking->version = $booking->version + 1;
        $booking->save();

        $this->audit->record('booking.order_merged', $booking, ['order_id' => (int) $source->id], ['order_id' => (int) $target->id], [
            'source' => $source->uuid,
            'target' => $target->uuid,
        ], ['actor' => $actor]);

        return $booking;
    }

    /**
     * Takes a charge line off the order with a reason (R6, R20): orders.discount or a manager's approval token.
     */
    public function waive(Order $order, int $version, User $actor, PosCharge $charge, string $reason, ?string $approvalToken): Order
    {
        return $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $charge, $reason, $approvalToken) {
            $approvedBy = $this->authorizeOrApprove($actor, $order, Permission::ORDERS_DISCOUNT, $approvalToken);
            $approvedBy = $this->waiters->guard($order, $actor, $approvedBy === null ? $approvalToken : null, $approvedBy) ?? $approvedBy;
            $amount = (string) $order->getAttribute($charge->column());

            OrderChargeWaiver::updateOrCreate(
                ['order_id' => $order->id, 'charge' => $charge->value],
                ['reason' => mb_substr(trim($reason), 0, 255), 'waived_by' => $actor->id, 'approved_by' => $approvedBy],
            );
            $this->charges->recalculate($order);

            $this->audit->record('pos.charge_waived', $order, [], [], array_filter([
                'charge' => $charge->value,
                'amount' => $amount,
                'reason' => trim($reason),
                'approved_by' => $approvedBy,
            ], fn ($value) => $value !== null), ['actor' => $actor]);
            $this->alerts->chargeWaived($order, $charge, $amount, trim($reason), $actor, $approvedBy);

            return ['charges_changed', []];
        }, null, false);
    }

    /**
     * P3-37: a discount on the order's dishes (POS_SPEC 2.10): `percent` (0 < value ≤ 100) stays a percent — worked out
     * again with every line change (PosChargesCalculator::discountOf) — or `amount` (0 < value ≤ the dishes); value 0
     * takes the discount off (that raises the bill: orders.manage is enough). Who: orders.discount, any discount; a
     * cashier (pos.take_payment) up to the branch's pos_settings.cashier_discount_max_percent (an amount by its
     * percent of the dishes) while no bill was printed; anyone else, or above it, a manager's approval token for
     * orders.discount. Refused once a bill of the order is being paid (409 `paid_bill_affected`: refund it first).
     * Audited (old and new), the owner alerted at pos_settings.alerts.discount_percent and above.
     */
    public function discount(Order $order, int $version, User $actor, string $kind, string $value, ?string $reason, ?string $approvalToken): Order
    {
        if (!in_array($kind, ['percent', 'amount'], true)) {
            throw ValidationException::withMessages(['kind' => "Chegirma turi percent yoki amount bo'lishi kerak."]);
        }
        $value = Money::of($value);
        $removing = $value->isZero();
        $reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null;
        if ($value->isNegative()) {
            throw ValidationException::withMessages(['value' => "Chegirma manfiy bo'lishi mumkin emas."]);
        }
        if (!$removing && $reason === null) {
            throw ValidationException::withMessages(['reason' => 'Chegirma sababini yozing.']);
        }
        if (!$removing && $kind === 'percent' && $value->isGreaterThan(100)) {
            throw ValidationException::withMessages(['value' => "Chegirma 100 foizdan oshmasligi kerak."]);
        }

        return $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $kind, $value, $removing, $reason, $approvalToken) {
            if ($this->hasTakenBills($order)) {
                throw new PosOrderException(
                    "Buyurtmaning schyoti to'lanmoqda yoki to'langan: chegirmani o'zgartirish uchun avval to'lovni qaytaring.",
                    409,
                    'paid_bill_affected',
                );
            }

            $items = $this->charges->compute($order)->itemsSubtotal;
            $before = $this->discountState($order);

            $approvedBy = null;
            $percent = null;
            if (!$removing) {
                if ($kind === 'amount' && $value->isGreaterThan($items)) {
                    throw ValidationException::withMessages(['value' => "Chegirma taomlar summasidan (" . PosOwnerAlerts::sum($items) . ") katta bo'lmasligi kerak."]);
                }
                // The discount as a percent of the dishes: what the cashier's limit and the owner's alert read
                $percent = $kind === 'percent' ? $value : ($items->isPositive() ? Money::of(BigDecimal::of($value->toString())->multipliedBy(100)->dividedBy($items->toString(), 2, RoundingMode::Up)) : Money::of(100));

                if (!$this->cashierMayDiscount($actor, $order, $kind, $value, $items)) {
                    $approvedBy = $this->authorizeOrApprove($actor, $order, Permission::ORDERS_DISCOUNT, $approvalToken);
                }
            }
            $approvedBy = $this->waiters->guard($order, $actor, $approvedBy === null ? $approvalToken : null, $approvedBy) ?? $approvedBy;

            $order->forceFill(($removing ? [
                'discount_kind' => null,
                'discount_value' => null,
                'discount_reason' => null,
                'discount_by' => null,
                'discount' => '0.00',
            ] : [
                'discount_kind' => $kind,
                'discount_value' => $value->toString(),
                'discount_reason' => $reason,
                'discount_by' => $actor->id,
            ]) + ['promo_code_id' => null, 'promo_note' => null])->save(); // P6-43: a discount set by hand replaces a promo code's
            $this->charges->recalculate($order);
            $after = $this->discountState($order);

            $this->audit->record('pos.order.discount', $order, $before, $after, array_filter([
                'items_subtotal' => $items->toString(),
                'percent' => $percent?->toString(),
                'approved_by' => $approvedBy,
                'removed' => $removing ?: null,
            ], fn ($value) => $value !== null), ['actor' => $actor]);

            if ($percent !== null) {
                $this->alerts->discountGiven($order, $kind, $value, $percent, (string) $reason, $actor, $approvedBy);
            }

            return ['charges_changed', []];
        }, null, false);
    }

    /**
     * P6-43: a store promo code as the order's discount (App\Domain\Pos\Vouchers\PosPromoService). `$columns` gets the
     * locked order and its dishes' subtotal and returns the discount columns to set (with `promo_code_id`; all null to
     * take the promo off). The cashier's discount limit does not apply (a valid code is the store's own offer); the
     * waiter rule does, and, as for discount(), 409 `paid_bill_affected` once a bill of the order is being paid.
     * Audited (`pos.order.promo`, old and new).
     *
     * @param  Closure(Order, Money): array<string, mixed>  $columns
     */
    public function promoDiscount(Order $order, int $version, User $actor, Closure $columns): Order
    {
        return $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $columns) {
            if ($this->hasTakenBills($order)) {
                throw new PosOrderException(
                    "Buyurtmaning schyoti to'lanmoqda yoki to'langan: chegirmani o'zgartirish uchun avval to'lovni qaytaring.",
                    409,
                    'paid_bill_affected',
                );
            }

            $items = $this->charges->compute($order)->itemsSubtotal;
            $before = $this->discountState($order) + ['promo_code_id' => $order->getAttribute('promo_code_id')];
            $order->forceFill($columns($order, $items))->save();
            $this->charges->recalculate($order);

            $this->audit->record('pos.order.promo', $order, $before, $this->discountState($order) + ['promo_code_id' => $order->getAttribute('promo_code_id')], [
                'items_subtotal' => $items->toString(),
            ], ['actor' => $actor]);

            return ['charges_changed', []];
        });
    }

    /**
     * Whether $actor gives this discount without a manager: orders.discount always; a cashier (pos.take_payment) up
     * to the branch's cashier_discount_max_percent, and only while no bill of the order was printed (the bill lock:
     * from then on a discount needs a manager, POS_SPEC 2.9).
     */
    protected function cashierMayDiscount(User $actor, Order $order, string $kind, Money $value, Money $items): bool
    {
        if ($this->permissions->allows($actor, Permission::ORDERS_DISCOUNT, $order)) {
            return true;
        }
        if ($this->billLocked($order) || !$this->permissions->allows($actor, Permission::POS_TAKE_PAYMENT, $order)) {
            return false;
        }

        $branch = $order->branch;
        $stored = $branch?->getAttribute('pos_settings');
        $limit = PosSettings::resolve(is_array($stored) ? $stored : null)['cashier_discount_max_percent'];
        if ($limit === null || !Money::of($limit)->isPositive()) {
            return false;
        }

        // An amount by its share of the dishes: amount × 100 ≤ items × limit, exactly
        return $kind === 'percent'
            ? $value->isLessThanOrEqualTo($limit)
            : BigDecimal::of($value->toString())->multipliedBy(100)->isLessThanOrEqualTo(BigDecimal::of($items->toString())->multipliedBy($limit));
    }

    /**
     * The order's discount as the audit log records it.
     *
     * @return array{kind: string|null, value: string|null, amount: string, reason: string|null}
     */
    protected function discountState(Order $order): array
    {
        $value = $order->getAttribute('discount_value');

        return [
            'kind' => $order->getAttribute('discount_kind'),
            'value' => $value !== null ? Money::of((string) $value)->toString() : null,
            'amount' => Money::of($order->discount)->toString(),
            'reason' => $order->getAttribute('discount_reason'),
        ];
    }

    /**
     * Puts a waived charge back (it raises the bill: orders.manage is enough).
     */
    public function restoreCharge(Order $order, int $version, User $actor, PosCharge $charge, ?string $approvalToken = null): Order
    {
        return $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $charge) {
            $deleted = OrderChargeWaiver::where('order_id', $order->id)->where('charge', $charge->value)->delete();
            if ($deleted === 0) {
                throw new PosOrderException("Bu qator olib tashlanmagan.", 422, 'not_waived');
            }

            $this->charges->recalculate($order);
            $this->audit->record('pos.charge_restored', $order, [], [], ['charge' => $charge->value, 'amount' => (string) $order->getAttribute($charge->column())], ['actor' => $actor]);

            return ['charges_changed', []];
        }, $approvalToken);
    }

    /**
     * Marks a line served at the table (POS_SPEC 2.8: sent → ready → served): a line the kitchen marked ready, or one
     * sent to a station without a kitchen display (tea, bread) that never will be. orders.manage; the waiter rule.
     */
    public function serve(Order $order, int $version, User $actor, int $itemId, ?string $approvalToken = null): Order
    {
        return $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $itemId) {
            $item = OrderItem::where('order_id', $order->id)->whereKey($itemId)->lockForUpdate()->first();
            if ($item === null) {
                throw new PosOrderException('Taom topilmadi.', 404, 'item_not_found');
            }
            if ($item->kitchen_status === KitchenItemStatus::SERVED) {
                throw new PosOrderException('Bu taom allaqachon berilgan.', 422, 'already_served');
            }
            if (!in_array($item->kitchen_status, [KitchenItemStatus::READY, KitchenItemStatus::SENT], true) || $item->sent_at === null) {
                throw new PosOrderException("Taom hali oshxonaga yuborilmagan yoki o'chirilgan: uni berib bo'lmaydi.", 422, 'item_not_ready');
            }

            $from = $item->kitchen_status;
            $item->forceFill([
                'kitchen_status' => KitchenItemStatus::SERVED->value,
                'ready_at' => $item->ready_at ?? now(),
            ])->save();

            $this->audit->record('pos.item_served', $order, ['kitchen_status' => $from->value], ['kitchen_status' => KitchenItemStatus::SERVED->value], [
                'item_id' => (int) $item->id,
                'line' => $item->displayLine(),
            ], ['actor' => $actor]);
            event(new KitchenItemStatusChangedBroadcast($order, $item));

            return ['served', [(int) $item->id]];
        }, $approvalToken);
    }

    /**
     * P6-21: "N-kursni yuborish" — sends the held lines of course $courseNo (PosCourses): each gets its station and
     * sent_at, the order starts on its first send; lines of the course added afterwards go with the next send. 422
     * `nothing_to_send` when the course has nothing left to send. orders.manage; the waiter rule. Never gated by the
     * module: an order that has courses always sends them.
     */
    public function sendCourse(Order $order, int $version, User $actor, int $courseNo, ?string $approvalToken = null): Order
    {
        return $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $courseNo) {
            $ids = app(PosCourses::class)->heldLines($order, $courseNo);
            $sent = $ids === [] ? [] : $this->fire($order, $actor, $ids);
            if ($sent === []) {
                throw new PosOrderException("{$courseNo}-kursda oshxonaga yuboriladigan taom yo'q.", 422, 'nothing_to_send', ['course_no' => $courseNo]);
            }

            $this->audit->record('pos.course_sent', $order, [], [], ['course_no' => $courseNo, 'items' => $sent], ['actor' => $actor]);

            return ['sent', $sent];
        }, $approvalToken);
    }

    /**
     * P6-25: the real weight of a "weight later" line (PosWeights): the quantity, the price (the line's own unit price),
     * who weighed it and when; the charges follow. A line weighed already may be weighed again only with
     * orders.void_item or a manager's approval token (it changes the price the guests were told). A line that does not
     * wait for a weight: 422 `not_weighed_line`. orders.manage; the waiter rule. Never gated by the module.
     */
    public function setWeight(Order $order, int $version, User $actor, int $itemId, Quantity $weight, ?string $approvalToken = null): Order
    {
        return $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $itemId, $weight, $approvalToken) {
            $item = OrderItem::where('order_id', $order->id)->whereKey($itemId)->lockForUpdate()->first();
            if ($item === null) {
                throw new PosOrderException('Taom topilmadi.', 404, 'item_not_found');
            }
            if ($item->isVoid()) {
                throw new PosOrderException("Bu taom o'chirilgan.", 422, 'already_void');
            }
            if ($item->weight_status === null) {
                throw new PosOrderException("Bu taom og'irlik bo'yicha keyin kiritiladigan taom emas.", 422, 'not_weighed_line');
            }

            $approvedBy = null;
            if ($item->weight_status === WeightStatus::WEIGHED) {
                $approvedBy = $this->authorizeOrApprove($actor, $order, Permission::ORDERS_VOID_ITEM, $approvalToken);
            }

            $before = ['quantity' => Quantity::of($item->getRawOriginal('quantity') ?? 0)->toString(), 'total_price' => (string) $item->total_price, 'weight_status' => $item->weight_status->value];
            $this->lines->reweigh($item, $weight);
            $item->forceFill([
                'weight_status' => WeightStatus::WEIGHED->value,
                'weighed_by' => $actor->id,
                'weighed_at' => now(),
            ])->save();

            $this->charges->recalculate($order);
            $this->audit->record('pos.item_weighed', $order, $before, [
                'quantity' => $weight->toString(),
                'total_price' => (string) $item->total_price,
                'weight_status' => WeightStatus::WEIGHED->value,
            ], array_filter([
                'item_id' => (int) $item->id,
                'line' => $item->displayLine(),
                'approved_by' => $approvedBy,
            ], fn ($value) => $value !== null), ['actor' => $actor]);

            return ['weighed', [(int) $item->id]];
        }, $approvalToken);
    }

    /**
     * P6-25 (kafe "stolga olib kelish"): the table plate of a counter order (null clears it). Audited; the charges are
     * recalculated (the plate makes it a table-service order for the service charge rules). orders.manage; the waiter
     * rule. The caller checks the module (table_service).
     */
    public function setTableLabel(Order $order, int $version, User $actor, ?string $label, ?string $approvalToken = null): Order
    {
        return $this->mutate($order, $version, $actor, function (Order $order) use ($actor, $label) {
            $from = $order->table_label;
            $order->forceFill(['table_label' => $label])->save();
            // The plate makes a counter order "table service" for the service charge rules (ServiceOrderType::of):
            // setting or clearing it moves the charge (review C4)
            $this->charges->recalculate($order);
            $this->audit->record('pos.table_label_set', $order, ['table_label' => $from], ['table_label' => $label], [], ['actor' => $actor]);

            return ['table_label', []];
        }, $approvalToken);
    }

    /**
     * P3-26: the waiter asks the till for the bill ("Schyot so'raldi"): stamps bill_requested_at / _by, bumps the
     * version and announces order.bill_requested on the branch's channels. Idempotent: asked once already (and no bill
     * printed since), it answers the order unchanged, nothing is announced again — unless the order outgrew its bill
     * since (review P6 C4: BillPrintRequests::outgrown): then it is a new request, stamped and printed again. $version is checked when given
     * (409 when stale). orders.manage; the waiter rule (another waiter's order: a manager's approval token).
     * $autoPrint false (P6 stage B): the LAN hub printed the pre-check already, the branch's automatic print is skipped.
     */
    public function requestBill(Order $order, ?int $version, User $actor, ?string $approvalToken = null, bool $autoPrint = true, ?string $printRequestId = null): Order
    {
        $asked = false;
        $result = DB::transaction(function () use ($order, $version, $actor, $approvalToken, &$asked) {
            $locked = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $this->assertMutable($locked);
            if ($version !== null && (int) $locked->version !== $version) {
                throw PosOrderException::versionConflict((int) $locked->version);
            }
            // Review P6 C4: asked again after the order outgrew its bill (another round): a new request, printed again
            if ($locked->bill_requested_at !== null && !\App\Domain\Pos\Billing\BillPrintRequests::outgrown($locked)) {
                return $locked;
            }
            $asked = true;
            $this->waiters->guard($locked, $actor, $approvalToken);

            $locked->forceFill([
                'bill_requested_at' => now(),
                'bill_requested_by' => $actor->id,
                'version' => (int) $locked->version + 1,
            ])->save();
            $locked->refresh();

            $this->audit->record('pos.bill_requested', $locked, [], [], array_filter([
                'short_code' => $locked->short_code,
                'table' => $locked->table_ref,
            ], fn ($value) => $value !== null), ['actor' => $actor]);
            event(new OrderBillRequestedBroadcast($locked));

            return $locked;
        });

        // The branch prints the pre-check by itself (never fails the request, App\Domain\Pos\Billing\BillPrintRequests);
        // not when the LAN hub printed it already ($autoPrint false: a relayed request it took offline)
        if ($asked && $autoPrint) {
            app(\App\Domain\Pos\Billing\BillPrintRequests::class)->afterBillRequested($result, $actor, $this->permissions->terminalOf($actor), $printRequestId);
        }

        return $result;
    }

    /**
     * Cancels a whole POS order (POS_SPEC 2.10, 3): `reason` required; orders.cancel or a manager's approval token
     * (which also covers another waiter's order). An order with a payment is refused (409 `has_payments`: refund it
     * first, the refund receipt belongs to its sale receipt). Every line still on it is voided: lines already sent get
     * a kitchen void ("O'CHIRILDI") and keep their portion (it was cooked); unsent ones give their stock and kazan
     * portion back. Open or printed bills are voided, the order becomes `canceled` (its table is free), its booking is
     * completed (PosBookingServiceProvider: the booking's deposits stay `taken`, to be refunded or retained), the
     * change is audited and the owner alerted. P3-37: a closed order whose every payment was refunded in full is
     * cancelled too (cancelRefunded); any other closed order stays 422 `order_closed`.
     */
    public function cancel(Order $order, int $version, User $actor, string $reason, ?string $approvalToken): Order
    {
        $reason = mb_substr(trim($reason), 0, 255);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Bekor qilish sababini yozing.']);
        }

        [$cancelled, $alert] = DB::transaction(function () use ($order, $version, $actor, $reason, $approvalToken) {
            $locked = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            if (!$locked->channel->isPos()) {
                throw PosOrderException::notPos();
            }
            if ($locked->getAttribute('closed_at') !== null || !in_array($locked->status, [...self::OPEN_STATUSES, OrderStatus::READY], true)) {
                // P3-37: a closed order whose every payment was refunded may still be cancelled; nothing else closed
                if (!$this->fullyRefunded($locked)) {
                    throw PosOrderException::closed();
                }
                if ((int) $locked->version !== $version) {
                    throw PosOrderException::versionConflict((int) $locked->version);
                }
                if (self::soldInClosedShift($locked)) {
                    throw new PosOrderException(
                        "Bu buyurtma yopilgan smenada sotilgan: u o'sha kunning sotuvi bo'lib qoladi. Pul qaytarilgan, bekor qilish shart emas.",
                        409,
                        'sale_shift_closed',
                    );
                }

                return $this->cancelRefunded($locked, $actor, $reason, $approvalToken);
            }
            if ((int) $locked->version !== $version) {
                throw PosOrderException::versionConflict((int) $locked->version);
            }
            // Sold, and only its receipt is awaited: the closed shift counted it, as a paid one (the money may go back)
            if (CoveredOrders::covers($locked) && self::soldInClosedShift($locked)) {
                throw self::saleShiftClosed();
            }

            $approvedBy = $this->authorizeOrApprove($actor, $locked, Permission::ORDERS_CANCEL, $approvalToken);
            $approvedBy = $this->waiters->guard($locked, $actor, $approvedBy === null ? $approvalToken : null, $approvedBy) ?? $approvedBy;

            $paid = Payment::where('order_id', $locked->id)->where('status', PaymentStatus::PAID->value)->pluck('amount');
            if ($paid->isNotEmpty()) {
                throw new PosOrderException(
                    "Buyurtmada to'lov bor: avval to'lovni qaytaring (qaytarish cheki bilan), keyin bekor qiling.",
                    409,
                    'has_payments',
                    ['paid_amount' => Money::sum(...$paid->all())->toString()],
                );
            }

            $bills = OrderBill::where('order_id', $locked->id)
                ->whereIn('status', [BillStatus::OPEN->value, BillStatus::PRINTED->value])
                ->lockForUpdate()
                ->get();
            foreach ($bills as $bill) {
                $bill->forceFill(['status' => BillStatus::VOID->value, 'voided_at' => now()])->save();
            }

            $items = OrderItem::where('order_id', $locked->id)
                ->where('kitchen_status', '!=', KitchenItemStatus::VOID->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $this->lockReleases($items);
            $sentItems = [];
            $sentWas = [];
            $restocked = 0;
            foreach ($items as $item) {
                $sent = $item->sent_at !== null;
                if ($sent) {
                    $sentWas[(int) $item->id] = $item->kitchen_status;
                }
                $item->forceFill([
                    'kitchen_status' => KitchenItemStatus::VOID->value,
                    'voided_at' => now(),
                    'voided_by' => $actor->id,
                    'void_reason' => $reason,
                    // A line the kitchen got stays taken; the others go back (release() below)
                    'void_restock' => !$sent,
                ])->save();
                if ($sent) {
                    $sentItems[] = $item;
                } else {
                    $this->lines->release($item);
                    $restocked++;
                }
            }

            $amount = (string) $locked->total_price;
            $locked->forceFill(['version' => (int) $locked->version + 1])->save();

            try {
                // The system's move (null actor): who may cancel was checked above, an approval token included
                $this->orderStatus->transition($locked, OrderStatus::CANCELED, null, [
                    'cancel_reason' => \App\Enums\CancelReason::OTHER,
                    'cancel_note' => $reason,
                    'notes' => "POS: bekor qilindi ({$actor->name})",
                ]);
            } catch (OrderTransitionException $e) {
                throw new PosOrderException($e->getMessage(), $e->status, 'status');
            }
            $locked->refresh();
            $locked->forceFill(['cancelled_by' => $actor->id])->save();
            OrderStatusHistory::where('order_id', $locked->id)->where('status', OrderStatus::CANCELED->value)->whereNull('user_id')->update(['user_id' => $actor->id]);

            $this->audit->record('pos.order_cancelled', $locked, [], [], array_filter([
                'short_code' => $locked->short_code,
                'table' => $locked->table_ref,
                'amount' => $amount,
                'reason' => $reason,
                'approved_by' => $approvedBy,
                'voided_items' => $items->count(),
                'restocked_items' => $restocked,
                'voided_bills' => $bills->pluck('uuid')->all() ?: null,
            ], fn ($value) => $value !== null), ['actor' => $actor]);

            foreach ($sentItems as $item) {
                // The stations see the line struck through ("O'CHIRILDI")
                event(new KitchenItemStatusChangedBroadcast($locked, $item));
            }
            app(KitchenTicketRequests::class)->voided($locked, $sentWas, $actor);
            event(new OrderItemsChangedBroadcast($locked, 'cancelled', $items->pluck('id')->map(fn ($id) => (int) $id)->all()));

            return [$locked, ['amount' => $amount, 'approved_by' => $approvedBy]];
        });

        $leftDeposit = $cancelled->getAttribute('booking_id') !== null
            ? Money::of((string) \App\Models\BookingPayment::where('booking_id', $cancelled->getAttribute('booking_id'))
                ->where('status', 'taken')
                ->selectRaw('coalesce(sum(amount - applied_amount - refunded_amount - retained_amount), 0) as left_amount')
                ->value('left_amount'))
            : Money::zero();
        $this->alerts->orderCancelled($cancelled, $alert['amount'], $reason, $actor, $alert['approved_by'], $leftDeposit);

        return $cancelled;
    }

    private static function saleShiftClosed(): PosOrderException
    {
        return new PosOrderException(
            "Bu buyurtma yopilgan smenada sotilgan: u o'sha kunning sotuvi bo'lib qoladi va bekor qilinmaydi. Pulni qaytarish mumkin.",
            409,
            'sale_shift_closed',
        );
    }

    /**
     * P3-37: a closed (paid) POS order whose payments were all refunded in full: payment_status `refunded`, a refunded
     * payment and none still paid.
     */
    protected function fullyRefunded(Order $order): bool
    {
        return $order->getAttribute('closed_at') !== null
            && $order->status === OrderStatus::DELIVERED
            && $order->payment_status === PaymentStatus::REFUNDED
            && Payment::where('order_id', $order->id)->where('status', PaymentStatus::REFUNDED->value)->exists()
            && !Payment::where('order_id', $order->id)->where('status', PaymentStatus::PAID->value)->exists();
    }

    /**
     * L review F2: whether the order was paid in a shift that is closed since. A closed shift and its day do not change:
     * the sale stays theirs, the refund is the later day's, and the order is not cancelled any more. A part payment
     * reversed on the open bill (RefundService::NO_RECEIPT) is no part of the sale: the shift that took it sold nothing. Nor
     * did it when all the money went back before the receipt came, while that shift was open (RefundService::endSale: void).
     */
    public static function soldInClosedShift(Order $order): bool
    {
        return Payment::where('order_id', $order->id)
            ->whereIn('status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value])
            ->whereIn('shift_id', \App\Models\PosShift::where('store_id', $order->store_id)->where('status', '!=', \App\Domain\Pos\Shifts\ShiftStatus::OPEN->value)->select('id'))
            ->whereNotIn('id', \App\Models\PosRefund::where('order_id', $order->id)->whereNotNull('bill_id')->whereNotNull('payment_id')->where('fiscal_status', \App\Domain\Pos\Billing\RefundService::NO_RECEIPT)->select('payment_id'))
            ->when(RefusedWaysOut::on(), fn ($query) => $query->whereNotExists(fn ($bills) => $bills->selectRaw('1')->from('order_bills')->whereColumn('order_bills.id', 'payments.bill_id')->where('order_bills.status', BillStatus::VOID->value)))
            ->exists();
    }

    /**
     * P3-37: cancels a closed order refunded in full (the guests got their money back; the refund receipts already
     * reverse its sale receipts): the same permission (orders.cancel or a manager's approval token) and waiter rule as
     * any cancel; the order becomes `canceled` and keeps `closed_at`, its served lines and paid bills stay as they
     * were, no receipt is asked for. Review P6 C#M3: a counter order paid first may still be cooking: its lines still in
     * the kitchen are voided like any cancel's (a sent one keeps its portion, the station sees "O'CHIRILDI"; one never
     * sent gives its stock back) and its number leaves the pickup queue (PickupQueue: `queue.canceled`). Audited and
     * alerted like any cancel. Runs under the order's lock.
     *
     * @return array{0: Order, 1: array{amount: string, approved_by: int|null}}
     */
    protected function cancelRefunded(Order $locked, User $actor, string $reason, ?string $approvalToken): array
    {
        $approvedBy = $this->authorizeOrApprove($actor, $locked, Permission::ORDERS_CANCEL, $approvalToken);
        $approvedBy = $this->waiters->guard($locked, $actor, $approvedBy === null ? $approvalToken : null, $approvedBy) ?? $approvedBy;

        $from = $locked->status;
        $amount = (string) $locked->total_price;

        $cooking = OrderItem::where('order_id', $locked->id)
            ->whereIn('kitchen_status', KitchenItemStatus::cookingValues())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        $this->lockReleases($cooking);
        $handed = PickupQueue::statusOf($locked) === PickupStatus::HANDED;
        $sentWas = [];
        foreach ($cooking as $item) {
            $sent = $item->sent_at !== null;
            if ($sent && !$handed) {
                $sentWas[(int) $item->id] = $item->kitchen_status;
            }
            $item->forceFill([
                'kitchen_status' => KitchenItemStatus::VOID->value,
                'voided_at' => now(),
                'voided_by' => $actor->id,
                'void_reason' => $reason,
                'void_restock' => !$sent,
            ])->save();
            if (!$sent) {
                $this->lines->release($item);
            }
        }

        $locked->forceFill([
            'status' => OrderStatus::CANCELED->value,
            'cancel_reason' => \App\Enums\CancelReason::OTHER->value,
            'cancel_note' => $reason,
            'cancelled_by' => $actor->id,
            'version' => (int) $locked->version + 1,
        ])->save();
        OrderStatusHistory::create([
            'order_id' => $locked->id,
            'user_id' => $actor->id,
            'from_status' => $from->value,
            'status' => OrderStatus::CANCELED->value,
            'notes' => "POS: to'liq qaytarilgan buyurtma bekor qilindi ({$actor->name}) | Sabab: {$reason}",
        ]);
        $locked->refresh();
        // The number leaves the pickup queue like any cancelled order's (OrderStatusService tells the tracker there)
        app(PickupQueue::class)->statusChanged($locked, $from, OrderStatus::CANCELED);

        $this->audit->record('pos.order_cancelled', $locked, ['status' => $from->value], ['status' => OrderStatus::CANCELED->value], array_filter([
            'short_code' => $locked->short_code,
            'table' => $locked->table_ref,
            'amount' => $amount,
            'reason' => $reason,
            'approved_by' => $approvedBy,
            'after_refund' => true,
            'voided_items' => $cooking->isNotEmpty() ? $cooking->count() : null,
        ], fn ($value) => $value !== null), ['actor' => $actor]);

        foreach ($cooking as $item) {
            if ($item->sent_at !== null) {
                event(new KitchenItemStatusChangedBroadcast($locked, $item));
            }
        }
        // The till prints nothing for this one (the food of a closed order is usually long gone); what is still cooking is
        // stopped on paper too, unless the customer has it already
        app(KitchenTicketRequests::class)->voided($locked, $sentWas, $actor, false);
        event(new OrderStatusChangedBroadcast($locked));
        event(new OrderItemsChangedBroadcast($locked, 'cancelled', $cooking->pluck('id')->map(fn ($id) => (int) $id)->all()));

        return [$locked, ['amount' => $amount, 'approved_by' => $approvedBy]];
    }

    /**
     * Whether the order may still be changed on the POS (open, POS channel).
     */
    public function assertMutable(Order $order): void
    {
        if (!$order->channel->isPos()) {
            throw PosOrderException::notPos();
        }
        if (!in_array($order->status, self::OPEN_STATUSES, true)) {
            throw PosOrderException::closed();
        }
    }

    /**
     * Runs a change under the order's row lock: open POS order, the version the client saw, the waiter rule
     * (WaiterAccess, with $approvalToken; an action that checks it itself passes $guardWaiter false), then the
     * change, then the version bump and the order.items_changed announcement. The closure returns [change, item ids]
     * and, optionally, further changes announced after it at the same version ([[change, item ids], ...]: a round sent
     * at once is `round_added`, then `sent`). $whenReady: the change is also taken by a counter order that is `ready`
     * and not closed yet (a line void, isReadyUnpaidCounterOrder); every other change of such an order stays refused.
     * A change that takes away the last of what nobody paid for ends an order paid in part (endIfPaid; not with
     * $endPaid false).
     *
     * @param  Closure(Order): array{0: string, 1: list<int>, 2?: list<array{0: string, 1: list<int>}>}  $change
     */
    protected function mutate(Order $order, int $version, User $actor, Closure $change, ?string $approvalToken = null, bool $guardWaiter = true, bool $whenReady = false, bool $endPaid = true): Order
    {
        return DB::transaction(function () use ($order, $version, $actor, $change, $approvalToken, $guardWaiter, $whenReady, $endPaid) {
            $locked = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            if (!$whenReady || !$this->isReadyUnpaidCounterOrder($locked)) {
                $this->assertMutable($locked);
            }
            if ((int) $locked->version !== $version) {
                throw PosOrderException::versionConflict((int) $locked->version);
            }
            if ($guardWaiter) {
                $this->waiters->guard($locked, $actor, $approvalToken);
            }

            // What the order's bills are made from, when a bill of it is being paid (review P3-35)
            $basis = $this->hasTakenBills($locked) ? BillableOrder::fingerprint($locked) : null;
            $result = $change($locked);
            [$what, $itemIds] = $result;
            $billsMoved = $basis !== null && BillableOrder::fingerprint($locked) !== $basis;
            if ($billsMoved) {
                $this->assertPaidBillsFit($locked);
            }

            $locked->forceFill(['version' => (int) $locked->version + 1])->save();
            $locked->refresh();

            event(new OrderItemsChangedBroadcast($locked, $what, $itemIds));
            foreach ($result[2] ?? [] as [$also, $alsoIds]) {
                event(new OrderItemsChangedBroadcast($locked, $also, $alsoIds));
            }
            if ($billsMoved && $endPaid) {
                $this->endIfPaid($locked, $actor);
            }

            return $locked;
        });
    }

    /**
     * Review LR F1: an order whose bills were paid in part and that has nothing left to bill, because the rest was moved
     * to another table, voided or waived, was settled by that: its bills nobody paid are voided (what they carry is
     * gone, they could be neither paid nor made again) and it closes as any paid order does (OrderCloser). A sale
     * receipt still awaited closes it when it comes. An order whose money all went back is not paid: it is cancelled
     * by hand. Runs under the order's lock; false when it stays open.
     */
    public function endIfPaid(Order $order, ?User $actor): bool
    {
        if ($order->getAttribute('closed_at') !== null || $order->payment_status === PaymentStatus::REFUNDED
            || !$order->channel->isPos() || !$this->hasTakenBills($order) || !BillableOrder::of($order)->isEmpty()) {
            return false;
        }
        OrderBill::where('order_id', $order->id)
            ->whereIn('status', [BillStatus::OPEN->value, BillStatus::PRINTED->value])
            ->whereNotExists(fn ($payments) => $payments->selectRaw('1')->from('payments')->whereColumn('payments.bill_id', 'order_bills.id'))
            ->update(['status' => BillStatus::VOID->value, 'voided_at' => now(), 'updated_at' => now()]);
        $closed = app(\App\Domain\Pos\Billing\OrderCloser::class)->closeIfSettled($order, $actor);
        $order->refresh();

        return $closed;
    }

    /**
     * The case mutate()'s $whenReady opens: a POS counter order whose number is `ready` and that is not paid yet. Only
     * an order that is not dine-in (a takeaway) is made `ready` by the kitchen or the pickup queue; a hall order keeps
     * its open status until it is paid. The one dine-in order that is `ready` and not closed is a banquet event's,
     * opened again by BanquetSettlementService::reopenForSettlement for the settlement's bill: it is not this case
     * (its lines are on bills already paid; before wave S it was let in here and only refused later, by
     * assertPaidBillsFit), so it stays closed to line changes: 422 `order_closed`. Public for the offline queue: a
     * void that comes through POST /pos/sync takes the same orders (PosSyncApplier::void).
     */
    public function isReadyUnpaidCounterOrder(Order $order): bool
    {
        return $order->channel->isPos()
            && $order->order_type !== OrderType::DINE_IN
            && $order->status === OrderStatus::READY
            && $order->getAttribute('closed_at') === null;
    }

    /**
     * Review P3-35: a change may not take away what a bill already being paid carries (a paid line voided, a charge
     * waived or lowered by fewer guests or another table): the order would no longer fit its paid bills and could be
     * neither billed, paid nor cancelled. Checked after the change, inside its transaction, so a refused change rolls
     * back whole: 409 `paid_bill_affected` (refund the payment first, POST /pos/refunds). Only a change that moved what
     * the bills are made from is checked: sending or serving a line never is.
     */
    protected function assertPaidBillsFit(Order $order): void
    {
        try {
            BillableOrder::of($order);
        } catch (PosActionException $e) {
            throw new PosOrderException(
                "Bu o'zgarish to'lovi olingan schyotdagi taom yoki xizmat haqiga tegadi: avval o'sha to'lovni qaytaring, keyin o'zgartiring.",
                409,
                'paid_bill_affected',
                ['bills_reason' => $e->reason],
            );
        }
    }

    /**
     * Whether a bill of the order is being paid (a payment taken on it, or paid).
     */
    protected function hasTakenBills(Order $order): bool
    {
        return OrderBill::query()
            ->where('order_id', $order->id)
            ->where('status', '!=', BillStatus::VOID->value)
            ->where(fn ($query) => $query->where('status', BillStatus::PAID->value)
                ->orWhereExists(fn ($payments) => $payments->selectRaw('1')->from('payments')->whereColumn('payments.bill_id', 'order_bills.id')))
            ->exists();
    }

    /**
     * Sends unsent lines: $itemIds null = every `now` line; else exactly those (held ones included). Returns the ids
     * sent. Starts the order on its first send.
     *
     * Wave X round 2: `$unavailable` is the offline queue's (PosSyncApplier::send): a flagged pre-order line that
     * still cannot be taken is told to it (the line, the reason) and left held, and the other lines go on. Without
     * it (every online send) such a line refuses the whole send: 422 `item_unavailable`.
     *
     * @param  list<int>|null  $itemIds
     * @param  (Closure(OrderItem, string): void)|null  $unavailable
     * @return list<int>
     */
    protected function fire(Order $order, User $actor, ?array $itemIds, ?Closure $unavailable = null): array
    {
        $query = OrderItem::where('order_id', $order->id)
            ->where('kitchen_status', KitchenItemStatus::PENDING->value)
            ->whereNull('sent_at')
            ->whereNotNull('fire_mode')
            ->orderBy('id');
        if ($itemIds === null) {
            $query->where('fire_mode', FireMode::NOW->value);
        } else {
            $query->whereIn('id', $itemIds === [] ? [0] : $itemIds);
        }

        $items = $query->lockForUpdate()->get();
        if ($itemIds !== null && $itemIds !== [] && $items->count() !== count(array_unique($itemIds))) {
            throw new PosOrderException("Ba'zi taomlar topilmadi yoki allaqachon yuborilgan.", 422, 'items_not_sendable');
        }
        if ($items->isEmpty()) {
            return [];
        }

        // Audit au3 H3: a pre-order line flagged at "Keldi" took nothing then: its availability is checked now, as for
        // any line; still unavailable: 422 with the reason, nothing sent
        $claimed = false;
        foreach ($items as $key => $item) {
            if ($item->unavailable_reason !== null) {
                /** @var Branch $branch */
                $branch = $order->branch;
                try {
                    // Under a savepoint of its own (claim()): a refused line leaves nothing half-taken
                    $this->lines->claim($item, $order, $branch, $actor);
                } catch (ValidationException|\App\Domain\Fiscal\FiscalException $e) {
                    if ($unavailable === null) {
                        throw new PosOrderException($this->lines->reasonOf($e), 422, 'item_unavailable', ['item_id' => (int) $item->id]);
                    }
                    $unavailable($item, $this->lines->reasonOf($e));
                    $items->forget($key);

                    continue;
                }
                $claimed = true;
            }
        }
        if ($claimed) {
            $this->charges->recalculate($order);
        }
        if ($items->isEmpty()) {
            return [];
        }

        $resolver = app()->bound(KitchenStationResolver::class) ? app(KitchenStationResolver::class) : null;
        $now = now();
        foreach ($items as $item) {
            $item->forceFill([
                'kitchen_status' => KitchenItemStatus::SENT->value,
                'sent_at' => $now,
                // Resolved again: a held line got its station when it was added, the routes may have changed since
                'station_id' => $resolver !== null ? $resolver->stationIdFor($item) : $item->station_id,
            ])->save();
        }

        if ($order->status === OrderStatus::ACCEPTED) {
            $this->startOrder($order, $actor, "POS: oshxonaga yuborildi ({$actor->name})");
        }

        // P6-13: a counter order's queue number is being prepared (the customer display's "Tayyorlanmoqda")
        app(PickupQueue::class)->linesSent($order);

        $ids = $items->pluck('id')->map(fn ($id) => (int) $id)->all();
        app(KitchenTicketRequests::class)->sent($order, $ids, $actor);

        return $ids;
    }

    /** The kitchen has the order: accepted → preparing. */
    private function startOrder(Order $order, User $actor, string $notes): void
    {
        try {
            $this->orderStatus->transition($order, OrderStatus::PREPARING, $actor, ['notes' => $notes]);
        } catch (OrderTransitionException $e) {
            throw new PosOrderException($e->getMessage(), $e->status, 'status');
        }
        $order->status = OrderStatus::PREPARING;
        $order->syncOriginalAttribute('status');
    }

    /**
     * The approving manager's id when $actor lacks $permission and a valid one-time approval token is given; null when
     * the actor holds it. 403 `approval_required` / `approval_invalid` otherwise.
     */
    public function authorizeOrApprove(User $actor, Order $order, Permission $permission, ?string $token): ?int
    {
        if ($this->permissions->allows($actor, $permission, $order)) {
            return null;
        }

        if ($token === null || trim($token) === '' || !app()->bound(ManagerApprovals::class)) {
            throw new PosOrderException("Bu amal uchun menejer tasdig'i kerak.", 403, 'approval_required', ['permission' => $permission->value]);
        }

        try {
            return app(ManagerApprovals::class)->consume(trim($token), $permission->value, $this->permissions->terminalOf($actor)?->id);
        } catch (QueryException $e) {
            throw $e;
        } catch (Throwable $e) {
            // The approvals' own reason when it gives one (approval_expired, approval_used, approval_wrong_device...)
            $reason = property_exists($e, 'reason') && is_string($e->reason) && str_starts_with($e->reason, 'approval_') ? $e->reason : 'approval_invalid';
            $message = $reason !== 'approval_invalid' ? $e->getMessage() : "Menejer tasdig'i noto'g'ri, eskirgan yoki boshqa amal uchun.";

            throw new PosOrderException($message, 403, $reason, ['permission' => $permission->value]);
        }
    }

    /**
     * P3-18's bill lock (orders.bill_locked_at): after the first bill, voids need a manager.
     */
    public function billLocked(Order $order): bool
    {
        return $order->getAttribute('bill_locked_at') !== null;
    }

    /**
     * A room seats one open order at a time (use merge for a second party); tables and tapchans take several. An order
     * whose money is all taken and that waits only for its receipt does not keep the room (CoveredOrders).
     */
    protected function assertSeatable(DiningTable $table, ?int $exceptOrderId): void
    {
        if (!$table->is_active || $table->hall === null || $table->hall->trashed() || !$table->hall->is_active) {
            throw new PosOrderException('Bu stol yoki xona hozir ishlamaydi (yopilgan zona).', 422, 'table_inactive');
        }

        if ($table->kind === DiningTableKind::ROOM) {
            $busy = CoveredOrders::without(Order::where('table_id', $table->id)
                ->whereIn('status', array_map(fn (OrderStatus $status) => $status->value, self::OPEN_STATUSES))
                ->when($exceptOrderId !== null, fn ($query) => $query->whereKeyNot($exceptOrderId)))
                ->exists();
            if ($busy) {
                // Only an order being moved can be merged; new guests need another room
                $wayOut = $exceptOrderId === null ? 'Boshqa xonani tanlang.' : "Ko'chirish o'rniga birlashtiring.";
                throw new PosOrderException("Xona band: unda ochiq buyurtma bor. $wayOut", 422, 'table_occupied');
            }
        }
    }

    /**
     * The waiter of a new order: the one named (staff of the store who works in the branch), else the opener when
     * they are a waiter.
     */
    protected function waiter(Branch $branch, ?int $waiterId, User $actor): ?User
    {
        if ($waiterId === null) {
            return $actor->role === \App\Enums\UserRole::WAITER ? $actor : null;
        }

        $waiter = User::where('store_id', $branch->store_id)
            ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch->id))
            ->whereIn('role', array_map(fn ($role) => $role->value, \App\Enums\UserRole::storeRoles()))
            ->find($waiterId);
        if ($waiter === null) {
            throw ValidationException::withMessages(['waiter_id' => 'Ofitsiant topilmadi.']);
        }

        return $waiter;
    }

    /**
     * The "choy-non" lines for guests $from → $to (R11): for each active rule of the branch or the order's hall (the
     * hall's rule replaces the branch's for the same item), quantity_per_guest × guests, rounded up to whole pieces;
     * the difference between the two counts. Hall orders only.
     *
     * @return list<array<string, mixed>>
     */
    /**
     * Review M2 (40P01): the stock the unsent lines of a cancel give back (PosLineBuilder::release, line by line in
     * line order) locked first in one id order, variants then batches (StockLocks), as checkout takes them.
     *
     * @param  \Illuminate\Support\Collection<int, OrderItem>  $items
     */
    protected function lockReleases(\Illuminate\Support\Collection $items): void
    {
        $unsent = $items->filter(fn (OrderItem $item) => $item->sent_at === null);
        if ($unsent->isEmpty()) {
            return;
        }
        app(\App\Services\Catalog\StockLocks::class)->lock(
            null,
            [],
            $unsent->pluck('product_variant_id')->filter()->map(fn ($id) => (int) $id)->values()->all(),
            $unsent->pluck('batch_id')->filter()->map(fn ($id) => (int) $id)->values()->all(),
        );
    }

    protected function autoGuestLines(Order $order, int $from, int $to): array
    {
        if ($order->channel !== OrderChannel::POS_HALL || $to <= $from) {
            return [];
        }

        $rules = AutoGuestItem::with('variant')
            ->where('branch_id', $order->branch_id)
            ->where(fn ($query) => $query->whereNull('hall_id')->when($order->hall_id !== null, fn ($query) => $query->orWhere('hall_id', $order->hall_id)))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            // The hall's own rule of an item wins over the branch's
            ->sortBy(fn (AutoGuestItem $rule) => $rule->hall_id === null ? 1 : 0)
            ->unique('product_variant_id')
            ->filter(fn (AutoGuestItem $rule) => $rule->is_active && $rule->variant !== null && !$rule->variant->trashed())
            ->sortBy(fn (AutoGuestItem $rule) => sprintf('%010d%020d', $rule->sort_order, $rule->id));

        // Audit au3: what the guests already got (the order's automatic lines, voided ones too: they said no once), so
        // guests who left and came back (4 -> 2 -> 4) get no second choy-non. Lines from before `auto_guest` are not
        // marked: for an order without marked lines of an item the change of the count decides, as before
        $present = [];
        foreach (OrderItem::where('order_id', $order->id)->where('auto_guest', true)->get(['product_variant_id', 'quantity']) as $line) {
            $id = (int) $line->product_variant_id;
            $present[$id] = ($present[$id] ?? Quantity::zero())->plus(Quantity::of($line->getRawOriginal('quantity') ?? 0));
        }

        $lines = [];
        foreach ($rules->values() as $index => $rule) {
            /** @var ProductVariant $variant */
            $variant = $rule->variant;
            $count = fn (int $guests) => $this->guestQuantity(Quantity::of($rule->quantity_per_guest), $guests, $variant->unit->isMeasured());
            $delta = $count($to)->minus($count($from));
            if (isset($present[(int) $variant->id])) {
                $missing = $count($to)->minus($present[(int) $variant->id]);
                $delta = $missing->isLessThan($delta) ? $missing : $delta;
            }
            if (!$delta->isPositive()) {
                continue;
            }

            $lines[] = [
                'index' => $index,
                'variant_uuid' => strtolower((string) $variant->uuid),
                'quantity' => $delta,
                'modifiers' => [],
                'note' => null,
                'seat_no' => null,
                'fire_mode' => FireMode::NOW,
                'due_at' => null,
                'auto_guest' => true,
            ];
        }

        return $lines;
    }

    private function guestQuantity(Quantity $perGuest, int $guests, bool $measured): Quantity
    {
        $total = $perGuest->times($guests);

        return $measured ? $total : Quantity::of($total->toBigDecimal()->toScale(0, RoundingMode::Up));
    }

    /**
     * A booking's pre-ordered lines (the contract's ids) as held lines with their due time.
     *
     * @param  list<array{product_variant_id: int, quantity: string, modifiers?: list<array{modifier_id: int, quantity?: int}>, note?: string|null, due_at?: string|null}>  $items
     * @return list<array<string, mixed>>
     */
    protected function heldLines(Branch $branch, array $items): array
    {
        if ($items === []) {
            return [];
        }

        $variantUuids = ProductVariant::whereIn('id', array_map(fn (array $item) => (int) $item['product_variant_id'], $items))
            ->whereHas('product', fn ($query) => $query->where('store_id', $branch->store_id))
            ->pluck('uuid', 'id');
        $modifierIds = [];
        foreach ($items as $item) {
            foreach ($item['modifiers'] ?? [] as $modifier) {
                $modifierIds[] = (int) $modifier['modifier_id'];
            }
        }
        // Only this store's modifiers (wave M4): another store's id is "not found" here, before any rule or price sees it
        $modifierUuids = $modifierIds === [] ? collect() : Modifier::whereIn('id', $modifierIds)
            ->whereHas('group', fn ($query) => $query->where('store_id', $branch->store_id))
            ->pluck('uuid', 'id');

        $lines = [];
        foreach ($items as $index => $item) {
            $quantity = Quantity::tryOf($item['quantity']);
            if ($quantity === null || !$quantity->isPositive()) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => "Miqdor noto'g'ri."]);
            }

            $modifiers = [];
            foreach ($item['modifiers'] ?? [] as $modifier) {
                $uuid = $modifierUuids->get((int) $modifier['modifier_id']);
                if ($uuid === null) {
                    throw ValidationException::withMessages(["items.{$index}.modifiers" => "Qo'shimcha topilmadi."]);
                }
                $uuid = strtolower((string) $uuid);
                $modifiers[$uuid] = ($modifiers[$uuid] ?? 0) + max(1, (int) ($modifier['quantity'] ?? 1));
            }
            ksort($modifiers);

            $lines[] = [
                'index' => $index,
                'variant_uuid' => strtolower((string) ($variantUuids->get((int) $item['product_variant_id']) ?? '')),
                'quantity' => $quantity,
                'modifiers' => $modifiers,
                'note' => isset($item['note']) && trim((string) $item['note']) !== '' ? mb_substr(trim((string) $item['note']), 0, 255) : null,
                'seat_no' => null,
                'fire_mode' => FireMode::HOLD,
                'due_at' => !empty($item['due_at']) ? Carbon::parse((string) $item['due_at']) : null,
            ];
        }

        return $lines;
    }
}
