<?php

namespace App\Domain\Courier\Http;

/**
 * Phase 7, K1-S0: the frozen answer shapes of the courier app's API (docs/PHASE7_PLAN.md 7.1 to 7.3), for the API
 * description (Scramble reads the PHPDoc type in the #[Response] attribute) and for whoever builds the answers
 * (K1-S1, K1-S2). The same shapes as the fixtures in packages/api-spec/fixtures/courier/ (README.md there):
 * tests/Feature/Courier/ContractSpecTest holds the generated document to them, key for key.
 *
 * Rules of every shape: a field that may be missing is PRESENT and null (no optional keys); money is a decimal string
 * ("85000.00"); a time is ISO 8601 in UTC with microseconds (Carbon's JSON form); ids of people are integers, of
 * deliveries, orders, shifts and issues UUIDs.
 */
final class CourierShapes
{
    private const E = '\App\Domain\Courier\Enums';

    public const PERSON = 'array{id: int, name: string}';

    /** Where the food is picked up: the order's branch. */
    public const PICKUP = 'array{branch_name: string, address: string|null, phone: string|null, lat: float|null, lng: float|null}';

    /** A courier's answers only: null once cancelled, in history and two hours after the delivery ended. */
    public const DROPOFF = 'array{address: string|null, entrance: string|null, floor: string|null, apartment: string|null, note: string|null, lat: float|null, lng: float|null}';

    /** A courier's answers only: null where `dropoff` is null, and while the delivery is an offer (the address is shown, not whose it is). */
    public const CUSTOMER = 'array{first_name: string|null, phone: string|null}';

    public const ITEM = 'array{name: string, quantity: int, note: string|null}';

    /** `method`: the order's payment method (cash, payme, click, ...). `due_at_pickup`: K2 (the cash limit); "0.00" until then. */
    public const PAYMENT = 'array{method: string, paid: bool, cash_to_collect: string, total: string, delivery_fee: string, due_at_pickup: string}';

    /**
     * `far_from_dropoff`: deliveries.arrived_far (the courier confirmed "I am there" from further than the store's
     * arrival_radius_m), or the done point was further than that (dropoff_distance_m). `return_pending`: cancelled with
     * the food still out. `disputed`: delivered offline with a wrong code or with none.
     */
    public const FLAGS = 'array{disputed: bool, far_from_dropoff: bool, handover_pending: bool, return_pending: bool, unpaid_online: bool}';

    public const FAIL = 'array{reason: ' . self::E . '\FailReason, note: string|null, failed_at: string, can_return_at: string}';

    /** `completed_at`: delivered. `ended_at`: delivered or cancelled, whichever ended it. */
    public const TIMES = 'array{assigned_at: string|null, accepted_at: string|null, picked_up_at: string|null, arrived_at: string|null, completed_at: string|null, returned_at: string|null, ended_at: string|null}';

    /**
     * Given to another courier on the way and not confirmed yet (`flags.handover_pending`), else null: the OTHER courier
     * of the hand-over. `role` from: take the food from them (what the new courier and the staff read); to: hand it to
     * them (what the former courier reads, without customer and dropoff, until the new one confirms).
     */
    public const HANDOVER = 'array{role: ' . self::E . '\HandoverRole, name: string, phone: string|null}';

    /**
     * 7.1 Delivery. Never the confirmation code. There is no distance field: the app works it out from the points of
     * `pickup` and `dropoff` (an offer shows both).
     */
    private const DELIVERY_FIELDS = 'uuid: string, order_uuid: string, order_code: string, state: ' . self::E . '\DeliveryState, version: int, sequence: int, '
        . 'offer_expires_at: string|null, pickup: ' . self::PICKUP . ', dropoff: ' . self::DROPOFF . '|null, customer: ' . self::CUSTOMER . '|null, '
        . 'items: list<' . self::ITEM . '>, payment: ' . self::PAYMENT . ', confirmation: ' . self::E . '\ConfirmationMode, code_attempts_left: int|null, '
        . 'earning: string|null, flags: ' . self::FLAGS . ', fail: ' . self::FAIL . '|null, handover: ' . self::HANDOVER . '|null, times: ' . self::TIMES;

