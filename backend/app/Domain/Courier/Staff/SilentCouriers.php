<?php

namespace App\Domain\Courier\Staff;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Courier\Shifts\ShiftKey;
use App\Domain\Courier\Tracking\CourierSignals;
use App\Domain\Courier\Tracking\GeoClaim;
use App\Domain\Courier\Tracking\GeoDown;
use App\Domain\Courier\Tracking\GeoState;
use App\Domain\Courier\Tracking\GeoStore;
use App\Domain\Courier\Tracking\Gps;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Phase 7, K3-S5 (docs/PHASE7_PLAN.md "Signal yo'qolsa"): the couriers whose phones went silent, every minute. First the
 * courier is told (`location_lost`), then the staff if food is on the way, each once per silence; after half an hour a
 * shift with nothing in the courier's hands ends (`stale`), and what they had not picked up goes to somebody else. With
 * food on the way it never ends by itself, whatever the silence.
 *
 * Only a silence that was listened to counts: not known is not silent, and an outage of ours (this command or
 * `redis-geo` not running) starts every silence anew. An end by `stale` touches no balance and no debt, and the setting
 * `end_shift_with_cash` does not stop it: the money is handed in as ever.
 */
class SilentCouriers
{
    /** Two runs further apart than this: nobody was listening */
    private const GAP_SECONDS = 180;

    public function __construct(
        private readonly GeoStore $geo,
        private readonly CourierShifts $shifts,
        private readonly ShiftKey $keys,
    ) {}

    /**
     * @return array{told: int, staff: int, ended: int}|null null: tracking is off on the server, or the store of the positions does not answer
     */
    public function run(): ?array
    {
        if (!Gps::serverEnabled()) {
            return null;
        }
        $done = ['told' => 0, 'staff' => 0, 'ended' => 0];
        try {
            $since = $this->geo->listeningSince($this->now(), self::GAP_SECONDS);
            CourierShift::query()->open()->where('needs_reassign', false)->whereNotNull('device_id')->chunkById(200, function (Collection $shifts) use ($since, &$done) {
                foreach ($shifts->groupBy('store_id') as $storeId => $ofStore) {
                    if (Gps::enabledFor((int) $storeId)) {
                        $ofStore->each(fn (CourierShift $shift) => rescue(fn () => $this->keepKey($shift)));
                        $this->store((int) $storeId, $ofStore, $since, $done);
                    } elseif ($ofStore->contains(fn (CourierShift $shift) => rescue(fn () => $this->keys->kept((int) $shift->id), report: false) !== null)) {
                        // A request that read the flag just before it went off may have written a key after it
                        $this->shifts->untrackStore((int) $storeId);
                    }
                }
            });
        } catch (GeoDown) {
            return null;
        }

        return $done;
    }

    /**
     * @param  Collection<int, CourierShift>  $shifts
     * @param  array{told: int, staff: int, ended: int}  $done
     *
     * @throws GeoDown
     */
    private function store(int $storeId, Collection $shifts, int $since, array &$done): void
    {
        $couriers = array_values($shifts->map(fn (CourierShift $shift) => (int) $shift->courier_id)->all());
        $state = $this->geo->read($couriers);
        $silent = $shifts->filter(fn (CourierShift $shift) => ($this->silence($shift, $state, $since) ?? 0) >= $this->first());
        if ($silent->isEmpty()) {
            return;
        }
        $couriers = array_values($silent->map(fn (CourierShift $shift) => (int) $shift->courier_id)->all());
        $withOrder = CourierSignals::withOrder($storeId, $couriers);
        $holding = $this->holding($storeId, $couriers);
        foreach ($silent as $shift) {
            $id = (int) $shift->courier_id;
            $silence = (int) $this->silence($shift, $state, $since);
            $heard = $this->now() - $silence;
            if ($silence >= CourierSignals::limit('lost', isset($withOrder[$id]), $state)
                && $this->claim($shift, GeoClaim::COURIER, min($heard, $this->now() - (int) config('courier.gps.lost.push_every_s')))) {
                $done['told']++;
                $this->tell(fn (CourierNotifier $notifier) => $notifier->locationLost($shift));
            }
            if (isset($holding[$id])) {
                // A courier with nothing but failed food is asked for a sign every five minutes, as one without an order
                $after = isset($withOrder[$id]) ? CourierSignals::underPressure((int) config('courier.gps.lost.staff_after_s'), $state) : (int) config('courier.gps.lost.waiting_s');
                if ($silence >= $after && $this->claim($shift, GeoClaim::STAFF, $heard)) {
                    $done['staff']++;
                    $this->tell(fn (CourierNotifier $notifier) => $notifier->courierSilent($shift));
                }
            } elseif ($silence >= (int) config('courier.gps.stale_after_s')) {
                $done['ended'] += rescue(fn () => $this->end($shift, $since), false) ? 1 : 0;
            }
        }
    }

