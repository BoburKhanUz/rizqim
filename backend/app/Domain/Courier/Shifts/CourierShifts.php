<?php

namespace App\Domain\Courier\Shifts;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Deliveries\DeliveryHandBack;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\EndShiftWithCash;
use App\Domain\Courier\Events\CourierShiftChanged;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Http\Middleware\EnsureCourierAccess;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Tracking\CourierSignals;
use App\Domain\Courier\Tracking\Gps;
use App\Domain\Fleet\Fleet;
use App\Domain\Fleet\FleetCouriers;
use App\Domain\Fleet\FleetRefusal;
use App\Domain\Fleet\FleetShifts;
use App\Enums\OrderStatus;
use App\Features\Features;
use App\Http\Middleware\EnsureFeature;
use App\Models\Device;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Order\OrderStatusService;
use App\Support\Money;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 5.1): the one writer of `courier_shifts`. The courier starts, moves and ends
 * their shift; end() is also the staff's (forced) and the jobs' (stale, max), signOut*() the system's.
 *
 * Locks (5.4): an order's row first, the shift's row last. A pickup and an end of the same courier's shift meet on
 * the shift's row (lockOpen()): the end sees the pickup, or the pickup comes after the end.
 */
class CourierShifts
{
    public function __construct(
        private readonly ShiftKey $keys,
        private readonly OrderStatusService $orders,
        private readonly CourierSignals $signals,
    ) {}

    public function open(int $courierId, int $storeId): ?CourierShift
    {
        return CourierShift::query()->where('courier_id', $courierId)->where('store_id', $storeId)->open()->first();
    }

    /** The courier's newest shift in the store, open or ended. */
    public function last(int $courierId, int $storeId): ?CourierShift
    {
        return CourierShift::query()->where('courier_id', $courierId)->where('store_id', $storeId)->orderByDesc('id')->first();
    }

    /** On shift, reachable and within the hours of a shift: the courier may be offered an order, or be picked for one automatically. */
    public function onShift(int $courierId, int $storeId): bool
    {
        return CourierShift::query()->where('courier_id', $courierId)->where('store_id', $storeId)->takesOrders()->exists();
    }

    /**
     * The courier's open shift with its row locked: the last lock of a move (inside the order's lock).
     */
    public function lockOpen(int $courierId, int $storeId): ?CourierShift
    {
        return CourierShift::query()->where('courier_id', $courierId)->where('store_id', $storeId)->open()->lockForUpdate()->first();
    }

    /**
     * Opens the courier's shift on $device, or answers the one that is open there. On another device: refused, or
     * moved here with $takeover (the other device loses the permission key). $located (K3): what the app said of its
     * permission to track; null: nothing.
     *
     * @throws CourierRefusal
     * @throws AuthenticationException
     */
    public function start(User $courier, Device $device, bool $takeover = false, ?bool $located = null): CourierShift
    {
        $storeId = (int) $courier->store_id;
        $changed = false;

        $shift = DB::transaction(function () use ($courier, $device, $takeover, $storeId, &$changed) {
            $this->refuseOnFleetShift($courier);
            $open = $this->lockOpen((int) $courier->id, $storeId);
            $this->refuseIfGone($courier, $storeId);
            if ($open === null) {
                try {
                    // A savepoint: a violation must leave the transaction usable
                    $created = DB::transaction(fn () => CourierShift::create([
                        'store_id' => $storeId,
                        'branch_id' => $courier->branch_id,
                        'courier_id' => $courier->id,
                        'device_id' => $device->id,
                        'started_at' => now(),
                    ]));
                    $changed = true;

                    return $created->refresh();
                } catch (UniqueConstraintViolationException) {
                    // courier_shifts_open_unique: a parallel start won, or the shift is open in a store that is not
                    // this one (the store scope and the tenant policy hide its row)
                    $open = $this->lockOpen((int) $courier->id, $storeId) ?? throw CourierRefusal::shiftInAnotherStore();
                    $this->refuseIfGone($courier, $storeId);
                }
            }

            $here = (int) $open->device_id === (int) $device->id;
            if (!$here && !$takeover) {
                throw CourierRefusal::shiftOnOtherDevice();
            }
            if (!$here || $open->needs_reassign) {
                // The courier is back (a new phone, an unblocked account): nothing waits for another courier any more
                $open->update(['device_id' => $device->id, 'needs_reassign' => false]);
                $changed = true;
            }

            return $open;
        });

        // The switch may have gone off since the route looked: signOutStore() saw no shift of ours, or this sees the flag
        if (!Features::enabledFor(Features::COURIER_APP, $storeId)) {
            $this->signOutQuietly($shift);

            throw new CourierRefusal("Bu imkoniyat restoraningiz uchun yoqilmagan.", 403, EnsureFeature::reason(Features::COURIER_APP));
        }
        $this->keepKey($shift, (int) $device->id);
        $this->signals->started($shift, $located, $changed);
        if ($changed) {
            event(new CourierShiftChanged($shift));
        }
        $this->reconcile((int) $courier->id, $storeId);

        return $shift;
    }

