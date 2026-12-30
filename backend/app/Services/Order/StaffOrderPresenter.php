<?php

namespace App\Services\Order;

use App\Domain\Delivery\SelfDelivery;
use App\Domain\Fleet\FleetLine;
use App\Domain\Partner\Orders\NextStatuses;
use App\Domain\Pos\Billing\OnlineTillPayment;
use App\Domain\Pos\Kitchen\KitchenAssembly;
use App\Domain\Pos\Kitchen\KitchenTargets;
use App\Domain\Pos\Orders\PickupQueue;
use App\Domain\Pos\Orders\PickupStatus;
use App\Domain\Pos\Takeaway\ScheduledPickup;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Features\Features;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Admin\Orders\OrderSla;
use App\Services\Audit\AuditRedactor;
use App\Services\Auth\PermissionService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The order as the staff screens show it (P2-11, docs/API.md): the board card and detail, and the kitchen ticket.
 *
 * Who sees what: the customer's name and phone and the delivery address only reach staff who run orders
 * (orders.manage: owner, manager, cashier, waiter by default). A cook (orders.view + kitchen.manage) gets the food,
 * the notes with any phone number in them masked, and the times; never contact details. Kitchen tickets carry no
 * personal data and no prices for anyone.
 */
class StaffOrderPresenter
{
    /** Relations every staff shape reads; the customer and courier only for staff who run orders. */
    public const RELATIONS = ['items', 'store', 'branch:id,name', 'statusHistories'];

    public const CONTACT_RELATIONS = ['user:id,name,phone', 'courier:id,name,phone'];

    public function __construct(
        protected PermissionService $permissions,
    ) {}

    /**
     * Whether this viewer gets the customer's contact details and address (their visibility of the order itself is
     * the caller's check, so the branch is already right).
     */
    public function seesContact(User $viewer): bool
    {
        return $this->permissions->has($viewer, Permission::ORDERS_MANAGE);
    }

    /**
     * @return list<string>
     */
    public function relationsFor(User $viewer): array
    {
        return $this->seesContact($viewer) ? [...self::RELATIONS, ...self::CONTACT_RELATIONS] : self::RELATIONS;
    }

