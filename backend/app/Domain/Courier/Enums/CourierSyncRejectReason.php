<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (7.2): why an op of POST /courier/sync was rejected (`results[].reason`, courier_ops.reason). A rejection
 * is final for its op_id; the ones that may pass later (retriable()) make the app send a NEW op_id when the courier
 * presses again.
 */
enum CourierSyncRejectReason: string
{
    /** Another courier's delivery, or an op_id another courier has used */
    case NOT_ASSIGNED = 'not_assigned';
    case ORDER_CANCELED = 'order_canceled';
    /** `picked_up` with pickup_requires_ready on and the kitchen not finished */
    case NOT_READY = 'not_ready';
    case INVALID_STATE = 'invalid_state';
    /** occurred_at older than courier.sync.max_age_hours (72) */
    case TOO_OLD = 'too_old';
    /** `picked_up`, online only, K2: `data.due` is paid at the till first */
    case CASH_LIMIT = 'cash_limit';
    /** `delivered` in code mode without a code, online only (offline it is applied as `disputed`) */
    case CONFIRMATION_REQUIRED = 'confirmation_required';
    /** `delivered`, online only: `data.attempts_left` */
    case CODE_INVALID = 'code_invalid';
    /** Five wrong codes, counted over sync and POST /orders/{uuid}/complete together */
    case CODE_LOCKED = 'code_locked';
    /** `delivered` of a cash order without cash_collected: true */
    case CASH_REQUIRED = 'cash_required';
    /** `failed` before fail_wait_s, `returned` before fail_return_after_s: `data.wait_s` */
    case WAIT_REQUIRED = 'wait_required';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** May pass when tried again later (with a new op_id). */
    public function retriable(): bool
    {
        return in_array($this, [self::NOT_READY, self::CASH_LIMIT, self::WAIT_REQUIRED, self::CODE_INVALID, self::CONFIRMATION_REQUIRED, self::CASH_REQUIRED], true);
    }

    /**
     * The ops that can be rejected with this reason (the table of 7.2).
     *
     * @return list<CourierOpType>
     */
    public function ops(): array
    {
        return match ($this) {
            self::NOT_ASSIGNED, self::ORDER_CANCELED => [CourierOpType::PICKED_UP, CourierOpType::ARRIVED, CourierOpType::DELIVERED, CourierOpType::FAILED],
            self::INVALID_STATE, self::TOO_OLD => CourierOpType::cases(),
            self::NOT_READY, self::CASH_LIMIT => [CourierOpType::PICKED_UP],
            self::CONFIRMATION_REQUIRED, self::CODE_INVALID, self::CODE_LOCKED, self::CASH_REQUIRED => [CourierOpType::DELIVERED],
            self::WAIT_REQUIRED => [CourierOpType::FAILED, CourierOpType::RETURNED],
        };
    }
}
