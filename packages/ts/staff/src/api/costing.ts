import type { StaffApi } from './client';
import { unwrap } from './errors';

// A1 "Tannarx kartasi" (/owner/costing/*): ingredients with their price journal and versioned recipes. Money and
// quantities are decimal strings computed by the server; nothing is calculated here. Reading needs costs.view or
// costs.manage, writing costs.manage.
// TODO(A1): switch to generated schema (the routes and these types are hand-written until the spec is regenerated).

export const INGREDIENT_KINDS = ['raw', 'prepared'] as const;
export type IngredientKindKey = (typeof INGREDIENT_KINDS)[number];

// The unit an ingredient is bought and priced in
export const COSTING_BASE_UNITS = ['kg', 'l', 'piece'] as const;
export type CostingBaseUnit = (typeof COSTING_BASE_UNITS)[number];

// The unit a recipe line is typed in; only units of the ingredient's family are accepted
export const RECIPE_UNITS = ['g', 'kg', 'ml', 'l', 'piece'] as const;
export type RecipeUnitKey = (typeof RECIPE_UNITS)[number];

export const UNITS_OF_BASE: Record<CostingBaseUnit, readonly RecipeUnitKey[]> = { kg: ['g', 'kg'], l: ['ml', 'l'], piece: ['piece'] };

export const RECIPE_TARGETS = ['product', 'variant', 'modifier', 'ingredient'] as const;
export type RecipeTargetKey = (typeof RECIPE_TARGETS)[number];

export type CostStatusKey = 'ok' | 'price_missing' | 'no_recipe';

export interface CostingIngredient {
  id: number;
  uuid: string;
  name: string;
  // null: an old stop-list row whose unit was never chosen
  base_unit: CostingBaseUnit | null;
  kind: IngredientKindKey;
  supplier_note: string | null;
  archived: boolean;
  // So'm per base unit now (a prepared one: the cost of its recipe); null: none
  price: string | null;
  price_since: string | null;
  price_missing: boolean;
  has_recipe: boolean;
  used_in: number;
  // Base unit and kind cannot change any more
  locked: boolean;
}

export interface IngredientInput {
  name: string;
  base_unit: CostingBaseUnit | null;
  kind: IngredientKindKey;
  supplier_note: string | null;
}

export interface IngredientPriceRow {
  id: number;
  price: string;
  effective_from: string;
  source: string;
  note: string | null;
  author: string | null;
}

export interface BulkPriceRow {
  ingredient_id: number;
  price: string;
}

export interface BulkPriceResult {
  changed: number[];
  unchanged: number[];
}

export interface RecipeLineView {
  ingredient_id: number;
  name: string;
  base_unit: CostingBaseUnit | null;
  kind: IngredientKindKey | null;
  archived: boolean;
  quantity: string;
  unit: RecipeUnitKey;
  loss_percent: string;
  gross_quantity: string;
  unit_price: string | null;
  cost: string | null;
  price_missing: boolean;
}

export interface RecipeVersionView {
  id: number;
  version_no: number;
  valid_from: string;
  valid_to: string | null;
  yield_quantity: string;
  yield_unit: CostingBaseUnit;
  source: string;
  note: string | null;
  unit_cost: string | null;
  status: CostStatusKey;
  lines: RecipeLineView[];
}

export interface RecipeHistoryRow {
  version_no: number;
  valid_from: string | null;
  valid_to: string | null;
  source: string;
  note: string | null;
  author: string | null;
  unit_cost_then: string | null;
  status_then: CostStatusKey;
}

export interface RecipeShow {
  target: RecipeTargetKey;
  target_id: number;
  name: string;
  yield_unit: CostingBaseUnit;
  // null: the target has no recipe now
  recipe: RecipeVersionView | null;
  // A variant without its own recipe whose dish has one
  inherited: { product_id: number; version_no: number | null; batch_consumption: string; unit_cost: string | null; status: CostStatusKey } | null;
  versions: RecipeHistoryRow[];
}

export interface RecipeLineInput {
  ingredient_id: number;
  quantity: string;
  unit: RecipeUnitKey;
  loss_percent: string;
}

export interface RecipeInput {
  // version_no the person edited; 0: there was no recipe
  expected_version: number;
  yield_quantity: string;
  lines: RecipeLineInput[];
  note: string | null;
}

export interface RecipeRef {
  target: RecipeTargetKey;
  id: number;
}

export interface RecipeCopyInput {
  from: RecipeRef;
  to: RecipeRef[];
  replace: boolean;
}

export interface RecipeCopyResult {
  copied: { target: RecipeTargetKey; id: number; version_no: number }[];
  skipped: { target: RecipeTargetKey; id: number; reason: 'same' | 'not_found' | 'has_recipe' | 'invalid'; message: string }[];
}

