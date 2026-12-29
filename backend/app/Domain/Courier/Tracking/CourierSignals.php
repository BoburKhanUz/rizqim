<?php

namespace App\Domain\Courier\Tracking;

use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;

/**
 * Phase 7, K3-S5 (docs/PHASE7_PLAN.md 5.1 "Signal" and "Signal yo'qolsa"): what the rest of the courier app writes into and
 * reads out of the GeoStore. Nothing here throws and nothing waits for it: a store that does not answer is "not known",
 * and what is not known changes nothing (on shift = online, nobody is told, no shift ends). With tracking switched off on
 * the server no method asks anything of anybody.
 */
class CourierSignals
{
    public function __construct(private readonly GeoStore $geo) {}

    /**
     * A shift started, or was started again. $located: what the app said of its permission (null: an app that says nothing).
     * $moved: on another phone than before, or by a courier who had been signed out.
     */
    public function started(CourierShift $shift, ?bool $located, bool $moved): void
    {
        if ($shift->device_id === null || !Gps::enabledFor((int) $shift->store_id)) {
            return;
        }
        $this->quietly(function () use ($shift, $located, $moved) {
            if ($located === true) {
                $this->geo->begin((int) $shift->courier_id, (int) $shift->id, (int) $shift->device_id, $this->now());
            } elseif ($located === false || $moved) {
                // What the other phone said is not this one's; without the permission nothing comes, and that is no silence
                $this->geo->wipe((int) $shift->courier_id, null);
            }
        });
    }

    /** A request of the courier's app: the phone lives, whether its location service does or not. */
    public function seen(int $courierId, int $deviceId): void
    {
        if (Gps::serverEnabled()) {
            $this->quietly(fn () => $this->geo->seen($courierId, $deviceId, $this->now()));
        }
    }

    /** The shift is over, or its phone may send no more: nothing of where the courier was is left. */
    public function forget(CourierShift $shift): void
    {
        if (Gps::serverEnabled()) {
            $this->quietly(fn () => $this->geo->wipe((int) $shift->courier_id, (int) $shift->id));
        }
    }

    /** Whatever is left of a person (the account is erased). */
    public function forgetCourier(int $courierId): void
    {
        if (Gps::serverEnabled()) {
            $this->quietly(fn () => $this->geo->wipe($courierId, null));
        }
    }

    /**
     * What is known of the couriers of a store. Null: the store is not tracked, or nothing could be asked.
     *
     * @param  list<int>  $courierIds
     */
    public function read(int $storeId, array $courierIds): ?GeoState
    {
        return Gps::enabledFor($storeId) ? $this->quietly(fn () => $this->geo->read($courierIds)) : null;
    }

    /**
     * Seconds since the phones of these couriers were last heard of, for those on shift of whom anything is known.
     *
     * @param  list<int>  $courierIds
     * @return array<int, int>
     */
    public function lastContacts(int $storeId, array $courierIds): array
    {
        if ($courierIds === [] || ($state = $this->read($storeId, $courierIds)) === null) {
            return [];
        }
        $contacts = [];
        foreach (CourierShift::query()->where('store_id', $storeId)->whereIn('courier_id', $courierIds)->open()->get(['id', 'courier_id']) as $shift) {
            $silence = self::silence($state->of((int) $shift->courier_id, (int) $shift->id));
            if ($silence !== null) {
                $contacts[(int) $shift->courier_id] = $silence;
            }
        }

        return $contacts;
    }

    /**
     * Of these couriers, those who are out of contact by the rules of `online`.
     *
     * @param  list<int>  $courierIds
     * @return array<int, true>
     */
    public function offline(int $storeId, array $courierIds): array
    {
        if ($courierIds === [] || ($state = $this->read($storeId, $courierIds)) === null) {
            return [];
        }
        $withOrder = self::withOrder($storeId, $courierIds);
        $offline = [];
        foreach (CourierShift::query()->where('store_id', $storeId)->whereIn('courier_id', $courierIds)->open()->get(['id', 'courier_id']) as $shift) {
            $id = (int) $shift->courier_id;
            if (!self::online($state->of($id, (int) $shift->id), isset($withOrder[$id]), $state)) {
                $offline[$id] = true;
            }
        }

        return $offline;
    }

    /**
     * Which of these couriers have an order from `accepted` to `at_customer`: their phones send every minute, the others'
     * every five (`gps.active`, `gps.paused`), so they are missed sooner.
     *
     * @param  list<int>  $courierIds
     * @return array<int, true>
     */
    public static function withOrder(int $storeId, array $courierIds): array
    {
        return $courierIds === [] ? [] : array_fill_keys(array_map('intval', Delivery::query()->where('store_id', $storeId)->whereIn('courier_id', $courierIds)
            ->whereIn('state', [DeliveryState::ACCEPTED->value, DeliveryState::PICKED_UP->value, DeliveryState::AT_CUSTOMER->value])
            ->distinct()->pluck('courier_id')->all()), true);
    }

    /** Seconds since the phone was last heard of; null: not known. */
    public static function silence(?GeoRecord $record): ?int
    {
        $last = $record?->lastHeard();

        return $last === null ? null : max(0, now()->getTimestamp() - $last);
    }

    /** Online: heard of lately enough for what the courier has in hand, or not known (then on shift is all there is). */
    public static function online(?GeoRecord $record, bool $withOrder, GeoState $state): bool
    {
        $silence = self::silence($record);

        return $silence === null || $silence <= self::limit('online', $withOrder, $state);
    }

    /**
     * After how many seconds of silence: `online` (offline then) or `lost` (the push). Under pressure the server itself slowed
     * the phones down: three of the batches it asks for may go missing.
     */
    public static function limit(string $which, bool $withOrder, GeoState $state): int
    {
        return $withOrder
            ? self::underPressure((int) config("courier.gps.{$which}.on_delivery_s"), $state)
            : (int) config("courier.gps.{$which}.waiting_s");
    }

    public static function underPressure(int $seconds, GeoState $state): int
    {
        return $state->pressure === null ? $seconds : max($seconds, 3 * $state->uploadSeconds());
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $ask
     * @return T|null
     */
    private function quietly(\Closure $ask): mixed
    {
        try {
            return $ask();
        } catch (GeoDown) {
            // Said once, by the store itself
            return null;
        }
    }

    private function now(): int
    {
        return (int) now()->getTimestamp();
    }
}