    public const DELIVERY = 'array{' . self::DELIVERY_FIELDS . '}';

    /** The staff's view (7.3): the delivery, its courier (null when released) and seconds since the courier's last signal (null until K3). */
    public const STAFF_DELIVERY = 'array{' . self::DELIVERY_FIELDS . ', courier: ' . self::PERSON . '|null, last_contact_s: int|null}';

    /** What a refusal names of a delivery (409 active_deliveries). */
    public const DELIVERY_REF = 'array{uuid: string, order_code: string, state: ' . self::E . '\DeliveryState}';

    /** `this_device`: the shift is open (or was) on the device of the caller's token; false: only a takeover lets this phone work. Always false in the staff's answers. */
    public const SHIFT = 'array{uuid: string, state: ' . self::E . '\CourierShiftState, started_at: string, ended_at: string|null, end_reason: ' . self::E . '\CourierShiftEndReason|null, needs_reassign: bool, this_device: bool}';

    /** K3: the token of POST /courier/locations. null until then, and off shift. */
    public const INGEST = 'array{token: string, expires_at: string, url: string}';

    public const GPS_MODE = 'array{sample_s: int, min_distance_m: int, upload_s: int}';

    /** K3. `idle`: null unless the store tracks couriers without an order (track_idle). */
    public const GPS = 'array{active: ' . self::GPS_MODE . ', idle: ' . self::GPS_MODE . '|null, paused: array{heartbeat_s: int}, max_batch: int, max_age_s: int}';

    /** K2: the courier's cash account. null until then. */
    public const CASH = 'array{balance: string, held: string, limit: string}';

    public const RELEASE = 'array{state: \App\Domain\Pos\Releases\AppReleaseState, latest: string|null, url: string|null}';

    /** What the app needs of the store's settings (7.2 GET /courier/me). */
    public const ME_SETTINGS = 'array{offer_mode: ' . self::E . '\OfferMode, offer_timeout_s: int, decline_enabled: bool, decline_reasons: list<' . self::E . '\DeclineReason>, '
        . 'confirmation: ' . self::E . '\ConfirmationMode, fail_reasons: list<' . self::E . '\FailReason>, fail_wait_s: int, fail_return_after_s: int, arrival_radius_m: int, '
        . 'max_active: int, tracking_required: bool, end_shift_with_cash: ' . self::E . '\EndShiftWithCash, pay_mode: ' . self::E . '\CourierPayMode}';

    public const ME = 'array{courier: array{id: int, name: string, phone: string|null, store: ' . self::PERSON . ', branch: ' . self::PERSON . '|null, permissions: list<string>}, '
        . 'shift: ' . self::SHIFT . '|null, ingest: ' . self::INGEST . '|null, settings: ' . self::ME_SETTINGS . ', gps: ' . self::GPS . '|null, cash: ' . self::CASH . '|null, '
        . 'release: ' . self::RELEASE . ', server_time: string, rev: string}';

    public const SHIFT_START = 'array{shift: ' . self::SHIFT . ', ingest: ' . self::INGEST . '|null, gps: ' . self::GPS . '|null}';

    public const SHIFT_END = 'array{shift: ' . self::SHIFT . '}';

    /** `rev`: null in history. `next_cursor`: null in the active list and on the last page. */
    public const DELIVERIES = 'array{deliveries: list<' . self::DELIVERY . '>, rev: string|null, next_cursor: string|null}';

    public const ACCEPTED = 'array{state: ' . self::E . '\DeliveryState, version: int}';

    /** What every write on /dispatch/deliveries/{uuid} answers: nothing of the customer (the Idempotency-Key keeps the answer for a day). */
    public const DISPATCH_RESULT = 'array{uuid: string, state: ' . self::E . '\DeliveryState, version: int}';