    /**
     * The board card (GET /staff/orders) and, with $detail, the detail screen (GET /staff/orders/{uuid}).
     *
     * @return array<string, mixed>
     */
    public function order(Order $order, User $viewer, bool $detail = false): array
    {
        $contact = $this->seesContact($viewer);
        $order->loadMissing($this->relationsFor($viewer));
        $times = $this->times($order);
        $items = $order->items->sortBy('id')->values();

        $data = [
            'uuid' => (string) $order->uuid,
            'short_code' => $order->short_code,
            'status' => $order->status->value,
            'status_label' => $order->status->label($order->order_type),
            'type' => $order->order_type->value,
            'channel' => $order->channel->value,
            'store_id' => (int) $order->store_id,
            'branch_id' => $order->branch_id !== null ? (int) $order->branch_id : null,
            'branch_name' => $order->branch?->name,
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status->value,
            // A new online order nobody has paid yet: shown greyed ("To'lov kutilmoqda"), never to accept
            'awaits_payment' => OrderSla::awaitsPayment($order),
            // A pickup for later: for when, and when the kitchen starts
            'pickup' => ScheduledPickup::present($order),
            'subtotal' => $order->subtotal,
            'discount' => $order->discount,
            'delivery_price' => $order->delivery_price,
            'service_charge_amount' => $order->service_charge_amount,
            'place_fee_amount' => $order->place_fee_amount,
            'packaging_amount' => $order->packaging_amount ?? '0.00',
            'total_price' => $order->total_price,
            'notes' => $contact ? $order->notes : $this->maskedNotes($order->notes),
            'guests_count' => $order->guests_count,
            'hall_ref' => $order->hall_ref,
            'table_ref' => $order->table_ref,
            'cancel_reason' => $order->cancel_reason?->value,
            'cancel_note' => $contact ? $order->cancel_note : $this->maskedNotes($order->cancel_note),
            'customer' => $contact && $order->user ? ['name' => $order->user->name, 'phone' => $order->user->phone] : null,
            'delivery' => $contact && $order->order_type->value === 'delivery' ? [
                'address' => $order->shipping_address['address'] ?? null,
                'latitude' => isset($order->shipping_address['latitude']) ? (float) $order->shipping_address['latitude'] : null,
                'longitude' => isset($order->shipping_address['longitude']) ? (float) $order->shipping_address['longitude'] : null,
                'zone_name' => $order->delivery_zone_name,
            ]
            // By the kilometre: the km the fee was counted from, beside the address the customer typed
            + (isset($order->delivery_fee_breakdown['km']) ? ['distance_km' => (float) $order->delivery_fee_breakdown['km']] : []) : null,
            // Delivery stage 1: draw "Yo'lga chiqdi": this viewer may carry the ready order themself (POST .../status `on_the_way`).
            // No such key in a store without `self_delivery`
            ...(SelfDelivery::on((int) $order->store_id) ? ['can_send_out' => app(SelfDelivery::class)->offers($order, $viewer)] : []),
            'courier' => $contact && $order->courier ? ['id' => (int) $order->courier->id, 'name' => $order->courier->name, 'phone' => $order->courier->phone] : null,
            // Stage 2: the line about RIZQIM's courier; no such key where there is none to say
            ...(($fleet = FleetLine::forStaff($order, $contact)) !== null ? ['fleet' => $fleet] : []),
            // P3-12: a voided POS line is not counted; a served one is done
            'items_total' => $items->reject(fn (OrderItem $item) => $item->isVoid())->count(),
            'items_ready' => $this->doneCount($items),
            'items' => $this->prefetchDishes($items)->map(fn (OrderItem $item) => $this->item($item, true))->all(),
            'created_at' => $order->created_at?->toJSON(),
            'updated_at' => $order->updated_at?->toJSON(),
            'accepted_at' => $times['accepted_at']?->toJSON(),
            'preparing_at' => $times['preparing_at']?->toJSON(),
            'ready_at' => $times['ready_at']?->toJSON(),
            'closed_at' => $times['closed_at']?->toJSON(),
            // P2-30: the kitchen tickets' rule, so a board shows the same wait as the kitchen display
            'waiting_seconds' => $this->waitingSeconds($order, $times),
        ];
        // Review L: a cash pickup whose money no till took, in a branch with an open till: said at the hand-over
        if ($this->tillUnpaid($order)) {
            $data['till_unpaid'] = true;
        }

        if ($detail) {
            $data['status_history'] = $order->statusHistories->sortBy('id')->values()
                ->map(fn (OrderStatusHistory $history) => [
                    'from_status' => $history->from_status?->value,
                    'status' => $history->status->value,
                    'created_at' => $history->created_at?->toJSON(),
                ])->all();
            // Owner decision 4: the store gives the money back from its own account (`store_own_account`), or, of a cash order,
            // in cash (`store_cash`, L wave), once a refund of it was recorded; or null
            $payments = \App\Models\Payment::query()->where('order_id', $order->id)
                ->get(['id', 'order_id', 'provider', 'provider_transaction_id', 'amount', 'status', 'payload', 'shift_id']);
            $data['refund_by'] = \App\Services\Payment\StoreOwnRefund::of($order, $payments);
            // Review finding 5: that refund is done (the provider's cancel arrived, or a platform member recorded the store's
            // refund): the panel then says "refunded", never "refund it" again; null when there is no such refund
            $data['refund_returned'] = \App\Services\Payment\StoreOwnRefund::returnedOf($order, $payments);
            // L wave: how much the store still has to give back, and whether it may be marked here (a store without a till:
            // StoreCashRefunds::markByStore); a store with one pays it from the till
            $cashDue = \App\Services\Payment\StoreCashRefunds::dueOf($order, $payments);
            $data['refund_due'] = $data['refund_by'] === null ? null : \App\Support\Money::sum(...array_map(fn ($payment) => \App\Services\Payment\StoreOwnRefund::leftByHand($payment), \App\Services\Payment\StoreOwnRefund::recorded($order, $payments)))->toString();
            $data['can_mark_cash_refunded'] = $cashDue->isPositive()
                && $this->permissions->allows($viewer, Permission::POS_REFUND, $order)
                && !app(\App\Services\Payment\StoreCashRefunds::class)->hasTill($order);
            // Review LR, E1: money a till took for it goes back at the till: what is left of it ("0.00": all of it went back)
            $till = \App\Domain\Pos\Billing\TillMoney::detail($order, $payments);
            $data['till_refund_due'] = $till !== null ? $till['due']->toString() : null;
            if ($till !== null && $till['refund_by'] !== null) {
                $data = ['refund_by' => $till['refund_by'], 'refund_returned' => $till['returned'], 'refund_due' => $till['due']->toString()] + $data;
            }
            // Phase 8 (H1): "Ali qabul qildi" for the second person who pressed; no answer of a store without the app changes
            if (Features::enabledInRequest(Features::PARTNER_APP, (int) $order->store_id)) {
                $data['accepted_by'] = $this->acceptedBy($order);
                // The buttons of the app: what this viewer may do with the order now
                $data['next_statuses'] = app(NextStatuses::class)->of($order, $viewer);
            }
        }

        return $data;
    }

