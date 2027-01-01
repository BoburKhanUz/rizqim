<?php

namespace App\Http\Controllers\Api\V1\Management\Costing;

/**
 * A1: the response shapes of the costing endpoints for the API spec (the services return plain arrays, which the spec
 * generator cannot read by itself). Money, prices and quantities are decimal strings everywhere.
 */
final class CostingShapes
{
    /**
     * Prices, ingredients and recipes are the whole store's (every branch sells from them): a caller bound to one
     * branch reads them when granted, but every costing write refuses them (403 `store_wide_only`, assertStoreWide)
     */
    public const STORE_WIDE = "Masalliq narxi va retseptlar butun restoran uchun: ularni faqat restoran egasi yoki butun restoran menejeri o'zgartiradi.";

    public const INGREDIENT = 'array{id: int, uuid: string, name: string, base_unit: string|null, kind: string, supplier_note: string|null, archived: bool, price: string|null, price_since: string|null, price_missing: bool, has_recipe: bool, used_in: int, locked: bool}';

    public const PRICE = 'array{id: int, price: string, effective_from: string, source: string, note: string|null, author: string|null}';

    public const RECIPE_LINE = 'array{name: string, base_unit: string|null, kind: string|null, archived: bool, ingredient_id: int, quantity: string, unit: string, loss_percent: string, gross_quantity: string|null, unit_price: string|null, cost: string|null, price_missing: bool}';

    public const RECIPE_VERSION = 'array{id: int, uuid: string, version_no: int, valid_from: string, valid_to: string|null, yield_quantity: string, yield_unit: string, source: string, note: string|null, unit_cost: string|null, status: string, missing: list<int>, lines: list<' . self::RECIPE_LINE . '>}';

    public const RECIPE_FIELDS = 'target: string, target_id: int, name: string, yield_unit: string, yield_in_batch_units: bool, recipe: ' . self::RECIPE_VERSION . '|null, '
        . 'inherited: array{product_id: int, version_no: int|null, batch_consumption: string, unit_cost: string|null, status: string, missing: list<int>}|null, '
        . 'versions: list<array{version_no: int, valid_from: string|null, valid_to: string|null, source: string, note: string|null, author: string|null, unit_cost_then: string|null, status_then: string}>';

    public const RECIPE = 'array{' . self::RECIPE_FIELDS . '}';

    public const RECIPE_SAVED = 'array{saved: bool, ' . self::RECIPE_FIELDS . '}';

    public const TARGETS = 'array{targets: list<array{target: string, id: int, name: string, category_id: int|null, category_name: string|null, group_name: string|null, price: string|null, unit: string, is_active: bool, has_recipe: bool, variants: list<array{id: int, name: string|null, price: string, unit: string, is_active: bool, has_recipe: bool}>}>}';

    public const COPY = 'array{copied: list<array{target: string, id: int, version_no: int}>, skipped: list<array{target: string, id: int, reason: string, message: string}>}';

    public const OSH_PREVIEW = 'array{product_id: int, product_name: string, in_calculator: bool, persons_per_kg: string, yield_quantity: string|null, yield_unit: string, yield_missing: bool, portion_grams: int|null, current_version: int, lines: list<array{name: string, ingredient_id: int|null, exists: bool, quantity: string, unit: string, base_unit: string, unit_conflict: bool}>}';

    public const DISH = 'product_id: int, product_name: string, category_id: int|null, category_name: string|null, variant_id: int, variant_name: string|null, unit: string, price: string';

    public const RECIPE_OF = 'inherited: bool, recipe_target: string|null, recipe_target_id: int|null, version_no: int|null';

    public const SUMMARY = 'array{dishes: int, with_recipe: int, no_recipe: int, price_missing: int, loss_making: int, avg_food_cost_percent: string|null}';

    public const MENU = 'array{rows: list<array{' . self::DISH . ', status: string, unit_cost: string|null, food_cost_percent: string|null, margin: string|null, margin_percent: string|null, loss_making: bool, missing: list<int>, ' . self::RECIPE_OF . ', shared_recipe_warning: bool}>, '
        . 'modifiers: list<array{modifier_id: int, name: string, group_id: int, group_name: string, price_delta: string, status: string, unit_cost: string|null, margin: string|null, missing: list<int>, version_no: int|null}>, '
        . 'summary: ' . self::SUMMARY . ', missing_ingredients: list<array{id: int, name: string}>, generated_at: string}';

    public const WHAT_IF = 'array{prices: list<array{ingredient_id: int, name: string, base_unit: string, price_now: string|null, price_if: string}>, '
        . 'rows: list<array{' . self::DISH . ', ' . self::RECIPE_OF . ', status_now: string, status_if: string, unit_cost_now: string|null, unit_cost_if: string|null, food_cost_percent_now: string|null, food_cost_percent_if: string|null, margin_now: string|null, margin_if: string|null, margin_percent_now: string|null, margin_percent_if: string|null, delta: string|null, affected: bool}>, '
        . 'modifiers: list<array{modifier_id: int, name: string, group_id: int, group_name: string, price_delta: string, version_no: int|null, status_now: string, status_if: string, unit_cost_now: string|null, unit_cost_if: string|null, delta: string|null, affected: bool}>, '
        . 'summary: array{now: ' . self::SUMMARY . ', if: ' . self::SUMMARY . ', affected: int}}';
}
