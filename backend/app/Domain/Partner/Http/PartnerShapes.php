<?php

namespace App\Domain\Partner\Http;

/**
 * Phase 8, H0-S0 and H1-S0: the frozen answer shapes of the partner app's API (docs/PHASE8_PLAN.md 6.2), for the API description
 * (Scramble reads the PHPDoc type in the #[Response] attribute) and for H0-S1, which builds the answers. The same
 * shapes as the fixtures in packages/api-spec/fixtures/partner/ (README.md there):
 * tests/Feature/Partner/ContractSpecTest holds the generated document to them, key for key.
 *
 * Rules of every shape: a field that may be missing is PRESENT and null (no optional keys); a time is ISO 8601 in UTC
 * with milliseconds (PartnerTime); the id of an alert is an integer, of an order and a device a UUID. Nothing of the
 * customer.
 */
final class PartnerShapes
{
    private const E = '\App\Domain\Partner\Enums';

    public const PERSON = 'array{id: int, name: string}';

    /** An open alert (GET /staff/alerts). `phone_ring_at`: when the phones start (later than `started_at` when the till goes first); `type`: the order's type; `tier`: the last step of the escalation done; `ring`: the caller's open app sounds for it (from `phone_ring_at` on), AlertSound. */
    public const ALERT = 'array{id: int, order_uuid: string, short_code: string, store_id: int, branch_id: int|null, kind: ' . self::E . '\OrderAlertKind, state: ' . self::E . '\OrderAlertState, '
        . 'started_at: string, phone_ring_at: string, ring_until: string, tier: int, ring: bool, type: \App\Enums\OrderType, paid: bool, version: int}';

    /** `server_time`: an open app counts to `phone_ring_at` by it, not by its own clock. */
    public const ALERTS = 'array{alerts: list<' . self::ALERT . '>, server_time: string}';

    /** Who answered, when and how. `acked_by` null with `acked_at`: the system; all four null: nobody (`void`). */
    public const ACK = 'array{id: int, order_uuid: string, state: ' . self::E . '\OrderAlertState, acked_at: string|null, acked_by: ' . self::PERSON . '|null, ack_via: ' . self::E . '\OrderAlertAckVia|null, '
        . 'ack_reason: ' . self::E . '\OrderAlertAckReason|null, version: int}';

    /** `devices`: how many of the caller's phones will ring; 0: none has a push token. */
    public const TEST = 'array{send_at: string, devices: int}';

    public const READY = 'array{alert_ready_at: string}';

    public const SERVER_TIME = 'array{server_time: string}';

    public const SUBSCRIPTION = 'array{branch_id: int|null, mode: ' . self::E . '\OrderAlertMode|null}';

    public const SUBSCRIPTIONS = 'array{subscriptions: list<' . self::SUBSCRIPTION . '>, away_until: string|null}';

    public const AWAY = 'array{away_until: string|null}';

    /**
     * H1, GET /staff/app/bootstrap. `user.branch_id` null: every branch. `alert.ready`: of the phone this sign-in is on;
     * `branches[].alert_ready`: of the store's own phones a new order there rings on (AlertAudience::isReady). `app`: null where no release says anything.
     */
    public const BOOTSTRAP = 'array{user: array{id: int, name: string, role: \App\Enums\UserRole, branch_id: int|null}, store: array{id: int, name: string, timezone: string}, '
        . 'branches: list<array{id: int, name: string, status: \App\Enums\BranchStatus, alert_ready: bool}>, linked_stores: list<array{id: int, name: string}>, permissions: list<string>, '
        . 'features: array{courier_app: bool}, alert: array{ready: bool, away_until: string|null}, app: array{min_build: int|null, latest_build: int|null, update_url: string|null}, server_time: string}';

    /** H1, GET /staff/orders/{uuid}/cancel-preview. `status`: the order's own, to send back as `expect_status`, with `refund` and `paid_amount`; amounts are decimal strings. */
    public const CANCEL_PREVIEW = 'array{status: \App\Enums\OrderStatus, allowed: bool, reasons: list<array{value: \App\Enums\CancelReason, label: string}>, paid_amount: string, '
        . 'refund: \App\Enums\RefundRoute, refunds: list<array{kind: \App\Enums\RefundRoute, amount: string}>, text: string, hold_required: bool}';

    public const ERROR = 'array{success: false, message: string, data: array{reason: string}}';

    /** 409 last_listener: the branches nobody would be left to hear. */
    public const ERROR_LAST_LISTENER = 'array{success: false, message: string, data: array{reason: string, branches: list<array{id: int, name: string}>}}';

    /** 429: `data` is an empty object; Retry-After says when. */
    public const ERROR_EMPTY = 'array{success: false, message: string, data: object}';
}