    /** @var array<int, bool> whether a till is open, by branch: one question for a whole listing */
    private array $openTills = [];

    private function tillUnpaid(Order $order): bool
    {
        // The till first: a store without one asks nothing more of its orders
        return $order->branch_id !== null && OnlineTillPayment::concerns($order)
            && ($this->openTills[(int) $order->branch_id] ??= OnlineTillPayment::tillOpen((int) $order->branch_id))
            && OnlineTillPayment::due($order);
    }

    /**
     * The member of the store's staff who accepted the order; null: nobody yet, the system (paid online), RIZQIM.
     *
     * @return array{id: int, name: string}|null
     */
    private function acceptedBy(Order $order): ?array
    {
        $id = $order->statusHistories->sortBy('id')->first(fn (OrderStatusHistory $history) => $history->status === OrderStatus::ACCEPTED)?->user_id;
        $person = $id !== null ? User::query()->where('store_id', $order->store_id)->find($id, ['id', 'name']) : null;

        return $person !== null ? ['id' => (int) $person->id, 'name' => (string) $person->name] : null;
    }

    /**
     * A kitchen display ticket (GET /staff/kitchen/tickets): the food, notes and times, nothing personal, no prices.
     * waiting_seconds runs from acceptance (creation for an order never accepted) to now, or to when it became ready.
     *
     * @return array<string, mixed>
     */
    public function ticket(Order $order, ?Carbon $now = null): array
    {
        $order->loadMissing(self::RELATIONS);
        $times = $this->times($order);
        // P3-12: the kitchen sees a POS line once it was sent (a voided one struck through), and a held pre-order line
        // with its due time; a line still only on the order (not sent, or held for later) is not the kitchen's yet
        // P6-31: a combo line is cooked as its parts: each on its own station, with the combo's name as context
        $items = \App\Domain\Pos\Menu\ComboKitchen::forKitchen($order->items->sortBy('id'))->filter(fn (OrderItem $item) => self::kitchenSees($item))->values();

        return self::withBrands([
            'uuid' => (string) $order->uuid,
            'short_code' => $order->short_code,
            'status' => $order->status->value,
            'type' => $order->order_type->value,
            'channel' => $order->channel->value,
            'branch_id' => $order->branch_id !== null ? (int) $order->branch_id : null,
            'hall_ref' => $order->hall_ref,
            'table_ref' => $order->table_ref,
            // P6-25: the table plate of a counter order the runner carries to the table (kafe)
            'table_label' => $order->table_label,
            'guests_count' => $order->guests_count,
            'notes' => $this->maskedNotes($order->notes),
            'items_total' => $items->reject(fn (OrderItem $item) => $item->isVoid())->count(),
            'items_ready' => $this->doneCount($items),
            'items' => $this->kitchenItems($order, $this->prefetchDishes($items), $times['accepted_at'], $now),
            'created_at' => $order->created_at?->toJSON(),
            'accepted_at' => $times['accepted_at']?->toJSON(),
            'preparing_at' => $times['preparing_at']?->toJSON(),
            'ready_at' => $times['ready_at']?->toJSON(),
            // P3-26: when a cancelled or rejected order left the kitchen (GET /staff/kitchen/tickets?canceled_within=)
            'canceled_at' => $order->status->isCancellation() ? $times['closed_at']?->toJSON() : null,
            'waiting_seconds' => $this->waitingSeconds($order, $times, $now),
            // P6-14: the counter number and where it is in the pickup queue (a paid-first order is `delivered` while
            // its number is still `preparing`): the kitchen display shows the number big and bumps it ready
            'queue_number' => $order->queue_number !== null ? (int) $order->queue_number : null,
            'pickup_status' => PickupQueue::statusOf($order),
            // P6-33 (kds_expo): the expo (assembly) station's view of an order cooked on several stations; null when the
            // order does not go through the expo
            'assembly' => $this->kitchenContext($now)['assembly']->present($order, $items),
            // P6-39: an order for a later pickup (P6-34): the time, when the kitchen got it; null without one
            'pickup' => \App\Domain\Pos\Takeaway\ScheduledPickup::present($order),
        ], $items);
    }

