<?php

namespace App\Domain\Fleet\Http;

use App\Domain\Courier\Http\CourierShapes;

/** What /fleet/courier/* answers beside CourierShapes (docs/FLEET_API.md). */
final class FleetShapes
{
    /** GET /fleet/courier/me: the keys of CourierShapes::ME, and `kind` and `state` of the courier. No store and no branch. */
    public const ME = 'array{courier: array{id: int, name: string, phone: string|null, store: null, branch: null, permissions: list<string>, kind: string, state: \App\Domain\Fleet\Enums\FleetCourierState}, '
        . 'shift: ' . CourierShapes::SHIFT . '|null, ingest: null, settings: ' . CourierShapes::ME_SETTINGS . ', gps: null, cash: null, release: ' . CourierShapes::RELEASE . ', server_time: string, rev: string|null}';

    public const SHIFT_START = 'array{shift: ' . CourierShapes::SHIFT . ', ingest: null, gps: null}';

    /** A delivery as every courier reads it, and whose food it is. */
    public const DELIVERY = 'array{' . CourierShapes::DELIVERY_FIELDS . ', store: array{name: string}}';

    public const DELIVERIES = 'array{deliveries: list<' . self::DELIVERY . '>, rev: string|null, next_cursor: string|null}';

    /** As CourierShapes::EARNINGS, and of `total` what RIZQIM has paid out (a transfer to the card) and what it has not. */
    public const EARNINGS = 'array{total: string, paid: string, unpaid: string, deliveries: int, cash_collected: string, days: list<array{date: string, deliveries: int, amount: string}>}';

    private const SYNC_RESULT = 'array{op_id: string, status: \App\Domain\Courier\Enums\CourierSyncStatus, reason: \App\Domain\Courier\Enums\CourierSyncRejectReason|null, '
        . 'data: array{attempts_left?: int, wait_s?: int, message?: string}|null, delivery: ' . self::DELIVERY . '|null}';

    public const SYNC = 'array{results: list<' . self::SYNC_RESULT . '>, rev: string, server_time: string}';
}
