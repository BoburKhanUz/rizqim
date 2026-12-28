<?php

namespace App\Services\Order;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class OrderQueryService
{
    /** Orders that are finished for the dashboards: they only show up in the paginated history. */
    /**
     * Wave X round 2 (R4): the people on an order as the store's owner and manager read them: the customer and the
     * courier by name and phone, the manager by name. Never a whole users row (Telegram id and handle, balance, e-mail,
     * staff code, referrer): the staff screens show a name and call a number.
     */
    public const STAFF_PEOPLE = ['user:id,name,phone', 'courier:id,name,phone', 'manager:id,name'];

    /**
     * The answer of a staff action on an order (status, assign-courier, complete): the order with its lines and people
     * and nothing a listener of the transition happened to load on the model (a whole user, the store).
     */
    public static function staffAnswer(Order $order): Order
    {
        return $order->withoutRelations()->load(['items.variant.product', ...self::STAFF_PEOPLE]);
    }

    public const TERMINAL_STATUSES = [
        OrderStatus::DELIVERED,
        OrderStatus::CANCELED,
        OrderStatus::REJECTED,
        OrderStatus::REFUNDED,
    ];

    /** Most active orders one response carries; beyond that only the newest are sent (meta.truncated). */
    public const ACTIVE_CAP = 200;

    public const HISTORY_DEFAULT_PER_PAGE = 20;
    public const HISTORY_MAX_PER_PAGE = 50;

    /**
     * The orders a user's app lists, newest first: a courier's own deliveries, the store's orders for its owner,
     * the branch's (or store's) for a manager, and anyone else's own orders. Unbounded: kept for app versions
     * that do not send `scope` yet.
     *
     * @return Collection<int, Order>
     */
    public function visibleTo(User $user): Collection
    {
        return $this->scopedTo($user)->latest()->get();
    }

    /**
     * The user's orders that are still in progress (any non-terminal status), newest first, at most ACTIVE_CAP.
     *
     * @return array{orders: Collection<int, Order>, truncated: bool}
     */
    public function activeFor(User $user, int $cap = self::ACTIVE_CAP): array
    {
        // Listed as IN (non-terminal statuses), not NOT IN (terminal), so the (…, status, created_at) indexes apply
        $active = array_filter(
            OrderStatus::cases(),
            fn (OrderStatus $status) => !in_array($status, self::TERMINAL_STATUSES, true),
        );

        $orders = $this->scopedTo($user)
            ->whereIn('orders.status', array_map(fn (OrderStatus $status) => $status->value, $active))
            ->orderByDesc('orders.created_at')
            ->orderByDesc('orders.id')
            ->limit($cap + 1)
            ->get();

        return [
            'orders' => $orders->take($cap)->values(),
            'truncated' => $orders->count() > $cap,
        ];
    }

    /**
     * One page of the user's finished orders, keyset-paginated by (created_at desc, id desc): `$after` is the
     * decoded cursor of the previous page's last order, and next_cursor is null on the last page.
     *
     * @param  array{created_at: string, id: int}|null  $after
     * @return array{orders: Collection<int, Order>, next_cursor: string|null}
     */
    public function historyFor(User $user, int $perPage, ?array $after = null): array
    {
        $query = $this->scopedTo($user)
            ->whereIn('orders.status', array_map(fn (OrderStatus $status) => $status->value, self::TERMINAL_STATUSES));

        if ($after !== null) {
            // A row comparison, so PostgreSQL seeks the (…, created_at, id) index instead of filtering newer rows
            $query->whereRaw('(orders.created_at, orders.id) < (?, ?)', [$after['created_at'], $after['id']]);
        }

        $orders = $query
            ->orderByDesc('orders.created_at')
            ->orderByDesc('orders.id')
            ->limit($perPage + 1)
            ->get();

        $page = $orders->take($perPage)->values();
        $last = $page->last();

        return [
            'orders' => $page,
            'next_cursor' => $orders->count() > $perPage && $last ? $this->encodeCursor($last) : null,
        ];
    }

    /**
     * The opaque history cursor pointing just past this order.
     */
    public function encodeCursor(Order $order): string
    {
        $payload = json_encode([
            // The stored value as is, so no timezone or precision conversion can shift the boundary
            't' => (string) $order->getRawOriginal('created_at'),
            'i' => (int) $order->getKey(),
        ]);

        return rtrim(strtr(base64_encode((string) $payload), '+/', '-_'), '=');
    }