    /**
     * P6-55 (multi_brand): a ticket with branded lines also lists its brands ({id, name, code, color}, in line order)
     * as `brands`; a ticket without any keeps its shape.
     *
     * @param  array<string, mixed>  $ticket
     * @param  \Illuminate\Support\Collection<int, OrderItem>  $items
     * @return array<string, mixed>
     */
    private static function withBrands(array $ticket, \Illuminate\Support\Collection $items): array
    {
        $brands = $items->map(fn (OrderItem $item) => $item->brand)->filter()->unique('id')->values()->all();
        if ($brands !== []) {
            $ticket['brands'] = $brands;
        }

        return $ticket;
    }

    /** @var array{now: Carbon|null, targets: KitchenTargets, assembly: KitchenAssembly}|null */
    private ?array $kitchen = null;

    /** Wave M2: the earliest moment a line of the tickets presented since the last takeNextLateAt() turns late. */
    private ?CarbonInterface $nextLateAt = null;

    /**
     * Wave M2: the earliest moment a line of the tickets presented since the last call turns `late` by the clock alone
     * (null: none will), and starts afresh. GET /staff/kitchen/tickets ends its ETag then (ConditionalGet::validUntil).
     */
    public function takeNextLateAt(): ?CarbonInterface
    {
        $at = $this->nextLateAt;
        $this->nextLateAt = null;

        return $at;
    }

    /**
     * P6-33: what the ticket's targets and expo view read (stations, dishes, the module), kept for one ticket listing:
     * the listing passes one `$now` for every ticket; a single ticket (null) reads afresh.
     *
     * @return array{now: Carbon|null, targets: KitchenTargets, assembly: KitchenAssembly}
     */
    private function kitchenContext(?Carbon $now): array
    {
        if ($this->kitchen === null || $now === null || $this->kitchen['now'] !== $now) {
            $this->kitchen = ['now' => $now, 'targets' => new KitchenTargets(), 'assembly' => app(KitchenAssembly::class)];
        }

        return $this->kitchen;
    }