    /** What the courier had not picked up goes on; the money they hold is said to the staff and stays as it is. */
    private function end(CourierShift $shift, int $since): bool
    {
        // The phone may be back since the list was read
        if (($this->silence($shift, $this->geo->read([(int) $shift->courier_id]), $since) ?? 0) < (int) config('courier.gps.stale_after_s')) {
            return false;
        }
        try {
            $ended = $this->shifts->end($shift, CourierShiftEndReason::STALE);
        } catch (CourierRefusal) {
            // Picked up a moment ago: never ended under it
            return false;
        }
        if ($ended->end_reason !== CourierShiftEndReason::STALE) {
            return false;
        }
        if (self::holdsMoney($ended)) {
            $this->tell(fn (CourierNotifier $notifier) => $notifier->courierSilent($ended));
        }

        return true;
    }

    /** Whether the courier owes the store cash (never how much: the notice goes to people who may not see the sums). */
    public static function holdsMoney(CourierShift $shift): bool
    {
        $book = app(CourierCashBook::class);

        return $book->active() && Money::of($book->outstanding((int) $shift->courier_id, (int) $shift->store_id)['balance'] ?? '0.00')->isPositive();
    }

    /**
     * The couriers with goods in their hands: on the way, or handed over or cancelled and not given back yet.
     *
     * @param  list<int>  $courierIds
     * @return array<int, true>
     */
    private function holding(int $storeId, array $courierIds): array
    {
        $holding = [];
        Delivery::query()->where('store_id', $storeId)
            ->where(fn ($goods) => $goods->where(fn ($own) => $own->whereIn('courier_id', $courierIds)->onTheWay())
                ->orWhere(fn ($held) => $held->whereIn('cash_held_by', $courierIds)->where(fn ($why) => $why->where('handover_pending', true)->orWhere('return_pending', true))))
            ->get(['id', 'courier_id', 'cash_held_by', 'state', 'returned_at', 'handover_pending', 'return_pending'])
            ->each(function (Delivery $delivery) use (&$holding) {
                if ($delivery->courier_id !== null && $delivery->isOnTheWay()) {
                    $holding[(int) $delivery->courier_id] = true;
                }
                if ($delivery->cash_held_by !== null && ($delivery->handover_pending || $delivery->return_pending)) {
                    $holding[(int) $delivery->cash_held_by] = true;
                }
            });

        return $holding;
    }

    /** Null: not known, which is never silent. */
    private function silence(CourierShift $shift, GeoState $state, int $since): ?int
    {
        $last = $state->of((int) $shift->courier_id, (int) $shift->id)?->lastHeard();

        return $last === null ? null : $this->now() - max($last, $since);
    }

    /** The shortest silence that means anything: most runs read nothing more. */
    private function first(): int
    {
        return (int) config('courier.gps.lost.on_delivery_s');
    }

    private function claim(CourierShift $shift, GeoClaim $what, int $before): bool
    {
        return $this->geo->claim((int) $shift->courier_id, (int) $shift->id, $what, $this->now(), $before);
    }

    /** A shared Redis that lost the keys (or an update that emptied the cache) stops nobody for longer than a minute. */
    private function keepKey(CourierShift $shift): void
    {
        if ($this->keys->kept((int) $shift->id) === null && !CourierShift::query()->whereKey($shift->id)->signedOut()->exists()) {
            $this->shifts->keepKey($shift, (int) $shift->device_id);
        }
    }

    /**
     * @param  \Closure(CourierNotifier): void  $say
     */
    private function tell(\Closure $say): void
    {
        if (app()->bound(CourierNotifier::class)) {
            rescue(fn () => $say(app(CourierNotifier::class)));
        }
    }

    private function now(): int
    {
        return (int) now()->getTimestamp();
    }
}
