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

    /** `method`: the order's payment method (cash, payme, click, ...). `due_at_pickup`: K2 (the cash limit): what the courier pays in before the pickup as things stand, "0.00" when nothing. */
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
     * `pickup` and `dropoff` (an offer shows both). `food_lost_at`: the food was written off as lost (`times.returned_at` is there for a return and
     * for a loss). `food_lost_charged`: its sum, where it is on the reading courier's own cash account; null in the staff's answers.
     */
    private const DELIVERY_FIELDS = 'uuid: string, order_uuid: string, order_code: string, state: ' . self::E . '\DeliveryState, version: int, sequence: int, '
        . 'offer_expires_at: string|null, pickup: ' . self::PICKUP . ', dropoff: ' . self::DROPOFF . '|null, customer: ' . self::CUSTOMER . '|null, '
        . 'items: list<' . self::ITEM . '>, payment: ' . self::PAYMENT . ', confirmation: ' . self::E . '\ConfirmationMode, code_attempts_left: int|null, '
        . 'earning: string|null, flags: ' . self::FLAGS . ', fail: ' . self::FAIL . '|null, handover: ' . self::HANDOVER . '|null, times: ' . self::TIMES . ', food_lost_at: string|null, food_lost_charged: string|null';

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

    /**
     * K3. `idle`: null unless the store tracks couriers without an order (track_idle). `paused`: standing still: a saving fix
     * every `sample_s`; with an order the batch leaves as often, without one every `heartbeat_s`.
     */
    public const GPS = 'array{active: ' . self::GPS_MODE . ', idle: ' . self::GPS_MODE . '|null, paused: array{sample_s: int, heartbeat_s: int}, max_batch: int, max_age_s: int}';

    /**
     * K2: the courier's cash account; null while the server keeps none. `balance`: what the courier owes the store (below
     * zero: the store owes them). `held`: the cash worth of the food they carry. `limit`: balance + held may not pass it.
     */
    public const CASH = 'array{balance: string, held: string, limit: string}';

    /** K2: one line of the account. `amount`: above zero the courier owes more. `balance_after`: the balance it left. `order_uuid`: the order of `order_code`, as non-cash and charge take it. Newest first. */
    public const CASH_ENTRY = 'array{uuid: string, type: ' . self::E . '\CashEntryType, amount: string, balance_after: string, order_code: string|null, order_uuid: string|null, note: string|null, created_at: string}';

    /** `max_payout`: what the store may give back now. */
    public const COURIER_CASH = 'array{balance: string, held: string, limit: string, max_payout: string, entries: list<' . self::CASH_ENTRY . '>, next_cursor: string|null}';

    /** `days`: the days with a delivery only, oldest first, in the store's time zone. */
    public const EARNINGS = 'array{total: string, deliveries: int, cash_collected: string, days: list<array{date: string, deliveries: int, amount: string}>}';

    /** One press of "paid": `paid_at` names it when it is undone. `from`, `to`: the days it paid. `paid_by`: null when nobody knows the person any more. */
    private const EARNINGS_MARK = 'array{paid_at: string, paid_by: string|null, amount: string, deliveries: int, from: string, to: string}';

    /** One courier's earnings of the chosen days as the store reads them; `unpaid_all`: of any day. `without_pay`: of `deliveries`, those that brought no pay; `app_off`: delivered besides them while the store had no courier app, where none is written. `payments`: the marks that paid any of these days, each whole, the newest first. */
    private const EARNER = 'array{courier: array{id: int, name: string, active: bool}, deliveries: int, total: string, in_cash_account: string, paid: string, unpaid: string, unpaid_all: string, without_pay: int, app_off: int, payments: list<' . self::EARNINGS_MARK . '>}';

    /** `pay_mode`: what a delivery pays now */
    public const STORE_EARNINGS = 'array{from: string, to: string, pay_mode: \App\Domain\Courier\Enums\CourierPayMode, couriers: list<' . self::EARNER . '>}';

    public const EARNINGS_PAID = 'array{paid: string}';

    public const EARNINGS_UNPAID = 'array{unpaid: string}';

    /** `due`: what the courier still pays in for this order before the pickup. */
    public const CASH_DUE_ORDER = 'array{order_code: string, delivery_uuid: string, due: string}';

    /** `active`: false: blocked, or no longer of the store, and something is still open with them. */
    public const CASH_PERSON = 'array{id: int, name: string, active: bool}';

    private const CASH_ACCOUNT_FIELDS = 'courier: ' . self::CASH_PERSON . ', balance: string, held: string, limit: string, limit_own: bool, '
        . 'max_receivable: string, max_payout: string, due_orders: list<' . self::CASH_DUE_ORDER . '>';

    /** A courier's account as the staff see it. `limit_own`: the courier's own limit, else the store's. */
    public const CASH_ACCOUNT = 'array{' . self::CASH_ACCOUNT_FIELDS . ', last_received_at: string|null}';

    /** The same at the till. */
    public const TILL_CASH_ACCOUNT = 'array{' . self::CASH_ACCOUNT_FIELDS . '}';

    public const CASH_ENTRIES = 'array{entries: list<' . self::CASH_ENTRY . '>, next_cursor: string|null}';

    public const CASH_LIMIT = 'array{limit: string}';

    public const CASH_RECEIVED = 'array{handover_uuid: string, balance: string, held: string}';

    public const CASH_PAID_OUT = 'array{handover_uuid: string, balance: string}';

    public const CASH_BALANCE = 'array{balance: string}';

    /** `cash_movement_uuid`: the movement in the drawer of the shift. */
    public const TILL_CASH_RECEIVED = 'array{handover_uuid: string, cash_movement_uuid: string, balance: string, held: string}';

    public const TILL_CASH_PAID_OUT = 'array{handover_uuid: string, cash_movement_uuid: string, balance: string}';

    /**
     * The couriers' block of a shift's report. `received`, `paid_out`: through this shift's drawer. `prepaid_undelivered`: paid in
     * already for food that is not delivered yet. `outstanding`: who still owes the store (above zero) or is owed (below).
     */
    public const SHIFT_COURIER_CASH = 'array{received: string, paid_out: string, prepaid_undelivered: string, outstanding: list<array{courier: ' . self::PERSON . ', balance: string}>}';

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

    /** 7.3 GET /dispatch/couriers/live. `position`, `last_seen_s`: K3 (null until then, and for a courier who is not tracked). `mock_location` (K3): there, and true, only while the phone sends points of a mock provider (`position` is null then). `over_hours`: there only for an open shift past its most hours, that number: no offer comes to it, and it ends with the orders in hand. `cash_balance` (K2): there only for a holder of courier_cash.manage. */
    public const LIVE_COURIER = 'array{courier: ' . self::PERSON . ', on_shift: bool, online: bool, needs_reassign: bool, active_deliveries: int, last_seen_s: int|null, '
        . 'position: array{lat: float, lng: float, age_s: int}|null, mock_location?: bool, over_hours?: int, cash_balance?: string}';

    /** K3: POST /courier/locations. `shift`: `ended` means the same as a 401: stop. */
    public const LOCATIONS = 'array{accepted: int, upload_s: int, sample_s: int, rev: string|null, shift: ' . self::E . '\IngestShift}';

    /**
     * K3: GET /orders/{uuid}/tracking. `courier`: null until the food has left and after the end. `position.visible_s`: the page
     * hides the point by itself when its age is above it (it follows the pace the courier's phone was told).
     */
    public const TRACKING = 'array{state: ' . self::E . '\TrackingState, courier: array{first_name: string}|null, position: array{lat: float, lng: float, age_s: int, visible_s: int}|null, '
        . 'pickup: array{lat: float, lng: float}|null, eta_minutes: int|null, next_poll_s: int}';

    public const STAFF_DELIVERIES = 'array{deliveries: list<' . self::STAFF_DELIVERY . '>, next_cursor: string|null}';

    public const ISSUE = 'array{uuid: string, type: ' . self::E . '\CourierOpType, reason: ' . self::E . '\CourierIssueReason, created_at: string, courier: ' . self::PERSON . ', '
        . 'delivery_uuid: string|null, order_uuid: string|null, order_code: string|null, decisions: list<' . self::E . '\CourierIssueDecision>, resolved_at: string|null, '
        . 'decision: ' . self::E . '\CourierIssueDecision|null, resolved_by: ' . self::PERSON . '|null, note: string|null}';

    public const ISSUES = 'array{issues: list<' . self::ISSUE . '>, next_cursor: string|null}';

    /**
     * The whole of courier_settings a store may change (GET and PUT /dispatch/settings). `courier_gps` (K3): there, and true,
     * only while the couriers of the store are tracked: `tracking_required` and `track_idle` mean something then. Read only.
     */
    public const SETTINGS = 'array{offer_mode: ' . self::E . '\OfferMode, offer_timeout_s: int, decline_enabled: bool, confirmation: ' . self::E . '\ConfirmationMode, '
        . 'pickup_requires_ready: bool, max_active: int, fail_wait_s: int, fail_return_after_s: int, arrival_radius_m: int, tracking_required: bool, track_idle: bool, '
        . 'end_shift_with_cash: ' . self::E . '\EndShiftWithCash, pay_mode: ' . self::E . '\CourierPayMode, pay_amount: string, cash_limit: string, courier_gps?: true}';

    // --- refusals: `data.reason` names each (the fixtures hold one of every reason)

    public const ERROR = 'array{success: false, message: string, data: array{reason: string}}';

    public const ERROR_DELIVERIES = 'array{success: false, message: string, data: array{reason: string, deliveries?: list<' . self::DELIVERY_REF . '>, balance?: string}}';

    /** `takeover: true` where a takeover helps (shift_on_other_device, device_mismatch). */
    public const ERROR_TAKEOVER = 'array{success: false, message: string, data: array{reason: string, takeover?: bool}}';

    /** 409 of a write on /dispatch/deliveries/{uuid}: `version` and `state` with version_conflict, `due`, `assign_first` and `courier_id` with cash_limit. */
    public const ERROR_DISPATCH = 'array{success: false, message: string, data: array{reason: string, version?: int, state?: ' . self::E . '\DeliveryState, due?: string, assign_first?: bool, delivery_uuid?: string, courier_id?: int}}';

    public const ERROR_DECISIONS = 'array{success: false, message: string, data: array{reason: string, decisions?: list<' . self::E . '\CourierIssueDecision>}}';

    public const ERROR_OUTDATED = 'array{success: false, message: string, data: array{reason: string, current: string|null, minimum: string, url: string|null, courier: array{id: int, store_id: int}}}';

    /** `expected_cash`: what the drawer holds (not_enough_cash). */
    public const ERROR_TILL_CASH = 'array{success: false, message: string, data: array{reason: string, expected_cash?: string}}';

    /** Every route of a wave until K1-S1 / K1-S2 build it: `data.reason` is not_implemented. */
    public const NOT_IMPLEMENTED = self::ERROR;
}