    /**
     * The ticket's lines, each with its P6-33 time target (`target_seconds`, null: none) and `late` (an online line
     * only when it has a target).
     *
     * @param  \Illuminate\Support\Collection<int, OrderItem>  $items
     * @return list<array<string, mixed>>
     */
    private function kitchenItems(Order $order, \Illuminate\Support\Collection $items, ?CarbonInterface $acceptedAt, ?Carbon $now): array
    {
        $targets = $this->kitchenContext($now)['targets'];
        $targets->prefetch($items);

        return $items->map(function (OrderItem $item) use ($targets, $order, $acceptedAt, $now) {
            $data = $this->item($item, false);
            $annotation = $targets->annotate($item, $order, $acceptedAt, $now);
            // Wave M2: the earliest moment a listed line turns late by the clock alone (the listing's ETag ends then)
            $lateAt = $targets->turnsLateAt($item, $order, $acceptedAt, $now);
            if ($lateAt !== null && ($this->nextLateAt === null || $lateAt->lessThan($this->nextLateAt))) {
                $this->nextLateAt = $lateAt;
            }
            // An online line keeps its P2-11 shape unless a target applies to it
            if ($item->fire_mode !== null || $annotation['target_seconds'] !== null) {
                $data += $annotation;
            }
            // P6-39: an online line also names its station (its own, a combo part's, else the one its dish routes to),
            // so a station's screen shows the Telegram orders' dishes too; without one it keeps its P2-11 shape
            if ($item->fire_mode === null) {
                $station = $targets->stationOf($item, $order->branch_id !== null ? (int) $order->branch_id : null);
                if ($station !== null) {
                    $data['station_id'] = $station;
                }
            }

            return $data;
        })->values()->all();
    }

    /**
     * How long the order has waited: from acceptance (creation for an order never accepted) to now while it is new or
     * being cooked, else to when it became ready (or closed, if it never was): P2-11 kitchen tickets, P2-30 the board.
     *
     * @param  array{accepted_at: ?CarbonInterface, preparing_at: ?CarbonInterface, ready_at: ?CarbonInterface, closed_at: ?CarbonInterface}  $times
     */
    public function waitingSeconds(Order $order, array $times, ?Carbon $now = null): int
    {
        // P6-39: an order for a later pickup waits from its kitchen time, not from its acceptance long before
        $start = KitchenTargets::orderStart($order->created_at, $times['accepted_at'], $order->pickup_at !== null ? $order->kitchen_fire_at : null);
        // Review M2: an order opened offline has waited since the till opened it, not since its queue reached the server
        if ($start !== null && $order->offline_created_at !== null && $order->offline_created_at->lessThan($start)) {
            $start = $order->offline_created_at;
        }
        $cooking = in_array($order->status, [OrderStatus::NEW, OrderStatus::ACCEPTED, OrderStatus::PREPARING], true)
            // P6-14: a counter order paid first is closed while its number is still being cooked
            || ($order->status === OrderStatus::DELIVERED && PickupQueue::statusOf($order) === PickupStatus::PREPARING);
        if (!$cooking && $order->status === OrderStatus::DELIVERED && PickupQueue::statusOf($order) === PickupStatus::READY && $order->pickup_ready_at !== null) {
            $times['ready_at'] ??= $order->pickup_ready_at;
        }
        // A finished order that never passed `ready` (a pickup handed over from the kitchen, a cancelled one) stops when
        // it closed, so a history row does not keep counting
        $end = $cooking ? ($now ?? now()) : ($times['ready_at'] ?? $times['closed_at'] ?? $now ?? now());

        return $start !== null ? max(0, (int) $start->diffInSeconds($end, false)) : 0;
    }

