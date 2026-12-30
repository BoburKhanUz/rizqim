<?php

namespace App\Http\Resources;

use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\FleetLine;
use App\Domain\Pos\Menu\Combos;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Features\Features;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Order\PaymentLinkService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Wave X round 2 (R4): an order as its buyer reads it (GET /orders with a customer's token, and the answer of
 * POST /orders/{uuid}/cancel). An allowlist, so a column added to orders, order_items or the menu later never reaches
 * a customer by itself: what the Mini App's order screens show (the list, the receipts, the complaint and rating
 * forms) and nothing of the store's bookkeeping — no commission, settlement, merchant account, staff ids, till or sync
 * columns — and no menu rows behind the lines (stock, sku): a line is its snapshot.
 *
 * The field names are the ones the whole Order model serializes, so the apps read it as before. A named resource
 * rather than CourierOrderPresenter's plain array, so the API spec has a schema of its own for it (`CustomerOrderResource`)
 * instead of the 100-field `Order`.
 *
 * `seller`, `receipts`, `refund` and `refund_*` are what CustomerOrderReceipts, StoreOwnRefund and CustomerRefundWords attached
 * (null, [] and null when they were not).
 *
 * @property Order $resource
 */
class CustomerOrderResource extends JsonResource
{
    /** The relations the shape reads: a fixed number of queries per list, and no menu rows. */
    public const RELATIONS = ['items', 'store:id,name,phone', 'branch:id,name,phone'];

    /** An attribute of withCodes(): the order's delivery asks for the customer's code. Never in an answer. */
    private const HAS_CODE = 'delivery_has_code';

    /** Never wrapped in `data`: the controller's envelope carries it. */
    public static $wrap = null;

    /**
     * @param  iterable<int, Order>  $orders
     * @return Collection<int, array<string, mixed>>
     */
    public static function list(iterable $orders): Collection
    {
        $orders = Collection::make($orders);
        // Which stores have the courier app: one read for the list, none when no order in it may have a code
        Features::enabledAmong(Features::COURIER_APP, $orders->filter(fn (Order $order): bool => self::mayHaveCode($order))->map(fn (Order $order): int => (int) $order->store_id)->all());
        FleetLine::prepare($orders);
        /** @var Collection<int, array<string, mixed>> $list */
        $list = $orders->map(fn (Order $order): array => (new self($order))->resolve())->values();

        return $list;
    }