    /**
     * One person may be RIZQIM's courier too, under the same login phone: never on both shifts at once. No query while RIZQIM's
     * couriers are switched off.
     *
     * @throws CourierRefusal 409 `fleet_shift_open`
     */
    private function refuseOnFleetShift(User $courier): void
    {
        $phone = Fleet::enabled() ? StaffPhoneLoginService::loginPhone($courier) : null;
        if ($phone === null) {
            return;
        }
        FleetCouriers::lockPhone($phone);
        if (app(FleetShifts::class)->openUnderPhone($phone)) {
            throw FleetRefusal::fleetShiftOpen();
        }
    }

    /**
     * The route let the request in before the person was blocked, taken out of the store or given another role: refused now
     * as the route would (401 of the guard, 403 `not_courier`). Asked once the shift's row is locked (or there is none), and
     * the person's row is only read, not locked: the shift's stays the last lock. What committed before is seen here; the
     * sign-out of a block that commits later waits for the shift (signOutLocked()) and has the last word. A shift opened
     * in the very moment of a block, which found none to end, is ShiftSweep's (CourierSignOut).
     *
     * @throws CourierRefusal
     * @throws AuthenticationException
     */
    private function refuseIfGone(User $courier, int $storeId): void
    {
        $now = User::query()->find($courier->id);
        if ($now === null || $now->isBlocked() || (int) $now->store_id !== $storeId) {
            throw new AuthenticationException('Unauthenticated.', ['sanctum']);
        }
        if (!EnsureCourierAccess::allows(app(PermissionService::class), $now)) {
            throw CourierRefusal::notCourier();
        }
    }

    /**
     * Writes the permission key of a shift that is open on this device. Under the shift's lock: an end, a takeover or a
     * block that came first is seen, and one that comes after drops the key once it has committed. Written without the
     * lock, a slow request would give the key back to a phone whose shift is over. K3: that phone alone is heard from now on.
     */
    public function keepKey(CourierShift $shift, int $deviceId): void
    {
        DB::transaction(function () use ($shift, $deviceId) {
            $locked = CourierShift::query()->whereKey($shift->getKey())->lockForUpdate()->first();
            if ($locked !== null && $locked->isOpen() && !$locked->needs_reassign && $locked->device_id === $deviceId && !$this->untracked($locked)) {
                $this->keys->put($locked);
                // Under the lock as well: the end of the shift that comes after shuts the phone out again
                $this->signals->admitted($locked);
            }
        });
    }

    /** K3: the server tracks couriers, but not this store's (`courier_gps` off): no key, so a phone that goes on sending is told 401. */
    private function untracked(CourierShift $shift): bool
    {
        return Gps::serverEnabled() && !Gps::enabledFor((int) $shift->store_id);
    }

    /** keepKey() for a request that changes nothing else: only when Redis lost the key of the shift on this device. */
    public function restoreKey(int $courierId, int $storeId, int $deviceId): void
    {
        $shift = $this->open($courierId, $storeId);
        // Not tracked: no key is written, and none is missing (asked before the lock that keepKey() takes)
        if ($shift !== null && $shift->device_id === $deviceId && !$this->untracked($shift) && ($this->keys->kept((int) $shift->id)['device_id'] ?? null) !== $deviceId) {
            $this->keepKey($shift, $deviceId);
        }
    }