    /**
     * One line: quantity with its unit (1.5 kg), the chosen modifiers, and where it is in the kitchen.
     *
     * @return array<string, mixed>
     */
    public function item(OrderItem $item, bool $withPrices): array
    {
        $data = [
            'id' => (int) $item->id,
            'product_name' => $item->product_name,
            'variant_name' => $item->variant_name,
            'quantity' => $item->quantity,
            'unit' => $item->unit->value,
            'quantity_label' => $item->quantityLabel(),
            'modifiers' => array_map(fn (array $modifier) => array_filter([
                'name' => (string) ($modifier['name'] ?? ''),
                'group_name' => isset($modifier['group_name']) ? (string) $modifier['group_name'] : null,
                'quantity' => (int) ($modifier['quantity'] ?? 1),
                'price_delta' => $withPrices && isset($modifier['price_delta']) ? (string) $modifier['price_delta'] : null,
            ], fn ($value) => $value !== null), $item->modifiers ?? []),
            'kitchen_status' => $item->kitchen_status->value,
            'ready_at' => $item->ready_at?->toJSON(),
        ];

        // P6-31: a combo line lists its parts (no prices) on the board; a part's kitchen line names its combo
        if ($item->isComboLine()) {
            $data['combo_parts'] = \App\Domain\Pos\Menu\Combos::receiptParts($item->combo_parts);
        }
        if ($item->isComboPart()) {
            $parent = $item->relationLoaded('comboParent') ? $item->getRelation('comboParent') : null;
            $data['combo'] = ['item_id' => (int) $item->combo_parent_id, 'name' => $parent instanceof OrderItem ? (string) $parent->product_name : null, 'quantity' => $parent instanceof OrderItem ? $parent->quantity : null];
        }

        // P6-15: the parts of a kompleks line: the kitchen prepares each (docs/POS_SPEC.md "Kompleks")
        if ($item->set_parts) {
            $data['set_parts'] = $item->set_parts;
        }

        // P6-55 (multi_brand): the brand the line was sold under ({id, name, code, color}: the ticket's badge), only on
        // a branded line
        if ($item->brand !== null) {
            $data['brand'] = $item->brand;
        }

        // P3-12: a POS line also says its round, firing, station, seat, note and void ("O'CHIRILDI"); an online line
        // keeps exactly its P2-11 shape. Review P3-35: and its dish (product, category), so a display routes a line
        // without a station by the branch's station routes
        if ($item->fire_mode !== null) {
            [$productId, $categoryId] = $this->dishOf($item);
            $data += [
                'round_no' => $item->round_no,
                'fire_mode' => $item->fire_mode->value,
                'station_id' => $item->station_id,
                'product_id' => $productId,
                'category_id' => $categoryId,
                'sent_at' => $item->sent_at?->toJSON(),
                'due_at' => $item->due_at?->toJSON(),
                'seat_no' => $item->seat_no,
                'note' => $item->note,
                'voided_at' => $item->voided_at?->toJSON(),
                'void_reason' => $item->void_reason,
                // P6-21: the course mark ("2-kurs"); P6-25: a dish waiting for its weight, the grill's time
                'course_no' => $item->course_no,
                'weight_status' => $item->weight_status?->value,
                'wait_minutes' => $this->waitMinutesOf($item),
                // Review L (LH 7): the place the dish was moved from, and the line a moved part was taken off (its own
                // id is new, the dish is not)
                'moved_from' => $item->moved_from,
                'split_from_id' => $item->split_from_id,
            ];
        }

        if ($withPrices) {
            $data += [
                'unit_price' => (string) $item->unit_price,
                'modifiers_total' => $item->modifiers_total,
                'total_price' => (string) $item->total_price,
            ];
        }

        return $data;
    }

    /** @var array<int, array{0: int|null, 1: int|null}> variant id => [product id, category id] */
    private array $dishes = [];

    /**
     * Reads the dishes (product, category) of the POS lines in one query, deleted variants and products included (the
     * line is a snapshot).
     *
     * @param  \Illuminate\Support\Collection<int, OrderItem>  $items
     * @return \Illuminate\Support\Collection<int, OrderItem>
     */
    private function prefetchDishes(\Illuminate\Support\Collection $items): \Illuminate\Support\Collection
    {
        $missing = $items->filter(fn (OrderItem $item) => $item->fire_mode !== null && $item->product_variant_id !== null)
            ->map(fn (OrderItem $item) => (int) $item->product_variant_id)
            ->unique()
            ->reject(fn (int $id) => isset($this->dishes[$id]))
            ->values()
            ->all();
        if ($missing !== []) {
            foreach ($missing as $id) {
                $this->dishes[$id] = [null, null];
            }
            \App\Models\ProductVariant::withTrashed()
                ->join('products', 'products.id', '=', 'product_variants.product_id')
                ->whereIn('product_variants.id', $missing)
                ->get(['product_variants.id', 'products.id as dish_product_id', 'products.category_id as dish_category_id', 'products.wait_minutes as dish_wait_minutes'])
                ->each(function (\App\Models\ProductVariant $row) {
                    $categoryId = $row->getAttribute('dish_category_id');
                    $this->dishes[(int) $row->id] = [(int) $row->getAttribute('dish_product_id'), $categoryId !== null ? (int) $categoryId : null];
                    // P6-25: the grill's time of the dish, read with it
                    $wait = $row->getAttribute('dish_wait_minutes');
                    $this->waits[(int) $row->getAttribute('dish_product_id')] = $wait !== null ? (int) $wait : null;
                });
        }

        return $items;
    }

