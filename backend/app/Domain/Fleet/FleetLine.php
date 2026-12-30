<?php

namespace App\Domain\Fleet;

use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Chain\DeliveryProvider;
use App\Domain\Realtime\RevisionHooks;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;

/**
 * The one line about RIZQIM's courier on an order: for the store's staff (the board, the app, the till, the bot's card) and for
 * the customer. Of an order RIZQIM was not asked for, and with RIZQIM's couriers switched off, there is no line and no question
 * to the database.
 */
final class FleetLine
{
    public const SEARCHING = 'searching';

    public const FOUND = 'found';

    /** Nobody was found, or whoever was did not come: the store brings it itself */
    public const YOURS = 'yours';

    public const STAFF = 'array{state: string, text: string, name: string|null, phone: string|null}';

    public const CUSTOMER = 'array{state: string, text: string}';

    /** For a message that nobody draws again when a courier is found (the bot's card): true then too */
    public const CALLED_TEXT = 'RIZQIM kuryeri chaqirildi';

    public const YOURS_TEXT = "Kuryer topilmadi, o'zingiz yetkazing";

    /** Before the food leaves the store: the statuses in which somebody is still looked for, or waited for */
    private const HERE = [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY, OrderStatus::COURIER_ASSIGNED];

    /** @var \WeakMap<Order, Delivery|null>|null what prepare() has read, for one answer */
    private static ?\WeakMap $read = null;

    /**
     * Reads the deliveries of a whole list at once.
     *
     * @param  iterable<Order>  $orders
     */
    public static function prepare(iterable $orders): void
    {
        self::$read = null;
        $ours = [];
        foreach (Fleet::enabled() ? $orders : [] as $order) {
            if (self::isAsked($order)) {
                $ours[(int) $order->id] = $order;
            }
        }
        if ($ours === []) {
            return;
        }
        $deliveries = Delivery::query()->whereIn('order_id', array_keys($ours))->with('courier:id,name,phone')->get()->keyBy('order_id');
        /** @var \WeakMap<Order, Delivery|null> $read */
        $read = new \WeakMap();
        foreach ($ours as $id => $order) {
            $read[$order] = $deliveries->get($id);
        }
        self::$read = $read;
    }

    /**
     * The line is a part of the order for whoever reads it: a delivery of an order RIZQIM was asked for moves the tokens the
     * order's own row would (RevisionMap: a list read with an ETag is read again). Other deliveries never did.
     */
    public static function moved(Delivery $delivery): void
    {
        $hooks = app(RevisionHooks::class);
        $hooks->touchRows('orders', $hooks->rowsById('orders', (int) $delivery->order_id));
    }

    /** It is RIZQIM's to bring at this moment: a courier is looked for, asked, or on the way to the store. The staff are told nothing of "nobody takes it". */
    public static function isWithRizqim(Order $order): bool
    {
        return in_array(self::stateOf($order, self::deliveryOf($order)), [self::SEARCHING, self::FOUND], true);
    }

    /** It has come to the store after all, and nobody of the store has it yet. */
    public static function isForStore(Order $order): bool
    {
        return self::stateOf($order, self::deliveryOf($order)) === self::YOURS;
    }

    /**
     * $contact: whether the viewer may read names and phones.
     *
     * @return array{state: string, text: string, name: string|null, phone: string|null}|null
     */
    public static function forStaff(Order $order, bool $contact): ?array
    {
        $delivery = self::deliveryOf($order);
        $state = self::stateOf($order, $delivery);
        if ($state === null) {
            return null;
        }
        /** @var User|null $courier */
        $courier = $state === self::FOUND && $contact ? $delivery?->courier : null;

        return [
            'state' => $state,
            'text' => match ($state) {
                self::SEARCHING => 'RIZQIM kuryeri qidirilmoqda',
                self::FOUND => 'RIZQIM kuryeri' . ($courier !== null ? ': ' . implode(', ', array_filter([$courier->name, $courier->phone])) : ''),
                default => self::YOURS_TEXT,
            },
            'name' => $courier?->name,
            'phone' => $courier?->phone,
        ];
    }

    /**
     * Until the food leaves the store; from then on the order's status says it all.
     *
     * @return array{state: string, text: string}|null
     */
    public static function forCustomer(Order $order): ?array
    {
        $delivery = in_array($order->status, self::HERE, true) ? self::deliveryOf($order) : null;
        if ($delivery === null || $delivery->current_provider === null) {
            return null;
        }
        $state = self::stateOf($order, $delivery) ?? self::YOURS;

        return match ($state) {
            self::SEARCHING => ['state' => $state, 'text' => 'Kuryer qidirilmoqda'],
            self::FOUND => ['state' => $state, 'text' => 'Kuryer kelmoqda'],
            default => ['state' => 'store', 'text' => "Buyurtmani restoran o'zi yetkazadi"],
        };
    }

    private static function stateOf(Order $order, ?Delivery $delivery): ?string
    {
        if ($delivery === null || $delivery->current_provider === null) {
            return null;
        }
        $here = in_array($order->status, self::HERE, true);
        if ($delivery->current_provider !== DeliveryProvider::STORE) {
            return match ($delivery->state) {
                DeliveryState::RELEASED, DeliveryState::OFFERED => $here && $order->courier_id === null ? self::SEARCHING : null,
                DeliveryState::ACCEPTED, DeliveryState::PICKED_UP, DeliveryState::AT_CUSTOMER => self::FOUND,
                default => null,
            };
        }

        return $here && $delivery->state === DeliveryState::RELEASED && $order->courier_id === null
            && $delivery->provider_reason?->isNews() === true && !FleetAssignments::isUnpaid($order) ? self::YOURS : null;
    }

    private static function deliveryOf(Order $order): ?Delivery
    {
        if (!Fleet::enabled() || !self::isAsked($order)) {
            return null;
        }
        if (self::$read !== null && self::$read->offsetExists($order)) {
            $delivery = self::$read[$order];
            // Once: whoever asks later asks the row
            self::$read->offsetUnset($order);

            return $delivery;
        }

        return Delivery::query()->where('order_id', $order->id)->with('courier:id,name,phone')->first();
    }

    /** Whether RIZQIM may have been asked for it: said by the order alone. */
    private static function isAsked(Order $order): bool
    {
        return (in_array($order->status, self::HERE, true) || $order->status->isOnTheWay()) && FleetDelivery::isOf($order);
    }
}