    /** `reason` and `data` only when rejected; `delivery`: the delivery as it is now while it is still the courier's, else null. */
    public const SYNC_RESULT = 'array{op_id: string, status: ' . self::E . '\CourierSyncStatus, reason: ' . self::E . '\CourierSyncRejectReason|null, '
        . 'data: array{due?: string, attempts_left?: int, wait_s?: int}|null, delivery: ' . self::DELIVERY . '|null}';

    public const SYNC = 'array{results: list<' . self::SYNC_RESULT . '>, rev: string, server_time: string}';

    /** 7.3 GET /dispatch/couriers/live. `position`, `last_seen_s`: K3 (null until then). */
    public const LIVE_COURIER = 'array{courier: ' . self::PERSON . ', on_shift: bool, online: bool, needs_reassign: bool, active_deliveries: int, last_seen_s: int|null, '
        . 'position: array{lat: float, lng: float, age_s: int}|null}';

    public const STAFF_DELIVERIES = 'array{deliveries: list<' . self::STAFF_DELIVERY . '>, next_cursor: string|null}';

    public const ISSUE = 'array{uuid: string, type: ' . self::E . '\CourierOpType, reason: ' . self::E . '\CourierIssueReason, created_at: string, courier: ' . self::PERSON . ', '
        . 'delivery_uuid: string|null, order_uuid: string|null, order_code: string|null, decisions: list<' . self::E . '\CourierIssueDecision>, resolved_at: string|null, '
        . 'decision: ' . self::E . '\CourierIssueDecision|null, resolved_by: ' . self::PERSON . '|null, note: string|null}';

    public const ISSUES = 'array{issues: list<' . self::ISSUE . '>, next_cursor: string|null}';

    /** The whole of courier_settings a store may change (GET and PUT /dispatch/settings). */
    public const SETTINGS = 'array{offer_mode: ' . self::E . '\OfferMode, offer_timeout_s: int, decline_enabled: bool, confirmation: ' . self::E . '\ConfirmationMode, '
        . 'pickup_requires_ready: bool, max_active: int, fail_wait_s: int, fail_return_after_s: int, arrival_radius_m: int, tracking_required: bool, track_idle: bool, '
        . 'end_shift_with_cash: ' . self::E . '\EndShiftWithCash, pay_mode: ' . self::E . '\CourierPayMode, pay_amount: string, cash_limit: string}';

    // --- refusals: `data.reason` names each (the fixtures hold one of every reason)

    public const ERROR = 'array{success: false, message: string, data: array{reason: string}}';

    public const ERROR_DELIVERIES = 'array{success: false, message: string, data: array{reason: string, deliveries?: list<' . self::DELIVERY_REF . '>, balance?: string}}';

    /** `takeover: true` where a takeover helps (shift_on_other_device, device_mismatch). */
    public const ERROR_TAKEOVER = 'array{success: false, message: string, data: array{reason: string, takeover?: bool}}';

    /** 409 of a write on /dispatch/deliveries/{uuid}: `version` and `state` with version_conflict, `due` and `assign_first` with cash_limit. */
    public const ERROR_DISPATCH = 'array{success: false, message: string, data: array{reason: string, version?: int, state?: ' . self::E . '\DeliveryState, due?: string, assign_first?: bool}}';

    public const ERROR_DECISIONS = 'array{success: false, message: string, data: array{reason: string, decisions?: list<' . self::E . '\CourierIssueDecision>}}';

    public const ERROR_OUTDATED = 'array{success: false, message: string, data: array{reason: string, current: string|null, minimum: string, url: string|null, courier: array{id: int, store_id: int}}}';

    /** Every K1 route until K1-S1 / K1-S2 build it: `data.reason` is not_implemented. */
    public const NOT_IMPLEMENTED = self::ERROR;
}