    /**
     * Ends the shift: what was not picked up goes back (to the next courier, or to the store), then the shift. An ended
     * shift is answered as it is. $actor: who asked; null is the system. `stale` and `max` are nobody's decision: only the offers go
     * back, and an accepted order refuses it as one on the way does (its food may be picked up, unsent on the phone: signOut()).
     * What becomes of a shift that `max` could not end is overHours()'s.
     *
     * @throws CourierRefusal 409 `active_deliveries`: something is on the way; 409 `cash_in_hand` (K2): the courier's own end while
     *                        they owe the store and its setting is `block` (nothing was changed)
     */
    public function end(CourierShift $shift, CourierShiftEndReason $reason, ?User $actor = null): CourierShift
    {
        $this->reconcile((int) $shift->courier_id, (int) $shift->store_id);

        return DB::transaction(function () use ($shift, $reason) {
            $current = CourierShift::query()->whereKey($shift->getKey())->firstOrFail();
            if (!$current->isOpen()) {
                return $current;
            }
            // Refused before anything is locked or let go
            $byItself = in_array($reason, [CourierShiftEndReason::STALE, CourierShiftEndReason::MAX], true);
            $this->refuseOnTheWay($current, $byItself);
            if ($reason === CourierShiftEndReason::MANUAL) {
                $this->refuseWithCash($current);
            }

            $this->handBackWaiting((int) $current->courier_id, (int) $current->store_id, $byItself);

            $locked = CourierShift::query()->whereKey($current->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->isOpen()) {
                // A pickup that committed meanwhile rolls the whole end back
                $this->refuseOnTheWay($locked, $byItself);
                $this->close($locked, $reason, offersOnly: $byItself);
            }

            return $locked;
        });
    }

    /**
     * The shift is past its most hours and something accepted is not finished: nothing is taken from the courier, but no offer
     * reaches them any more, what they had not accepted goes back, and settle() ends the shift with the last of the orders. The staff
     * hear of it, once: they may give the orders to somebody else. Another phone or a new session makes the shift no younger.
     */
    public function overHours(CourierShift $shift): void
    {
        if ($shift->over_hours_at !== null) {
            return;
        }
        $marked = DB::transaction(function () use ($shift) {
            $this->handBackWaiting((int) $shift->courier_id, (int) $shift->store_id, offersOnly: true);
            $locked = CourierShift::query()->whereKey($shift->getKey())->lockForUpdate()->first();
            // Settled, ended, marked or signed out a moment ago: the next sweep looks again
            if ($locked === null || !$locked->isOpen() || $locked->needs_reassign || $locked->over_hours_at !== null || !$this->hasTaken($locked)) {
                return null;
            }
            $locked->update(['over_hours_at' => now()]);
            DB::afterCommit(fn () => rescue(fn () => $this->passOnIfGone((int) $locked->courier_id, (int) $locked->store_id)));

            return $locked;
        });
        if ($marked !== null) {
            $this->notifier()?->shiftOverHours($marked);
        }
    }

    /**
     * K2, `end_shift_with_cash: block`: the balance, with what the deliveries whose booking failed (`cash_booking = due`) are still to
     * add to it (outstanding() counts them in). Asked without the account's lock: a delivery on the way was refused before this, and what is
     * paid in meanwhile only makes the balance smaller.
     *
     * @throws CourierRefusal
     */
    private function refuseWithCash(CourierShift $shift): void
    {
        $balance = app(CourierCashBook::class)->outstanding((int) $shift->courier_id, (int) $shift->store_id)['balance'] ?? '0.00';
        if (Money::of($balance)->isPositive() && CourierSettings::forStore((int) $shift->store_id)->end_shift_with_cash === EndShiftWithCash::BLOCK) {
            throw CourierRefusal::cashInHand($balance);
        }
    }

