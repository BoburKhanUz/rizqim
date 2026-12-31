<?php

namespace App\Http\Controllers\Api\V1\Management\Stock;

/**
 * A2: the response shapes of the stock endpoints, for the API description (Scramble reads the PHPDoc type in the
 * #[Response] attribute). One place, so the same row is described the same way everywhere. The so'm keys
 * (`avg_cost`, `value`, `unit_cost`, `amount`, `avg_cost_after`, `total_amount`, `received_amount`,
 * `remaining_amount`) are optional: they are ABSENT unless the caller is the owner or a manager holding costs.view or
 * costs.manage. A3 added the count, write-off, waste and no-recipe shapes below.
 */
final class StockShapes
{
    public const BALANCE = 'array{ingredient_id: int, name: string, base_unit: string|null, archived: bool, quantity: string, '
        . 'negative: bool, moved: bool, last_in_at: string|null, last_movement_at: string|null, min_quantity: string|null, low: bool, '
        . 'days_left: string|null, avg_cost?: string|null, value?: string|null}';

    public const BALANCE_SUMMARY = 'array{count: int, negative: int, value?: string, unpriced?: int}';

    public const MOVEMENT = 'array{id: int, ingredient_id: int, ingredient_name: string|null, base_unit: string|null, kind: string, '
        . 'kind_label: string, quantity: string, quantity_after: string, occurred_at: string, posted_at: string, source_type: string, '
        . 'source_id: int, source_uuid: string|null, source_label: string|null, created_by_name: string|null, note: string|null, '
        . 'unit_cost?: string|null, amount?: string|null, avg_cost_after?: string|null}';

    public const RECEIPT_LINE = 'array{ingredient_id: int, name: string|null, base_unit: string|null, quantity: string, '
        . 'amount?: string|null, unit_cost?: string|null}';

    public const RECEIPT = 'array{uuid: string, branch_id: int, received_at: string, note: string|null, created_by_name: string|null, '
        . 'cash_movement_uuid: string|null, cash_movement_category: string|null, voided_at: string|null, voided_by_name: string|null, '
        . 'void_reason: string|null, document_number: string|null, document_date: string|null, supplier: string|null, lines: list<' . self::RECEIPT_LINE . '>, total_amount?: string}';

    public const PURCHASE = 'array{uuid: string, category: string, note: string|null, created_at: string, user_name: string|null, '
        . 'receipts: int, received: bool, suggested_ingredient_id: int|null, amount?: string, received_amount?: string, '
        . 'remaining_amount?: string}';

    // --- A3 (nazorat). The so'm keys of these (`amount`, `total_amount`, `ingredients_amount`, `dishes_amount`,
    // `unsold_amount`, `variance_amount`, `totals`, `revenue`) are optional in the same way, and so is the mark next to
    // each sum that may lack rows without a price (`amount_partial`, `total_amount_partial`,
    // `ingredients_amount_partial`, `dishes_amount_partial`, `unsold_amount_partial`; in `totals`:
    // `shortage_amount_partial`, `surplus_amount_partial`): true = the figure is the priced part only. `differing_lines`
    // is present only for an approver (stock.adjust): somebody who only counts is told nothing the ledger knows.

    public const THRESHOLD_CHANGE = 'array{ingredient_id: int, min_quantity: string|null, previous: string|null}';

    public const PERSON = 'array{id: int, name: string|null}';

    public const COUNT = 'array{uuid: string, branch_id: int, branch_name: string|null, status: string, status_label: string, note: string|null, '
        . 'lines_count: int, created_at: string, created_by: ' . self::PERSON . '|null, submitted_at: string|null, submitted_by: ' . self::PERSON . '|null, '
        . 'counted_at: string|null, posted_at: string|null, posted_by: ' . self::PERSON . '|null, cancelled_at: string|null, '
        . 'cancelled_by: ' . self::PERSON . '|null, cancel_reason: string|null, reopen_reason: string|null, differing_lines?: int|null}';

    public const COUNT_LINE = 'array{ingredient_id: int, name: string|null, base_unit: string|null, quantity: string}';

    public const COUNT_INGREDIENT = 'array{id: int, name: string, base_unit: string}';

    public const COUNT_REVIEW_LINE = 'array{ingredient_id: int, name: string|null, base_unit: string|null, counted: string, expected: string, difference: string, entered_by: array{id: int, name: string|null}|null}';

    public const COUNT_AFTER_ENTRY = 'array{uuid: string, occurred_at: string, lines: list<' . self::COUNT_LINE . '>}';

    public const VARIANCE_ROW = 'array{ingredient_id: int, name: string|null, base_unit: string|null, first_count: bool, negative_before: bool, '
        . 'no_receipts: bool, late_postings: int, expected: string, counted: string, difference: string, opening: string|null, receipts: string|null, '
        . 'theoretical: string|null, waste: string|null, closing: string|null, actual_usage: string|null, variance: string|null, '
        . 'variance_percent: string|null, variance_amount?: string|null}';

    public const VARIANCE_TOTALS = 'array{shortage_amount: string, surplus_amount: string, shortage_amount_partial: bool, surplus_amount_partial: bool}';

    public const WRITEOFF_LINE = 'array{ingredient_id: int, name: string|null, base_unit: string|null, quantity: string, amount?: string|null}';

    public const WRITEOFF = 'array{uuid: string, branch_id: int, reason: string, reason_label: string, note: string|null, written_at: string, '
        . 'created_by_name: string|null, voided_at: string|null, voided_by_name: string|null, void_reason: string|null, '
        . 'lines: list<' . self::WRITEOFF_LINE . '>, total_amount?: string|null, total_amount_partial?: bool}';

    public const WASTE_INGREDIENT = 'array{reason: string, reason_label: string, ingredient_id: int, name: string|null, base_unit: string|null, '
        . 'quantity: string, amount?: string|null, amount_partial?: bool}';

    public const WASTE_DISH = 'array{product_id: int, product_variant_id: int|null, product_name: string|null, variant_name: string|null, reason: string, '
        . 'reason_label: string, quantity: string, unit: string, amount?: string|null, amount_partial?: bool}';

    public const NO_RECIPE_DISH = 'array{product_variant_id: int, product_name: string, variant_name: string|null, quantity: string, lines: int, '
        . 'last_sold_at: string|null, revenue?: string}';

    public const NO_RECIPE_BATCH = 'array{product_id: int, product_variant_id: int|null, product_name: string, variant_name: string|null, batches: int}';

    public const COUNT_KEY_REQUIRED = "Idempotency-Key sarlavhasi (yoki idempotency_key maydoni) majburiy: har bir yangi sanoq uchun yangi UUID yuboring va qayta urinishda o'shasini ishlating.";

    public const WRITEOFF_KEY_REQUIRED = "Idempotency-Key sarlavhasi (yoki idempotency_key maydoni) majburiy: har bir hisobdan chiqarish uchun yangi UUID yuboring va qayta urinishda o'shasini ishlating.";

    public const IDEMPOTENCY_REQUIRED = "Idempotency-Key sarlavhasi (yoki idempotency_key maydoni) majburiy: har bir kirim uchun yangi UUID yuboring va qayta urinishda o'shasini ishlating.";
}
