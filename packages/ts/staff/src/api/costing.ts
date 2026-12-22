import type { Schema } from '@rizqim/api-client';
import type { StaffApi } from './client';
import { unwrap } from './errors';
import type { JsonRequest, OkData } from './types';

// A1 "Tannarx kartasi" (/owner/costing/*): ingredients with their price journal and versioned recipes. Money and
// quantities are decimal strings computed by the server; nothing is calculated here. Reading needs costs.view or
// costs.manage, writing costs.manage. The shapes are the spec's; only its plain strings are narrowed to the values
// the server sends.

type Narrow<T, N> = Omit<T, keyof N> & N;

export type IngredientKindKey = Schema<'IngredientKind'>;
export const INGREDIENT_KINDS: readonly IngredientKindKey[] = ['raw', 'prepared'];

// The unit an ingredient is bought and priced in
export type CostingBaseUnit = Schema<'MenuUnit'>;
export const COSTING_BASE_UNITS: readonly CostingBaseUnit[] = ['kg', 'l', 'piece'];

// The unit a recipe line is typed in; only units of the ingredient's family are accepted
export type RecipeUnitKey = Schema<'RecipeUnit'>;
export const RECIPE_UNITS: readonly RecipeUnitKey[] = ['g', 'kg', 'ml', 'l', 'piece'];

export const UNITS_OF_BASE: Record<CostingBaseUnit, readonly RecipeUnitKey[]> = { kg: ['g', 'kg'], l: ['ml', 'l'], piece: ['piece'] };

export type RecipeTargetKey = Schema<'RecipeTarget'>;
export const RECIPE_TARGETS: readonly RecipeTargetKey[] = ['product', 'variant', 'modifier', 'ingredient'];

export type CostStatusKey = 'ok' | 'price_missing' | 'no_recipe';

// base_unit null: an old stop-list row whose unit was never chosen. price: so'm per base unit now (a prepared one: the
// cost of its recipe). locked: base unit and kind cannot change any more.
export type CostingIngredient = Narrow<
  OkData<'costingIngredient.index'>['ingredients'][number],
  { base_unit: CostingBaseUnit | null; kind: IngredientKindKey }
>;

export type IngredientInput = Narrow<Required<JsonRequest<'costingIngredient.update'>>, { base_unit: CostingBaseUnit | null }>;

export type IngredientPriceRow = OkData<'costingIngredient.prices'>['prices'][number];
export type BulkPriceRow = JsonRequest<'costingIngredient.setPrices'>['prices'][number];
export type BulkPriceResult = OkData<'costingIngredient.setPrices'>;

type ShownRecipe = OkData<'recipe.show'>;

export type RecipeLineView = Narrow<
  NonNullable<ShownRecipe['recipe']>['lines'][number],
  { base_unit: CostingBaseUnit | null; kind: IngredientKindKey | null; unit: RecipeUnitKey }
>;

export type RecipeVersionView = Narrow<
  NonNullable<ShownRecipe['recipe']>,
  { yield_unit: CostingBaseUnit; status: CostStatusKey; lines: RecipeLineView[] }
>;

export type RecipeHistoryRow = Narrow<ShownRecipe['versions'][number], { status_then: CostStatusKey }>;

// recipe null: the target has no recipe now. inherited: a variant without its own recipe whose dish has one.
// yield_in_batch_units: the dish is sold by the batch, the yield is counted in batch units.
export type RecipeShow = Narrow<
  ShownRecipe,
  {
    target: RecipeTargetKey;
    yield_unit: CostingBaseUnit;
    recipe: RecipeVersionView | null;
    inherited: Narrow<NonNullable<ShownRecipe['inherited']>, { status: CostStatusKey }> | null;
    versions: RecipeHistoryRow[];
  }
>;

// The form keeps quantities as typed decimal strings (the server reads them as numbers, and names a wrong one)
export type RecipeLineInput = Narrow<
  Required<JsonRequest<'recipe.save'>['lines'][number]>,
  { quantity: string; loss_percent: string }
>;

// expected_version: the version_no the person edited; 0: there was no recipe
export type RecipeInput = Narrow<
  Required<JsonRequest<'recipe.save'>>,
  { yield_quantity: string; lines: RecipeLineInput[]; note: string | null }
>;

export type RecipeRef = JsonRequest<'recipe.copy'>['from'];
export type RecipeCopyInput = Narrow<JsonRequest<'recipe.copy'>, { replace: boolean }>;

type CopyAnswer = OkData<'recipe.copy'>;
export type RecipeCopyResult = {
  copied: Narrow<CopyAnswer['copied'][number], { target: RecipeTargetKey }>[];
  skipped: Narrow<CopyAnswer['skipped'][number], { target: RecipeTargetKey; reason: 'same' | 'has_recipe' | 'invalid' }>[];
};

