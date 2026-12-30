<?php

namespace App\Domain\Fleet;

use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Fleet\Enums\FleetCourierState;
use App\Domain\Fleet\Models\FleetShift;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\User;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Auth\TokenService;
use App\Support\Tenancy\TenantRls;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The shift of a RIZQIM courier: the one writer of `fleet_shifts` (the counterpart of CourierShifts, which is a store's).
 *
 * Locks: the phone (a start only), or an order's rows first; then the shift, then the courier's own row (FleetCouriers::mayWork).
 * An end and an offer, an acceptance or a pickup meet on the shift's row (heldOpen()): the end sees them, or they find no shift.
 *
 * Its statements run as the login role (TenantRls::asApp): the table is the platform's. Each names one courier.
 */
class FleetShifts
{
    /** An offer may land between the letting go and the lock of the shift: so often is it let go again */
    private const END_TRIES = 3;

    public function __construct(private readonly FleetCouriers $couriers) {}

    public function open(int $courierId): ?FleetShift
    {
        return TenantRls::asApp(fn () => FleetShift::query()->where('courier_id', $courierId)->open()->first());
    }

    /** Their newest shift, open or ended. */
    public function last(int $courierId): ?FleetShift
    {
        return TenantRls::asApp(fn () => FleetShift::query()->where('courier_id', $courierId)->orderByDesc('id')->first());
    }

    /** Whether they are on shift, held so to the end of the caller's transaction (inside the order's lock). */
    public function heldOpen(int $courierId): bool
    {
        return TenantRls::asApp(fn () => FleetShift::query()->where('courier_id', $courierId)->open()->sharedLock()->first(['id'])) !== null;
    }

    /** heldOpen(), and within the hours of a shift: they may be offered an order. */
    public function takesOffers(int $courierId): bool
    {
        return TenantRls::asApp(fn () => FleetShift::query()->where('courier_id', $courierId)->open()
            ->where('started_at', '>', now()->subHours((int) config('fleet.shift.max_hours')))->sharedLock()->first(['id'])) !== null;
    }

    /**
     * Opens the shift on $device, or answers the one that is open there. On another phone: refused, or moved here with
     * $takeover. Refused while the same person's shift at a store is open.
     *
     * @throws CourierRefusal
     * @throws AuthenticationException
     */
    public function start(User $courier, Device $device, bool $takeover = false): FleetShift
    {
        $courierId = (int) $courier->id;

        // The whole transaction as the login role: of a store it reads one yes or no, whether this person is on shift there
        return TenantRls::asApp(fn () => DB::transaction(function () use ($courier, $courierId, $device, $takeover) {
            $phone = StaffPhoneLoginService::loginPhone($courier) ?? throw new AuthenticationException('Unauthenticated.', ['sanctum']);
            FleetCouriers::lockPhone($phone);
            $open = FleetShift::query()->where('courier_id', $courierId)->open()->lockForUpdate()->first();
            $this->refuseIfGone($courierId);
            if ($open === null) {
                if ($this->worksAtAStore($phone)) {
                    throw FleetRefusal::storeShiftOpen();
                }
                try {
                    // A savepoint: a violation must leave the transaction usable
                    return DB::transaction(fn () => FleetShift::query()->create([
                        'courier_id' => $courierId,
                        'device_id' => $device->id,
                        'started_at' => now(),
                        'seen_at' => now(),
                    ]))->refresh();
                } catch (UniqueConstraintViolationException) {
                    // fleet_shifts_open_unique: a parallel start under another phone number of the same account
                    $open = FleetShift::query()->where('courier_id', $courierId)->open()->lockForUpdate()->firstOrFail();
                }
            }
            if ((int) $open->device_id !== (int) $device->id) {
                if (!$takeover) {
                    throw CourierRefusal::shiftOnOtherDevice();
                }
                $open->update(['device_id' => $device->id, 'seen_at' => now()]);
            }

            return $open;
        }));
    }

    /**
     * Whether a RIZQIM shift of the person with this login phone is open: for a store's shift that is about to start
     * (CourierShifts::start, after FleetCouriers::lockPhone). A yes or no of the caller's own other account.
     */
    public function openUnderPhone(string $phone): bool
    {
        return TenantRls::asApp(fn () => FleetShift::query()->open()
            ->whereIn('courier_id', User::query()->select('id')->where('phone', $phone)->whereNotNull('phone_verified_at')->where('role', UserRole::FLEET_COURIER->value))
            ->exists());
    }

    /**
     * Ends the shift: what was not picked up goes back to the stores first, then the shift. An ended one is answered as it is.
     *
     * @throws CourierRefusal 409 `active_deliveries`: something is on the way (nothing was changed)
     */
    public function end(User $courier, CourierShiftEndReason $reason = CourierShiftEndReason::MANUAL): FleetShift
    {
        $courierId = (int) $courier->id;
        $shift = $this->open($courierId) ?? $this->last($courierId) ?? throw CourierRefusal::noShift();
        if (!$shift->isOpen()) {
            return $shift;
        }
        for ($try = 1; ; $try++) {
            $this->refuseOnTheWay($courierId);
            app(FleetAssignments::class)->letGo($courierId);
            $ended = $this->close($shift, $reason);
            if ($ended !== null) {
                if ($this->couriers->state($courierId) === FleetCourierState::BLOCKED) {
                    // The session that a block left (FleetCouriers::block) goes with the shift: sweep() looks at open ones alone
                    app(TokenService::class)->revokeAllForUser($courier);
                }

                return $ended;
            }
            if ($try === self::END_TRIES) {
                $this->refuseOnTheWay($courierId);
                throw CourierRefusal::activeDeliveries([]);
            }
        }
    }

    /**
     * Every session of the courier ended, or they were blocked; $deviceId: the session on that phone alone (nothing happens
     * while another one lives there). What was not picked up goes back to its store; the shift ends, or, with food on the way,
     * with the last of it (sweep()).
     */
    public function signOut(int $courierId, ?int $deviceId = null): void
    {
        $shift = $this->open($courierId);
        if ($deviceId !== null && ($shift === null || $shift->device_id !== $deviceId || !$this->signedOut($shift))) {
            return;
        }
        // Without a shift too: a block that met an acceptance
        app(FleetAssignments::class)->letGo($courierId);
        if ($shift !== null) {
            $this->close($shift, CourierShiftEndReason::SIGNED_OUT);
        }
    }

    /** The phone was heard from: a minute exact, so that a list asked every few seconds writes nothing. */
    public function heard(int $courierId): void
    {
        TenantRls::asApp(fn () => FleetShift::query()->where('courier_id', $courierId)->open()
            ->where(fn (Builder $news) => $news->where('seen_at', '<', now()->subMinute())->orWhere('missed_offers', '>', 0))->update(['seen_at' => now(), 'missed_offers' => 0]));
    }

    /** An offer ran out unanswered: after `missed_max` in a row they are asked nothing until their app is heard from. */
    public function missed(int $courierId): void
    {
        TenantRls::asApp(fn () => FleetShift::query()->where('courier_id', $courierId)->open()->increment('missed_offers'));
    }

    /**
     * The courier of the zone to be asked first: approved, on shift and within its hours, with no order in hand, the one who has
     * waited longest (since the shift began, or since the last order they had accepted was over, or taken from
     * them). A question, not a promise: offer()
     * asks again under its locks.
     *
     * @param  list<int>  $except
     */
    public function longestWaiting(int $zoneId, array $except): ?int
    {
        $over = Models\FleetAssignment::query()->selectRaw('max(ended_at)')->whereColumn('fleet_assignments.courier_id', 'fleet_shifts.courier_id')
            ->whereNotNull('accepted_at');

        $courierId = TenantRls::asApp(fn () => FleetShift::query()->open()->select('fleet_shifts.courier_id')
            ->where('started_at', '>', now()->subHours((int) config('fleet.shift.max_hours')))
            ->where('missed_offers', '<', (int) config('fleet.search.missed_max'))
            ->whereIn('fleet_shifts.courier_id', Models\FleetCourier::query()->select('courier_id')->where('zone_id', $zoneId)->where('state', FleetCourierState::APPROVED->value))
            ->whereNotIn('fleet_shifts.courier_id', $except)
            ->whereNotExists(Models\FleetAssignment::query()->selectRaw('1')->whereColumn('fleet_assignments.courier_id', 'fleet_shifts.courier_id')->live()->toBase())
            ->orderByRaw("greatest(started_at, coalesce(({$over->toRawSql()}), started_at))")->orderBy('fleet_shifts.id')
            ->value('courier_id'));

        return $courierId !== null ? (int) $courierId : null;
    }

    /**
     * Shifts nobody ends: past their hours, of a phone nobody is signed in on (a session that ran out), of a blocked courier, and
     * every one while RIZQIM's couriers are switched off. One with an order waits for it; what its courier may not carry any more
     * goes back.
     *
     * @return int the shifts that ended
     */
    public function sweep(): int
    {
        $ended = 0;
        $late = now()->subHours((int) config('fleet.shift.max_hours'));
        foreach (FleetShift::query()->open()->orderBy('id')->lazyById(200) as $shift) {
            $ended += rescue(function () use ($shift, $late) {
                $approved = $this->couriers->state($shift->courier_id) === FleetCourierState::APPROVED;
                if (!$approved || !Fleet::enabled() || $this->signedOut($shift)) {
                    // What cannot be given back now is tried again by the next sweep; no session lasts longer for it
                    rescue(fn () => app(FleetAssignments::class)->letGo($shift->courier_id));
                    $signedOut = $this->signedOut($shift);
                    if (!$approved && !$signedOut && Fleet::mayFinish($shift->courier_id)) {
                        return false;
                    }
                    $closed = $this->close($shift, CourierShiftEndReason::SIGNED_OUT) !== null;
                    if (!$approved && ($closed || !$signedOut)) {
                        // A session that a block left (FleetCouriers::block): the food is off their hands, or no word of it came
                        app(TokenService::class)->revokeAllForUser(User::query()->findOrFail($shift->courier_id));
                    }

                    return $closed;
                }

                return $shift->started_at->lte($late) && $this->close($shift, CourierShiftEndReason::MAX) !== null;
            }, false) ? 1 : 0;
        }

        return $ended;
    }

    /** Null: they are busy with an order, the shift goes on. */
    private function close(FleetShift $shift, CourierShiftEndReason $reason): ?FleetShift
    {
        return TenantRls::asApp(fn () => DB::transaction(function () use ($shift, $reason) {
            $locked = FleetShift::query()->whereKey($shift->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->isOpen()) {
                if (Models\FleetAssignment::query()->where('courier_id', $locked->courier_id)->live()->exists()) {
                    return null;
                }
                $locked->update(['ended_at' => now(), 'end_reason' => $reason]);
            }

            return $locked;
        }));
    }

    private function signedOut(FleetShift $shift): bool
    {
        $device = $shift->device_id !== null ? Device::query()->find($shift->device_id) : null;

        return $device === null || $device->isRevoked() || !TokenService::hasLiveSession($device);
    }

    /**
     * @throws CourierRefusal
     */
    private function refuseOnTheWay(int $courierId): void
    {
        $carried = app(FleetAssignments::class)->carried($courierId);
        if ($carried !== []) {
            throw CourierRefusal::activeDeliveries($carried);
        }
    }

    /** The gate let the request in before the block: refused now as the gate would. */
    private function refuseIfGone(int $courierId): void
    {
        if (!$this->couriers->mayWork($courierId)) {
            throw $this->couriers->state($courierId) === FleetCourierState::NEW ? FleetRefusal::notApproved() : new AuthenticationException('Unauthenticated.', ['sanctum']);
        }
    }

    /** Raw: a store's shifts are shut to everything of theirs (TenantContext::closed()), and of this one only "is it open" is read. */
    private function worksAtAStore(string $phone): bool
    {
        return DB::table('courier_shifts')->whereNull('ended_at')
            ->whereIn('courier_id', User::query()->select('id')->where('phone', $phone)->whereNotNull('phone_verified_at')->whereNotNull('store_id'))
            ->exists();
    }
}