    /**
     * @return array{
     *     id: int,
     *     uuid: string,
     *     short_code: string|null,
     *     store_id: int,
     *     branch_id: int|null,
     *     store_name: string|null,
     *     branch_name: string|null,
     *     store_phone: string|null,
     *     status: \App\Enums\OrderStatus,
     *     payment_status: \App\Enums\PaymentStatus,
     *     payment_method: string,
     *     order_type: \App\Enums\OrderType,
     *     type: string|null,
     *     currency: string,
     *     subtotal: string,
     *     discount: string,
     *     delivery_price: string,
     *     packaging_amount: string,
     *     packaging_lines: list<array{rule_id: int|null, name: string, quantity: int, unit: string|null, unit_price: string|null, amount: string, removed: bool}>,
     *     total_price: string,
     *     notes: string|null,
     *     cancel_reason: \App\Enums\CancelReason|null,
     *     cancel_note: string|null,
     *     address: string|null,
     *     shipping_address: array{address?: string|null, latitude?: float|null, longitude?: float|null, apartment?: string|null, floor?: string|null}|null,
     *     queue_number: int|null,
     *     pickup_status: string|null,
     *     pickup_at: string|null,
     *     payment_expires_at: string|null,
     *     can_cancel: bool,
     *     created_at: string|null,
     *     updated_at: string|null,
     *     items: list<array{id: int, product_name: string, variant_name: string|null, quantity: float, unit: \App\Enums\MenuUnit, unit_price: string, modifiers: list<array{id: int, uuid: string, group_id: int|null, group_name: string|null, name: string, price_delta: string, quantity: int, total: string}>, modifiers_total: string, total_price: string, combo_parts: list<array{slot_name: string, name: string, variant_name: string|null, quantity: int, label: string}>|null}>,
     *     seller: array{legal_name: string|null, tin: string|null, legal_address: string|null, phone: string|null, complaint_contact: string|null}|null,
     *     receipts: list<array{uuid: string|null, type: string, status: string, provider: string|null, url: string|null, issued_at: string|null}>,
     *     refund: array{refund_by: string, returned: bool}|null,
     *     refund_amount: string|null,
     *     refund_due: string|null,
     *     refund_returned: string|null,
     *     delivery_code: string|null,
     *     fleet?: array{state: string, text: string},
     * }
     */
    public function toArray(?Request $request): array
    {
        $order = $this->resource;
        // Lists come with these eager loaded (OrderQueryService); the cancel answer loads what is missing
        $order->loadMissing(self::RELATIONS);
        $fleet = FleetLine::forCustomer($order);

        return [
            'id' => $order->id,
            'uuid' => $order->uuid,
            'short_code' => $order->short_code,
            // The rating form and the complaint form name the store and the order by these
            'store_id' => $order->store_id,
            'branch_id' => $order->branch_id,
            // Whose order it is and whom to call: the branch's phone, else the store's
            'store_name' => $order->store?->name,
            'branch_name' => $order->branch?->name,
            'store_phone' => self::phone($order->branch?->phone) ?? self::phone($order->store?->phone),
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'order_type' => $order->order_type,
            'type' => $order->type,
            'currency' => $order->currency,
            // What the customer was charged, line by line
            'subtotal' => $order->subtotal,
            'discount' => $order->discount,
            'delivery_price' => $order->delivery_price,
            'packaging_amount' => $order->packaging_amount,
            /** @var list<array{rule_id: int|null, name: string, quantity: int, unit: string|null, unit_price: string|null, amount: string, removed: bool}> */
            'packaging_lines' => self::packagingLines($order->packaging_lines),
            'total_price' => $order->total_price,
            // The customer's own comment and delivery point
            'notes' => $order->notes,
            'cancel_reason' => $order->cancel_reason,
            'cancel_note' => $order->cancel_note,
            'address' => $order->address,
            /** @var array{address?: string|null, latitude?: float|null, longitude?: float|null, apartment?: string|null, floor?: string|null}|null */
            'shipping_address' => self::shippingAddress($order->shipping_address),
            // P6-13 / P6-34: the pickup number the counter calls and a pickup for later
            'queue_number' => $order->queue_number,
            'pickup_status' => $order->pickup_status,
            'pickup_at' => $order->pickup_at?->toJSON(),
            // Until when an online order waits for its payment; null when it does not
            'payment_expires_at' => PaymentLinkService::expiresAt($order)?->toIso8601String(),
            // Whether POST /orders/{uuid}/cancel is open to them now
            'can_cancel' => $order->isCancellableByCustomer(),
            'created_at' => $order->created_at?->toJSON(),
            'updated_at' => $order->updated_at?->toJSON(),
            'items' => $order->items
                // A line voided at the till was not sold: it is not in the total either
                ->filter(fn (OrderItem $item) => $item->voided_at === null)
                ->map(fn (OrderItem $item) => self::item($item))
                ->values()
                ->all(),
            /**
             * The seller when the order was placed (App\Domain\Receipts\SellerDetails)
             *
             * @var array{legal_name: string|null, tin: string|null, legal_address: string|null, phone: string|null, complaint_contact: string|null}|null
             */
            'seller' => self::attached($order, 'seller'),
            /**
             * The order's fiscal receipts; `url` is only ever an https ofd.soliq.uz link
             *
             * @var list<array{uuid: string|null, type: string, status: string, provider: string|null, url: string|null, issued_at: string|null}>
             */
            'receipts' => self::attached($order, 'receipts') ?? [],
            /**
             * A refund the restaurant makes from its own account (owner decision 4), else null
             *
             * @var array{refund_by: string, returned: bool}|null
             */
            'refund' => self::attached($order, 'refund'),
            /**
             * What was approved to go back of a paid order in parts, in all; null when there is none (the refund of the
             * whole delivered order is its status, `refunded`)
             *
             * @var string|null
             */
            'refund_amount' => self::attached($order, 'refund_approved')['amount'] ?? null,
            /**
             * What is still on its way back to the customer of a cancelled, rejected, refunded or partly refunded order;
             * null when no refund was decided
             *
             * @var string|null
             */
            'refund_due' => self::attached($order, 'refund_sums')['due'] ?? null,
            /**
             * What the customer has again: seen back at the provider, on the keshbek balance, or written down as given back
             * by the restaurant or RIZQIM; null when no refund was decided
             *
             * @var string|null
             */
            'refund_returned' => self::attached($order, 'refund_sums')['returned'] ?? null,
            /**
             * Phase 7 (K1): the 4 digits the customer tells the courier at the door; null unless the order is on its way
             * and the store hands over by code
             *
             * @var string|null
             */
            'delivery_code' => self::deliveryCode($order),
            /**
             * Until the food leaves the store, who is to bring an order of RIZQIM's couriers; no such key in any other order
             *
             * @var array{state: 'searching'|'found'|'store', text: string}
             */
            'fleet' => $this->when($fleet !== null, $fleet),
        ];
    }