export interface OshPreviewLine {
  name: string;
  ingredient_id: number | null;
  exists: boolean;
  quantity: string;
  unit: RecipeUnitKey;
  base_unit: CostingBaseUnit;
  unit_conflict: boolean;
}

export interface OshPreview {
  product_id: number;
  product_name: string;
  in_calculator: boolean;
  persons_per_kg: string;
  // null (yield_missing): the person types it
  yield_quantity: string | null;
  yield_unit: CostingBaseUnit;
  yield_missing: boolean;
  portion_grams: number | null;
  current_version: number;
  lines: OshPreviewLine[];
}

export interface OshImportInput {
  product_id: number;
  yield_quantity: string;
  expected_version: number;
}

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
type RawClient = Record<Method, (path: string, init?: unknown) => Promise<{ data?: unknown; error?: unknown; response: Response }>>;

// The client typed by the spec does not know these routes yet. Answers are {success, message, data}.
async function call<T>(api: StaffApi, method: Method, path: string, init?: unknown): Promise<T> {
  const body = unwrap(await (api.client as unknown as RawClient)[method](path, init)) as { data?: unknown } | undefined;
  return body?.data as T;
}

// A list sent as `data: [...]` or `data: {<key>: [...]}`
function listOf<T>(data: unknown, key: string): T[] {
  if (Array.isArray(data)) return data as T[];
  const nested = (data as Record<string, unknown> | null | undefined)?.[key];
  return Array.isArray(nested) ? (nested as T[]) : [];
}

const BASE = '/v1/owner/costing';

export async function fetchCostingIngredients(api: StaffApi, filter: { archived?: boolean; kind?: IngredientKindKey } = {}): Promise<CostingIngredient[]> {
  const query = { archived: filter.archived ? 1 : 0, ...(filter.kind ? { kind: filter.kind } : {}) };
  return listOf(await call(api, 'GET', `${BASE}/ingredients`, { params: { query } }), 'ingredients');
}

export function saveCostingIngredient(api: StaffApi, id: number | null, input: Partial<IngredientInput>): Promise<CostingIngredient> {
  return id === null ? call(api, 'POST', `${BASE}/ingredients`, { body: input }) : call(api, 'PATCH', `${BASE}/ingredients/{id}`, { params: { path: { id } }, body: input });
}

export async function deleteCostingIngredient(api: StaffApi, id: number): Promise<void> {
  await call(api, 'DELETE', `${BASE}/ingredients/{id}`, { params: { path: { id } } });
}

export async function restoreCostingIngredient(api: StaffApi, id: number): Promise<void> {
  await call(api, 'POST', `${BASE}/ingredients/{id}/restore`, { params: { path: { id } } });
}

export async function setIngredientPrice(api: StaffApi, id: number, price: string, note?: string | null): Promise<void> {
  await call(api, 'PUT', `${BASE}/ingredients/{id}/price`, { params: { path: { id } }, body: { price, ...(note ? { note } : {}) } });
}

export function setIngredientPrices(api: StaffApi, prices: BulkPriceRow[]): Promise<BulkPriceResult> {
  return call(api, 'POST', `${BASE}/ingredients/prices`, { body: { prices } });
}

export async function fetchIngredientPrices(api: StaffApi, id: number, limit = 50): Promise<IngredientPriceRow[]> {
  return listOf(await call(api, 'GET', `${BASE}/ingredients/{id}/prices`, { params: { path: { id }, query: { limit } } }), 'prices');
}

export function fetchRecipe(api: StaffApi, ref: RecipeRef): Promise<RecipeShow> {
  return call(api, 'GET', `${BASE}/recipes/{target}/{id}`, { params: { path: ref } });
}

export async function saveRecipe(api: StaffApi, ref: RecipeRef, input: RecipeInput): Promise<void> {
  await call(api, 'PUT', `${BASE}/recipes/{target}/{id}`, { params: { path: ref }, body: input });
}

export async function removeRecipe(api: StaffApi, ref: RecipeRef, expectedVersion: number): Promise<void> {
  await call(api, 'DELETE', `${BASE}/recipes/{target}/{id}`, { params: { path: ref, query: { expected_version: expectedVersion } } });
}

export function copyRecipe(api: StaffApi, input: RecipeCopyInput): Promise<RecipeCopyResult> {
  return call(api, 'POST', `${BASE}/recipes/copy`, { body: input });
}

export function previewOshRecipe(api: StaffApi, productId: number): Promise<OshPreview> {
  return call(api, 'POST', `${BASE}/recipes/import-osh/preview`, { body: { product_id: productId } });
}

export async function importOshRecipe(api: StaffApi, input: OshImportInput): Promise<void> {
  await call(api, 'POST', `${BASE}/recipes/import-osh`, { body: input });
}