    /**
     * The courier was blocked, or no session is left on the phone of their shift: the phone stops sending at once. With
     * nothing on the way the shift ends (signed_out); else it stays open as `needs_reassign`, the staff hand the
     * orders to somebody, and settle() ends it. Either way what was not picked up goes back.
     *
     * $keepAccepted: nobody of the store decided it (the courier signed out, the session ran out or was revoked for a
     * copied token). Only the offers go back: the food of an accepted order may be in the courier's hands already, with
     * `picked_up` unsent on the phone. The shift waits for these orders as it does for those on the way, until the staff
     * give them to somebody, or the courier signs in again and goes on.
     *
     * In a store that has switched the app off (review M2) the orders stay with the courier, as they always did there, and
     * nobody is told: only the shift the app left behind ends, with food on the way as well (nothing else would end it).
     *
     * $deviceId: because of that phone only. Looked at again under the shift's lock: a take-over or a new sign-in that came
     * first keeps the shift, and what was handed back in between stays with the courier.
     */
    public function signOut(CourierShift $shift, ?int $deviceId = null, bool $keepAccepted = false): void
    {
        if (!Features::enabledInRequest(Features::COURIER_APP, (int) $shift->store_id)) {
            $this->keys->forget((int) $shift->id);
            DB::transaction(function () use ($shift, $deviceId) {
                $locked = CourierShift::query()->whereKey($shift->getKey())->lockForUpdate()->first();
                if ($locked !== null && $locked->isOpen() && !$this->wentOn($locked, $deviceId)) {
                    $this->close($locked, CourierShiftEndReason::SIGNED_OUT, quietly: true);
                }
            });

            return;
        }
        $this->keys->forget((int) $shift->id);
        $courier = User::query()->find($shift->courier_id);
        $this->reconcile((int) $shift->courier_id, (int) $shift->store_id);

        try {
            $needsReassign = DB::transaction(function () use ($shift, $deviceId, $keepAccepted) {
                $this->handBackWaiting((int) $shift->courier_id, (int) $shift->store_id, $keepAccepted);

                return $this->signOutLocked($shift, $deviceId, $keepAccepted);
            });
        } catch (ShiftWentOn) {
            // The key dropped above is the other phone's by now
            $this->restoreShiftKey($shift);

            return;
        }

        $notifier = $this->notifier();
        if ($courier !== null) {
            $notifier?->sessionRevoked($courier);
        }
        if ($needsReassign !== null) {
            $notifier?->needsReassign($needsReassign);
        }
    }

    /** signOut() of whatever shift the courier has open, in any store (a blocked account). */
    public function signOutCourier(int $courierId, bool $keepAccepted = false): void
    {
        CourierShift::query()->where('courier_id', $courierId)->open()->get()->each(fn (CourierShift $shift) => $this->signOut($shift, null, $keepAccepted));
    }

    /**
     * The store ends whatever shift the courier has open there (another role): what they had not picked up goes back. With
     * something on the way after all, the shift waits for the staff as that of a signed-out phone does.
     */
    public function endByStaff(int $courierId, int $storeId, User $staff): void
    {
        $shift = $this->open($courierId, $storeId);
        if ($shift === null) {
            return;
        }
        try {
            $this->end($shift, CourierShiftEndReason::FORCED, $staff);
        } catch (CourierRefusal) {
            $this->signOut($shift);
        }
    }

    /** signOut() of the shift that is open on this device, if one is and nobody is signed in there any more. */
    public function signOutDevice(int $deviceId, bool $keepAccepted = false): void
    {
        CourierShift::query()->where('device_id', $deviceId)->open()->signedOut()->get()->each(fn (CourierShift $shift) => $this->signOut($shift, $deviceId, $keepAccepted));
    }

    private function wentOn(CourierShift $locked, ?int $deviceId): bool
    {
        return $deviceId !== null && !CourierShift::query()->whereKey($locked->getKey())->where('device_id', $deviceId)->signedOut()->exists();
    }

    private function restoreShiftKey(CourierShift $shift): void
    {
        $now = CourierShift::query()->find($shift->getKey());
        if ($now?->device_id !== null) {
            $this->keepKey($now, $now->device_id);
        }
    }

    /**
     * The `courier_app` flag of the store goes off: every shift ends (or waits as `needs_reassign` with food on the
     * way) and every key is dropped. The orders stay with their couriers: the Mini App goes on with them as before.
     */
    public function signOutStore(int $storeId): void
    {
        CourierShift::query()->where('store_id', $storeId)->open()->get()->each(fn (CourierShift $shift) => $this->signOutQuietly($shift));
    }

    /**
     * K3: the store's couriers are not tracked any more (`courier_gps` went off): their phones are told 401 at the next batch,
     * and nothing of where they were is left. The shifts go on.
     */
    public function untrackStore(int $storeId): void
    {
        CourierShift::query()->where('store_id', $storeId)->open()->get()->each(fn (CourierShift $shift) => $this->forgetPhone($shift));
    }

    /** A key that outlived its shift (the shared Redis was away when it ended): looked at again, the courier may be back at work. */
    public function dropLeftKey(int $shiftId): void
    {
        $shift = CourierShift::query()->find($shiftId);
        if ($shift !== null && (!$shift->isOpen() || $shift->needs_reassign)) {
            $this->forgetPhone($shift);
        }
    }