    /** @var array<int, int|null> product id => wait minutes (P6-25) */
    private array $waits = [];

    /**
     * P6-25: how long the line's dish takes on the grill (products.wait_minutes), null when it has none.
     */
    private function waitMinutesOf(OrderItem $item): ?int
    {
        $productId = $this->dishOf($item)[0];
        if ($productId === null) {
            return null;
        }
        if (!array_key_exists($productId, $this->waits)) {
            $wait = \App\Models\Product::withTrashed()->whereKey($productId)->value('wait_minutes');
            $this->waits[$productId] = $wait !== null ? (int) $wait : null;
        }

        return $this->waits[$productId];
    }

    /**
     * @return array{0: int|null, 1: int|null} the line's product and category ids
     */
    private function dishOf(OrderItem $item): array
    {
        if ($item->product_variant_id === null) {
            return [null, null];
        }
        if (!isset($this->dishes[(int) $item->product_variant_id])) {
            $this->prefetchDishes(collect([$item]));
        }

        return $this->dishes[(int) $item->product_variant_id];
    }

    /**
     * When the order was accepted, started cooking, became ready and was closed (delivered, cancelled, rejected or
     * refunded), from its status history (the latest row of each).
     *
     * @return array{accepted_at: ?CarbonInterface, preparing_at: ?CarbonInterface, ready_at: ?CarbonInterface, closed_at: ?CarbonInterface}
     */
    public function times(Order $order): array
    {
        /** @var array<string, CarbonInterface|null> $at */
        $at = [];
        foreach ($order->statusHistories->sortBy('id') as $history) {
            // Phase 7 (K0): a courier released (courier_assigned -> preparing or ready) is not the moment the order
            // started cooking or became ready, unless it is the first such row (the kitchen finished meanwhile)
            if ($history->from_status === OrderStatus::COURIER_ASSIGNED && isset($at[$history->status->value])
                && in_array($history->status, [OrderStatus::PREPARING, OrderStatus::READY], true)) {
                continue;
            }
            $at[$history->status->value] = $history->created_at;
        }

        $closed = null;
        foreach (OrderQueryService::TERMINAL_STATUSES as $status) {
            $closed = $at[$status->value] ?? $closed;
        }

        return [
            'accepted_at' => $at[OrderStatus::ACCEPTED->value] ?? null,
            'preparing_at' => $at[OrderStatus::PREPARING->value] ?? null,
            'ready_at' => $at[OrderStatus::READY->value] ?? null,
            'closed_at' => in_array($order->status, OrderQueryService::TERMINAL_STATUSES, true) ? $closed : null,
        ];
    }

    /**
     * P3-12: whether the kitchen display shows a line: an online line always; a POS line once sent (also when voided
     * after that), or held with a due time (a pre-order the kitchen plans by time).
     */
    public static function kitchenSees(OrderItem $item): bool
    {
        if ($item->reachedKitchen()) {
            return true;
        }

        return $item->fire_mode === \App\Enums\FireMode::HOLD && $item->due_at !== null && !$item->isVoid();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, OrderItem>  $items
     */
    private function doneCount(\Illuminate\Support\Collection $items): int
    {
        return $items->filter(fn (OrderItem $item) => in_array($item->kitchen_status->value, \App\Enums\KitchenItemStatus::doneValues(), true))->count();
    }

    /**
     * Free text for staff who do not run orders: a phone number typed into a note is masked.
     */
    protected function maskedNotes(?string $notes): ?string
    {
        return $notes === null ? null : (string) (AuditRedactor::clean(['notes' => $notes])['notes'] ?? '');
    }
}