    /** An order newer than any: encodeCursor() of it is the top of the list. */
    public function beforeAll(): Order
    {
        return (new Order)->setRawAttributes(['id' => 1, 'created_at' => '9999-12-31 00:00:00'], true);
    }

    /**
     * A cursor made by encodeCursor(), or null when the string is not one.
     *
     * @return array{created_at: string, id: int}|null
     */
    public function decodeCursor(string $cursor): ?array
    {
        if ($cursor === '' || strlen($cursor) > 200 || !preg_match('/^[A-Za-z0-9_-]+$/', $cursor)) {
            return null;
        }

        $json = base64_decode(strtr($cursor, '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true);
        if (!is_array($data) || !is_string($data['t'] ?? null) || !is_int($data['i'] ?? null) || $data['i'] < 1) {
            return null;
        }

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i:s.u'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $data['t']);
            // Rejects overflowing dates (2026-13-45) that PHP would roll over but PostgreSQL refuses, and years no order
            // can have (PostgreSQL refuses year 0000)
            $year = $date !== false ? (int) $date->format('Y') : 0;
            if ($date !== false && $date->format($format) === $data['t'] && $year >= 1970 && $year <= 9999) {
                return ['created_at' => $data['t'], 'id' => $data['i']];
            }
        }

        return null;
    }

    /**
     * The order behind a uuid, or null when it doesn't exist or this user may not see it (OrderPolicy::view),
     * so other stores'/branches'/couriers' orders look the same as missing ones.
     */
    public function findVisible(User $user, string $uuid): ?Order
    {
        if (!Str::isUuid($uuid)) {
            return null;
        }

        $order = Order::where('uuid', $uuid)->first();

        return $order && Gate::forUser($user)->allows('view', $order) ? $order : null;
    }

    /**
     * Wave P (receipts): whether the user's list is their own orders as a buyer (the customer role only), whose items
     * then carry `seller` and `receipts` (App\Domain\Receipts\CustomerOrderReceipts). Floor staff (cashier, waiter,
     * cook, hostess) also list "their own" orders, but those are the till orders they rang up: no customer extras.
     */
    public function listsOwnOrders(User $user): bool
    {
        // A user created without a role is a customer (users.role defaults to it; the model may not have read it back)
        return ($user->role ?? UserRole::CUSTOMER) === UserRole::CUSTOMER;
    }

    /**
     * The orders this user may list, with the relations their app shows (eager loaded: a fixed number of queries
     * however many orders there are). Every scope shares it, so items have the same shape everywhere.
     *
     * @return Builder<Order>
     */
    private function scopedTo(User $user): Builder
    {
        $acting = in_array($user->role, [UserRole::OWNER, UserRole::MANAGER], true) ? app(PermissionService::class)->actingBranchId($user) : null;

        return match ($user->role) {
            // Unassigned orders carry customer contact details and couriers can't claim them
            UserRole::COURIER => Order::where('store_id', $user->store_id)
                ->where('courier_id', $user->id)
                // Wave X (X8): only what CourierOrderPresenter shows (the controller shapes a courier's orders with it)
                ->with(CourierOrderPresenter::RELATIONS),
            // P2-33: the branch they act in (a branch manager's own; a PIN session's terminal branch, NO_BRANCH: none)
            UserRole::OWNER, UserRole::MANAGER => Order::where('store_id', $user->store_id)
                ->when($acting !== null, fn ($q) => $q->where('branch_id', $acting))
                ->with(['items.variant.product.category', ...self::STAFF_PEOPLE, 'branch', 'statusHistories']),
            // Wave X round 2 (R4): a buyer's own orders are shaped by CustomerOrderResource (the lines' snapshots, no
            // menu rows); floor staff list the till orders they rang up, as before
            default => $this->listsOwnOrders($user)
                ? \App\Http\Resources\CustomerOrderResource::withCodes($user->orders()->getQuery())->with(\App\Http\Resources\CustomerOrderResource::RELATIONS)
                : $user->orders()->getQuery()->with(['items.variant.product']),
        };
    }
}