    /** The phone of the shift sends no more, and nothing of where it was is left. */
    private function forgetPhone(CourierShift $shift): void
    {
        // The key last: were the store tracked again in between, its phone is told 401 and asks for a new token, never `ended`
        $this->signals->forget($shift);
        $this->keys->forget((int) $shift->id);
    }

    private function signOutQuietly(CourierShift $shift): void
    {
        $this->keys->forget((int) $shift->id);
        DB::transaction(fn () => $this->signOutLocked($shift));
    }

    /**
     * Something of this courier's is no longer on the way, or theirs: a shift that waited for that (`needs_reassign`, or past
     * its hours) ends with the last of them, the accepted ones included. Called inside the order's lock, last.
     */
    public function settle(int $courierId, int $storeId): void
    {
        $shift = $this->lockOpen($courierId, $storeId);
        if ($shift === null || !($shift->needs_reassign || $shift->over_hours_at !== null) || $this->hasTaken($shift)) {
            return;
        }
        if ($shift->needs_reassign) {
            $this->close($shift, CourierShiftEndReason::SIGNED_OUT);
        } else {
            $this->close($shift, CourierShiftEndReason::MAX, offersOnly: true);
        }
    }

    /**
     * settle() once the move has committed: for the moves before the pickup. Several of them may share a transaction (a shift
     * that hands everything back), and none may lock an order after the shift's row.
     */
    public function settleLater(int $courierId, int $storeId): void
    {
        DB::afterCommit(fn () => rescue(fn () => DB::transaction(fn () => $this->settle($courierId, $storeId))));
    }

    /**
     * `needs_reassign` when something is on the way (that shift is answered, once), else ended. $keepAccepted: an accepted
     * order keeps it open as well.
     *
     * @throws ShiftWentOn
     */
    private function signOutLocked(CourierShift $shift, ?int $deviceId = null, bool $keepAccepted = false): ?CourierShift
    {
        $locked = CourierShift::query()->whereKey($shift->getKey())->lockForUpdate()->first();
        if ($locked === null || !$locked->isOpen()) {
            return null;
        }
        if ($this->wentOn($locked, $deviceId)) {
            throw new ShiftWentOn();
        }
        if (!($keepAccepted ? $this->hasTaken($locked) : $this->hasOnTheWay($locked))) {
            $this->close($locked, CourierShiftEndReason::SIGNED_OUT, offersOnly: $keepAccepted);

            return null;
        }
        if ($locked->needs_reassign) {
            // Another end of the same session (the app signs out once it hears 401): the staff know
            return null;
        }
        $locked->update(['needs_reassign' => true]);
        // Again: a request of the phone may have written the key since it was dropped (keepKey())
        DB::afterCommit(fn () => $this->forgetPhone($locked));
        DB::afterCommit(fn () => rescue(fn () => $this->passOnIfGone((int) $locked->courier_id, (int) $locked->store_id, $keepAccepted)));
        event(new CourierShiftChanged($locked));

        return $locked;
    }

    private function close(CourierShift $shift, CourierShiftEndReason $reason, bool $quietly = false, bool $offersOnly = false): void
    {
        $shift->update(['ended_at' => now(), 'end_reason' => $reason, 'needs_reassign' => false]);
        DB::afterCommit(function () use ($shift, $offersOnly) {
            $this->forgetPhone($shift);
            rescue(fn () => $this->passOnIfGone((int) $shift->courier_id, (int) $shift->store_id, $offersOnly));
        });
        event(new CourierShiftChanged($shift));
        if ($reason !== CourierShiftEndReason::MANUAL && !$quietly) {
            $this->notifier()?->shiftEnded($shift);
        }
    }

    /**
     * An offer and the end of a shift that ran at the same moment: neither transaction saw the other. Both call this
     * once they have committed, so the later of the two finds the other one's row: the offer of a courier who is not on
     * shift goes on at once, not when it expires. No lock is held between them (an end locks orders first, the shift last).
     * $offersOnly: one accepted in the meantime stays (signOut(), $keepAccepted), as it does for a shift past its hours.
     */
    public function passOnIfGone(int $courierId, int $storeId, bool $offersOnly = false): void
    {
        if (!Features::enabledInRequest(Features::COURIER_APP, $storeId) || $this->onShift($courierId, $storeId)) {
            return;
        }
        $offersOnly = $offersOnly || $this->open($courierId, $storeId)?->over_hours_at !== null;
        Delivery::query()->where('store_id', $storeId)->where('courier_id', $courierId)->where('state', DeliveryState::OFFERED->value)
            ->orderBy('order_id')->get()
            ->each(fn (Delivery $delivery) => app(DeliveryHandBack::class)->shiftEnded($delivery, $courierId, $offersOnly));
    }

