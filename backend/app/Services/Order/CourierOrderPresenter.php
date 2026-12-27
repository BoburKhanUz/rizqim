<?php

namespace App\Services\Order;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Wave X (X8): an order as a courier's token reads it (GET /orders and the answers of POST /orders/{uuid}/status and
 * /complete). An allowlist, so a column added to orders, users or branches later never reaches a courier by itself:
 * what the delivery screen shows and nothing else. No commission, settlement, ledger or other internal column; of the
 * customer only the name and the phone; of the branch only where to pick the order up.
 *
 * Once the order is final (OrderQueryService::TERMINAL_STATUSES: delivered, canceled, rejected, refunded) the phone,
 * the address, the coordinates, the apartment/floor and the customer's comment are null: a courier's history (and a
 * lost or stolen phone) is not a list of the store's customers. No grace period: the answer to "delivered" is already
 * the final shape; a problem after the hand-over goes through the store, whose staff still read the contact. The
 * name, the order code, the times and the amounts stay, for the "delivered today" list and its totals.
 *
 * The field names are the ones the whole Order model serializes, so the apps read it as before.
 */
class CourierOrderPresenter
{
    /** The relations (and their columns) the shape reads: a fixed number of queries per list. */
    public const RELATIONS = [
        'items',
        'user:id,name,phone',
        'branch:id,name,address,phone,latitude,longitude',
    ];

    /** Whether this user's order responses are the courier shape (the courier role only; staff standing in are not). */
    public static function appliesTo(?User $user): bool
    {
        return $user?->role === UserRole::COURIER;
    }

    /**
     * @param  iterable<int, Order>  $orders
     * @return Collection<int, array<string, mixed>>
     */
    public function list(iterable $orders): Collection
    {
        return Collection::make($orders)->map(fn (Order $order) => $this->present($order))->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Order $order): array
    {
        // Lists come with these eager loaded (OrderQueryService); the complete/status answers load what is missing
        $order->loadMissing(self::RELATIONS);

        $final = in_array($order->status, OrderQueryService::TERMINAL_STATUSES, true);
        $shipping = $final ? null : $this->shippingAddress($order->shipping_address);
        $customer = $order->user;
        $branch = $order->branch;

        return [
            'id' => $order->id,
            'uuid' => $order->uuid,
            'short_code' => $order->short_code,
            'status' => $order->status->value,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'order_type' => $order->order_type,
            'type' => $order->type,
            'currency' => $order->currency,
            // What the courier collects (cash) and the delivery fee the screen totals per day
            'total_price' => $order->total_price,
            'delivery_price' => $order->delivery_price,
            'notes' => $final ? null : $order->notes,
            'address' => $shipping['address'] ?? null,
            'shipping_address' => $shipping,
            'branch_id' => $order->branch_id,
            'courier_id' => $order->courier_id,
            'created_at' => $order->created_at,
            'updated_at' => $order->updated_at,
            'items' => $order->items
                // A line voided at the till is not in the bag
                ->filter(fn (OrderItem $item) => $item->voided_at === null)
                ->map(fn (OrderItem $item) => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                ])
                ->values()
                ->all(),
            'user' => $customer === null ? null : [
                'name' => $customer->name,
                'phone' => $final ? null : $customer->phone,
            ],
            'branch' => $branch === null ? null : [
                'id' => $branch->id,
                'name' => $branch->name,
                'address' => $branch->address,
                'phone' => $branch->phone,
                'latitude' => $branch->latitude,
                'longitude' => $branch->longitude,
            ],
        ];
    }

    /**
     * The delivery point of an open order: the address line, the coordinates and the apartment/floor (audit au4).
     *
     * @param  array<string, mixed>|null  $raw
     * @return array<string, mixed>|null
     */
    private function shippingAddress(?array $raw): ?array
    {
        if ($raw === null) {
            return null;
        }

        return array_intersect_key($raw, array_flip(['address', 'latitude', 'longitude', 'apartment', 'floor']));
    }
}