export type OshPreviewLine = Narrow<OkData<'recipe.oshPreview'>['lines'][number], { unit: RecipeUnitKey; base_unit: CostingBaseUnit }>;
export type OshPreview = Narrow<OkData<'recipe.oshPreview'>, { yield_unit: CostingBaseUnit; lines: OshPreviewLine[] }>;
export type OshImportInput = Narrow<Required<JsonRequest<'recipe.oshImport'>>, { yield_quantity: string }>;

// What a recipe can be written for (the editor's picker): dishes with their variants, modifiers, prepared ingredients
export type RecipeTargetItem = Narrow<OkData<'recipe.targets'>['targets'][number], { target: RecipeTargetKey }>;

export async function fetchRecipeTargets(api: StaffApi, type: RecipeTargetKey, search = '', limit = 1000): Promise<RecipeTargetItem[]> {
  const query = { type, limit, ...(search ? { search } : {}) };
  return (unwrap(await api.client.GET('/v1/owner/costing/targets', { params: { query } })).data.targets) as RecipeTargetItem[];
}

export async function fetchCostingIngredients(api: StaffApi, filter: { archived?: boolean; kind?: IngredientKindKey } = {}): Promise<CostingIngredient[]> {
  const query = { archived: filter.archived ?? false, ...(filter.kind ? { kind: filter.kind } : {}) };
  return unwrap(await api.client.GET('/v1/owner/costing/ingredients', { params: { query } })).data.ingredients as CostingIngredient[];
}

export async function saveCostingIngredient(api: StaffApi, id: number | null, input: Partial<IngredientInput>): Promise<CostingIngredient> {
  const result =
    id === null
      ? await api.client.POST('/v1/owner/costing/ingredients', { body: input as JsonRequest<'costingIngredient.store'> })
      : await api.client.PATCH('/v1/owner/costing/ingredients/{id}', { params: { path: { id } }, body: input as JsonRequest<'costingIngredient.update'> });
  return unwrap(result).data as CostingIngredient;
}

export async function deleteCostingIngredient(api: StaffApi, id: number): Promise<void> {
  unwrap(await api.client.DELETE('/v1/owner/costing/ingredients/{id}', { params: { path: { id } } }));
}

export async function restoreCostingIngredient(api: StaffApi, id: number): Promise<void> {
  unwrap(await api.client.POST('/v1/owner/costing/ingredients/{id}/restore', { params: { path: { id } } }));
}

export async function setIngredientPrice(api: StaffApi, id: number, price: string, note?: string | null): Promise<void> {
  unwrap(await api.client.PUT('/v1/owner/costing/ingredients/{id}/price', { params: { path: { id } }, body: { price, ...(note ? { note } : {}) } }));
}

export async function setIngredientPrices(api: StaffApi, prices: BulkPriceRow[]): Promise<BulkPriceResult> {
  return unwrap(await api.client.POST('/v1/owner/costing/ingredients/prices', { body: { prices } })).data;
}

export async function fetchIngredientPrices(api: StaffApi, id: number, limit = 50): Promise<IngredientPriceRow[]> {
  return unwrap(await api.client.GET('/v1/owner/costing/ingredients/{id}/prices', { params: { path: { id }, query: { limit } } })).data.prices;
}

export async function fetchRecipe(api: StaffApi, ref: RecipeRef): Promise<RecipeShow> {
  return unwrap(await api.client.GET('/v1/owner/costing/recipes/{target}/{id}', { params: { path: ref } })).data as RecipeShow;
}

export async function saveRecipe(api: StaffApi, ref: RecipeRef, input: RecipeInput): Promise<void> {
  const body = input as unknown as JsonRequest<'recipe.save'>;
  unwrap(await api.client.PUT('/v1/owner/costing/recipes/{target}/{id}', { params: { path: ref }, body }));
}

export async function removeRecipe(api: StaffApi, ref: RecipeRef, expectedVersion: number): Promise<void> {
  unwrap(await api.client.DELETE('/v1/owner/costing/recipes/{target}/{id}', { params: { path: ref, query: { expected_version: expectedVersion } } }));
}

export async function copyRecipe(api: StaffApi, input: RecipeCopyInput): Promise<RecipeCopyResult> {
  return unwrap(await api.client.POST('/v1/owner/costing/recipes/copy', { body: input })).data as RecipeCopyResult;
}

export async function previewOshRecipe(api: StaffApi, productId: number): Promise<OshPreview> {
  return unwrap(await api.client.POST('/v1/owner/costing/recipes/import-osh/preview', { body: { product_id: productId } })).data as OshPreview;
}

export async function importOshRecipe(api: StaffApi, input: OshImportInput): Promise<void> {
  const body = input as unknown as JsonRequest<'recipe.oshImport'>;
  unwrap(await api.client.POST('/v1/owner/costing/recipes/import-osh', { body }));
}