    /**
     * The offers and accepted orders ($offersOnly: the offers) of a courier who stops working, each under its own order's
     * lock, in the order of their orders' ids (two that meet never wait for each other).
     */
    private function handBackWaiting(int $courierId, int $storeId, bool $offersOnly = false): void
    {
        $waiting = Delivery::query()->where('store_id', $storeId)->where('courier_id', $courierId)
            ->whereIn('state', $offersOnly ? [DeliveryState::OFFERED->value] : [DeliveryState::OFFERED->value, DeliveryState::ACCEPTED->value])
            ->orderBy('order_id')->get();

        foreach ($waiting as $delivery) {
            app(DeliveryHandBack::class)->shiftEnded($delivery, $courierId, $offersOnly);
        }
    }

    /**
     * Risk X15: what the courier's orders did while the store had the app switched off. Theirs that have no delivery, or
     * one that says something else, and the deliveries still in their name whose order went to somebody else or is over:
     * each is brought in line under its own order's lock (as any move of the order does before it: the tracker). Before a
     * shift starts work, and before one is refused its end.
     */
    private function reconcile(int $courierId, int $storeId): void
    {
        if (!Features::enabledInRequest(Features::COURIER_APP, $storeId)) {
            return;
        }
        $values = fn (array $cases) => array_map(fn (\BackedEnum $case) => $case->value, $cases);
        $before = $values([DeliveryState::OFFERED, DeliveryState::ACCEPTED]);
        $theirs = Order::query()->where('store_id', $storeId)->where('courier_id', $courierId)
            ->whereIn('status', $values(OrderStatus::withCourier()))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('deliveries')->whereColumn('deliveries.order_id', 'orders.id')
                ->whereColumn('deliveries.courier_id', 'orders.courier_id')
                ->where(fn ($step) => $step->where('orders.status', OrderStatus::COURIER_ASSIGNED->value)->orWhereNotIn('deliveries.state', $before)))
            ->pluck('id');
        $left = Delivery::query()->where('store_id', $storeId)->where('courier_id', $courierId)
            ->whereIn('state', $values(DeliveryState::active()))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('orders')->whereColumn('orders.id', 'deliveries.order_id')
                ->whereColumn('orders.courier_id', 'deliveries.courier_id')->whereIn('orders.status', $values(OrderStatus::withCourier())))
            ->pluck('order_id');

        foreach (Order::query()->whereIn('id', $theirs->merge($left)->unique())->orderBy('id')->get() as $order) {
            $this->orders->locked($order, fn (Order $locked) => app(DeliveryAdoption::class)->adopt($locked));
        }
    }

    private function hasOnTheWay(CourierShift $shift): bool
    {
        return $this->onTheWay($shift)->exists();
    }

    private function hasTaken(CourierShift $shift): bool
    {
        return $this->taken($shift)->exists();
    }

    /**
     * @return Builder<Delivery>
     */
    private function taken(CourierShift $shift): Builder
    {
        return Delivery::query()->where('store_id', $shift->store_id)->where('courier_id', $shift->courier_id)->taken();
    }

    /**
     * @param  bool  $accepted  one that was accepted counts as well
     *
     * @throws CourierRefusal
     */
    private function refuseOnTheWay(CourierShift $shift, bool $accepted = false): void
    {
        $deliveries = ($accepted ? $this->taken($shift) : $this->onTheWay($shift))->with('order:id,short_code')->orderBy('sequence')->orderBy('id')->get();
        if ($deliveries->isNotEmpty()) {
            throw CourierRefusal::activeDeliveries(array_values($deliveries->map(fn (Delivery $delivery) => [
                'uuid' => (string) $delivery->uuid,
                'order_code' => (string) $delivery->order?->short_code,
                'state' => $delivery->state->value,
            ])->all()));
        }
    }

    /**
     * @return Builder<Delivery>
     */
    private function onTheWay(CourierShift $shift): Builder
    {
        return Delivery::query()->where('store_id', $shift->store_id)->where('courier_id', $shift->courier_id)->onTheWay();
    }

    private function notifier(): ?CourierNotifier
    {
        return app()->bound(CourierNotifier::class) ? app(CourierNotifier::class) : null;
    }
}
