<?php

namespace App\Http\Controllers\Api\V1\Management\Stock;

/**
 * A2: the response shapes of the stock endpoints, for the API description (Scramble reads the PHPDoc type in the
 * #[Response] attribute). One place, so the same row is described the same way everywhere. The so'm keys
 * (`avg_cost`, `value`, `unit_cost`, `amount`, `avg_cost_after`, `total_amount`, `received_amount`,
 * `remaining_amount`) are optional: they are ABSENT unless the caller is the owner or a manager holding costs.view or
 * costs.manage.
 */
final class StockShapes
{
    public const BALANCE = 'array{ingredient_id: int, name: string, base_unit: string|null, archived: bool, quantity: string, '
        . 'negative: bool, moved: bool, last_in_at: string|null, last_movement_at: string|null, avg_cost?: string|null, value?: string|null}';

    public const BALANCE_SUMMARY = 'array{count: int, negative: int, value?: string, unpriced?: int}';

    public const MOVEMENT = 'array{id: int, ingredient_id: int, ingredient_name: string|null, base_unit: string|null, kind: string, '
        . 'kind_label: string, quantity: string, quantity_after: string, occurred_at: string, posted_at: string, source_type: string, '
        . 'source_id: int, source_uuid: string|null, source_label: string|null, created_by_name: string|null, note: string|null, '
        . 'unit_cost?: string|null, amount?: string|null, avg_cost_after?: string|null}';

    public const RECEIPT_LINE = 'array{ingredient_id: int, name: string|null, base_unit: string|null, quantity: string, '
        . 'amount?: string|null, unit_cost?: string|null}';

    public const RECEIPT = 'array{uuid: string, branch_id: int, received_at: string, note: string|null, created_by_name: string|null, '
        . 'cash_movement_uuid: string|null, cash_movement_category: string|null, voided_at: string|null, voided_by_name: string|null, '
        . 'void_reason: string|null, lines: list<' . self::RECEIPT_LINE . '>, total_amount?: string}';

    public const PURCHASE = 'array{uuid: string, category: string, note: string|null, created_at: string, user_name: string|null, '
        . 'receipts: int, received: bool, suggested_ingredient_id: int|null, amount?: string, received_amount?: string, '
        . 'remaining_amount?: string}';

    public const IDEMPOTENCY_REQUIRED = "Idempotency-Key sarlavhasi (yoki idempotency_key maydoni) majburiy: har bir kirim uchun yangi UUID yuboring va qayta urinishda o'shasini ishlating.";
}