    /**
     * The buyer's list says itself which of its orders are on their way with a code (review, minor 1): a customer of a
     * store without the courier app costs no query more. Nothing is asked on a server without a code key.
     *
     * @param  Builder<Order>  $orders
     * @return Builder<Order>
     */
    public static function withCodes(Builder $orders): Builder
    {
        if (!filled(config('courier.confirmation.code_key'))) {
            return $orders;
        }

        return $orders->select('orders.*')->selectSub(Delivery::query()->toBase()->selectRaw('true')->whereColumn('deliveries.order_id', 'orders.id')
            ->whereIn('orders.status', array_map(fn (OrderStatus $status) => $status->value, OrderStatus::onTheWay()))
            ->where('deliveries.confirm_mode', ConfirmationMode::CODE->value)->limit(1), self::HAS_CODE);
    }

    private static function mayHaveCode(Order $order): bool
    {
        return $order->order_type === OrderType::DELIVERY && $order->status->isOnTheWay()
            && app()->bound(DeliveryConfirmation::class)
            && (bool) $order->getAttributeValue(self::HAS_CODE);
    }

    private static function deliveryCode(Order $order): ?string
    {
        return self::mayHaveCode($order) && Features::enabledInRequest(Features::COURIER_APP, (int) $order->store_id)
            ? app(DeliveryConfirmation::class)->codeFor($order)
            : null;
    }

    private static function phone(?string $phone): ?string
    {
        $phone = trim((string) $phone);

        return $phone !== '' ? $phone : null;
    }

    /**
     * One line as it was sold: the snapshot of the names, the quantity and the prices the customer paid.
     *
     * @return array<string, mixed>
     */
    private static function item(OrderItem $item): array
    {
        return [
            'id' => $item->id,
            'product_name' => $item->product_name,
            'variant_name' => $item->variant_name,
            'quantity' => $item->quantity,
            'unit' => $item->unit,
            'unit_price' => $item->unit_price,
            /** @var list<array{id: int, uuid: string, group_id: int|null, group_name: string|null, name: string, price_delta: string, quantity: int, total: string}> */
            'modifiers' => array_map(fn (array $modifier) => array_intersect_key(
                $modifier,
                array_flip(['id', 'uuid', 'group_id', 'group_name', 'name', 'price_delta', 'quantity', 'total'])
            ), array_values(array_filter($item->modifiers ?? [], 'is_array'))),
            'modifiers_total' => $item->modifiers_total,
            'total_price' => $item->total_price,
            // P6-31: the parts of a combo as the receipt lists them: names only, no part prices or menu ids
            /** @var list<array{slot_name: string, name: string, variant_name: string|null, quantity: int, label: string}>|null */
            'combo_parts' => $item->isComboLine() ? Combos::receiptParts($item->combo_parts) : null,
        ];
    }

    /**
     * The packaging lines of the order (P6-34) without their fiscal codes and the reason staff gave for removing one.
     *
     * @param  array<int, array<string, mixed>>|null  $lines
     * @return list<array<string, mixed>>
     */
    private static function packagingLines(?array $lines): array
    {
        return array_map(fn (array $line) => [
            'rule_id' => isset($line['rule_id']) ? (int) $line['rule_id'] : null,
            'name' => (string) ($line['name'] ?? ''),
            'quantity' => (int) ($line['quantity'] ?? 1),
            'unit' => isset($line['unit']) ? (string) $line['unit'] : null,
            'unit_price' => isset($line['unit_price']) ? (string) $line['unit_price'] : null,
            'amount' => (string) ($line['amount'] ?? '0.00'),
            'removed' => !empty($line['removed']),
        ], array_values(array_filter($lines ?? [], 'is_array')));
    }

    /**
     * @param  array<string, mixed>|null  $raw
     * @return array<string, mixed>|null
     */
    private static function shippingAddress(?array $raw): ?array
    {
        if ($raw === null) {
            return null;
        }

        return array_intersect_key($raw, array_flip(['address', 'latitude', 'longitude', 'apartment', 'floor']));
    }

    /** What CustomerOrderReceipts / StoreOwnRefund set on the order as a relation (a collection), or null. */
    private static function attached(Order $order, string $relation): mixed
    {
        return $order->relationLoaded($relation) ? $order->getRelation($relation)?->toArray() : null;
    }
}
