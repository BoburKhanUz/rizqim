<?php

namespace App\Domain\Courier\Contracts;

use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Models\User;

/**
 * Phase 7, wave K1 (docs/PHASE7_PLAN.md 7.4, section 4 "Xabarlar"; K1-S2 implements and binds it in
 * CourierServiceProvider): what a courier and the staff are TOLD about a delivery: the push to the courier app
 * (`data.type` courier_tasks, `data.event` a CourierPushEvent, with its Android channel and TTL), the courier's
 * Telegram card and the staff's Telegram notices.
 *
 * Callers: whoever made the move (the DeliveryTracker and the handlers of K1-S1, the dispatcher and the jobs of
 * K1-S2), once per real move, for a store with the `courier_app` flag only. The live hints (Reverb:
 * App\Domain\Courier\Events) are NOT sent here: the mover dispatches those itself.
 *
 * Every method returns at once and never throws: it queues after the surrounding transaction commits (a rolled-back
 * move tells nobody) and a failed send is reported, never raised. No text names the customer, their phone or address:
 * only the order code and the branch. Fixtures of the push data: packages/api-spec/fixtures/courier/push.*.json.
 */
interface CourierNotifier
{
    /** `offer`: a delivery is offered to its courier. $reminder: the second push at half of the offer's time. */
    public function offered(Delivery $delivery, bool $reminder = false): void;

    /** `assigned`: the delivery is the courier's without an offer (assign mode, or the courier is off shift). */
    public function assigned(Delivery $delivery): void;

    /** `released`: the delivery was taken from $from before the pickup (staff, expiry, shift end). */
    public function released(Delivery $delivery, User $from): void;

    /** `canceled`, or `return_food` when the food is with the courier ($delivery->return_pending). */
    public function canceled(Delivery $delivery): void;

    /**
     * `reassigned` to $from, the courier the delivery was taken from on the way; the new courier gets offered() or
     * assigned() from the mover. The customer is told who carries the order now (name and phone of the new courier).
     */
    public function reassigned(Delivery $delivery, User $from): void;

    /** `shift_ended`: the courier's shift was ended by somebody else or by the system (never for their own tap). */
    public function shiftEnded(CourierShift $shift): void;

    /** `session_revoked`: the courier was blocked, removed or their device revoked: the app signs out, the journal stays. */
    public function sessionRevoked(User $courier): void;

    /** K3 `location_lost`: the courier's phone went silent during a shift (config courier.gps.lost): open the app. */
    public function locationLost(CourierShift $shift): void;

    /** K3, to the staff: silent for longer (`lost.staff_after_s`) with a delivery on the way (call them) or accepted (it can be given to somebody else). Once per silence. */
    public function courierSilent(CourierShift $shift): void;

    /** To the staff: a delivery failed at the door and waits for their decision (retry or cancel). */
    public function deliveryFailed(Delivery $delivery): void;

    /** To the staff: a new sync issue (GET /dispatch/issues). */
    public function syncIssue(CourierSyncIssue $issue): void;

    /** To the staff: a courier went away (blocked, signed out) with deliveries on the way: hand them to somebody. */
    public function needsReassign(CourierShift $shift): void;

    /** To the staff, once per shift: it is past its most hours with an order not finished. No new offer reaches the courier, and it ends with the last order. */
    public function shiftOverHours(CourierShift $shift): void;

    /** To the staff: nobody took the order (a courier chosen by hand declined it or did not answer, it was declined or expired config courier.offers.max_per_order times, or nobody is left). */
    public function offersExhausted(Delivery $delivery): void;
}
