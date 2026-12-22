import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  copyRecipe,
  deleteCostingIngredient,
  fetchCostingIngredients,
  fetchIngredientPrices,
  fetchRecipe,
  fetchRecipeTargets,
  importOshRecipe,
  previewOshRecipe,
  removeRecipe,
  restoreCostingIngredient,
  saveCostingIngredient,
  saveRecipe,
  setIngredientPrice,
  setIngredientPrices,
  type BulkPriceRow,
  type BulkPriceResult,
  type CostingIngredient,
  type IngredientInput,
  type IngredientKindKey,
  type OshImportInput,
  type RecipeCopyInput,
  type RecipeCopyResult,
  type RecipeInput,
  type RecipeRef,
  type RecipeTargetKey,
} from '../api/costing';
import { useStaffApi } from './context';

// A1 "Tannarx": every key sits under ['owner', 'costing'], so any change (a price moves every cost) refreshes them all.
export const costingKeys = {
  all: ['owner', 'costing'] as const,
  ingredients: (archived: boolean, kind?: IngredientKindKey) => ['owner', 'costing', 'ingredients', archived, kind ?? null] as const,
  prices: (id: number) => ['owner', 'costing', 'prices', id] as const,
  recipe: (ref: RecipeRef) => ['owner', 'costing', 'recipe', ref.target, ref.id] as const,
  targets: (type: RecipeTargetKey) => ['owner', 'costing', 'targets', type] as const,
};

export function useCostingIngredients(filter: { archived?: boolean; kind?: IngredientKindKey } = {}) {
  const api = useStaffApi();
  return useQuery({ queryKey: costingKeys.ingredients(filter.archived ?? false, filter.kind), queryFn: () => fetchCostingIngredients(api, filter), retry: false });
}

export function useIngredientPrices(id: number) {
  const api = useStaffApi();
  return useQuery({ queryKey: costingKeys.prices(id), queryFn: () => fetchIngredientPrices(api, id), retry: false });
}

export function useRecipe(ref: RecipeRef) {
  const api = useStaffApi();
  // A background refetch must not move the version under an open form
  return useQuery({ queryKey: costingKeys.recipe(ref), queryFn: () => fetchRecipe(api, ref), retry: false, refetchOnWindowFocus: false });
}

// The picker's list: readable with costs.view alone (no menu permission needed)
export function useRecipeTargets(type: RecipeTargetKey) {
  const api = useStaffApi();
  return useQuery({ queryKey: costingKeys.targets(type), queryFn: () => fetchRecipeTargets(api, type), retry: false });
}

function useCostingMutation<V, R>(run: (variables: V) => Promise<R>, onSuccess?: (result: R, variables: V) => void) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: run,
    // Awaited: the screen is told only after the figures were read again
    onSuccess: async (result, variables) => {
      await queryClient.invalidateQueries({ queryKey: costingKeys.all });
      onSuccess?.(result, variables);
    },
  });
}

export function useSaveCostingIngredient(onSuccess?: (saved: CostingIngredient) => void) {
  const api = useStaffApi();
  return useCostingMutation(({ id, input }: { id: number | null; input: Partial<IngredientInput> }) => saveCostingIngredient(api, id, input), onSuccess);
}

export function useDeleteCostingIngredient(onSuccess?: () => void) {
  const api = useStaffApi();
  return useCostingMutation((id: number) => deleteCostingIngredient(api, id), onSuccess);
}

export function useRestoreCostingIngredient(onSuccess?: () => void) {
  const api = useStaffApi();
  return useCostingMutation((id: number) => restoreCostingIngredient(api, id), onSuccess);
}

export function useSetIngredientPrice(onSuccess?: () => void) {
  const api = useStaffApi();
  return useCostingMutation(({ id, price, note }: { id: number; price: string; note?: string | null }) => setIngredientPrice(api, id, price, note), onSuccess);
}

export function useSetIngredientPrices(onSuccess?: (result: BulkPriceResult) => void) {
  const api = useStaffApi();
  return useCostingMutation((prices: BulkPriceRow[]) => setIngredientPrices(api, prices), onSuccess);
}

export function useSaveRecipe(ref: RecipeRef, onSuccess?: () => void) {
  const api = useStaffApi();
  return useCostingMutation((input: RecipeInput) => saveRecipe(api, ref, input), onSuccess);
}

export function useRemoveRecipe(ref: RecipeRef, onSuccess?: () => void) {
  const api = useStaffApi();
  return useCostingMutation((expectedVersion: number) => removeRecipe(api, ref, expectedVersion), onSuccess);
}

export function useCopyRecipe(onSuccess?: (result: RecipeCopyResult) => void) {
  const api = useStaffApi();
  return useCostingMutation((input: RecipeCopyInput) => copyRecipe(api, input), onSuccess);
}

export function useOshPreview() {
  const api = useStaffApi();
  return useMutation({ mutationFn: (productId: number) => previewOshRecipe(api, productId) });
}

export function useImportOshRecipe(onSuccess?: () => void) {
  const api = useStaffApi();
  return useCostingMutation((input: OshImportInput) => importOshRecipe(api, input), onSuccess);
}
