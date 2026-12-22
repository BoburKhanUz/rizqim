'use client';

import { useRecipeTargets, type RecipeTargetKey } from '@rizqim/staff';

export interface RecipeChoice {
  target: RecipeTargetKey;
  id: number;
  label: string;
}

// Dishes (and their variants when there is more than one), modifiers and prepared ingredients, as GET
// /owner/costing/targets lists them: a person with costs.view alone reads it, no menu permission needed
export function useRecipeChoices() {
  const products = useRecipeTargets('product');
  const modifierTargets = useRecipeTargets('modifier');
  const preparedTargets = useRecipeTargets('ingredient');

  const dishes: RecipeChoice[] = (products.data ?? []).flatMap((product) => [
    { target: 'product' as const, id: product.id, label: product.name },
    ...(product.variants.length > 1 ? product.variants.map((variant) => ({ target: 'variant' as const, id: variant.id, label: `${product.name} (${variant.name ?? variant.id})` })) : []),
  ]);
  const modifiers: RecipeChoice[] = (modifierTargets.data ?? []).map((item) => ({ target: 'modifier' as const, id: item.id, label: item.group_name ? `${item.group_name}: ${item.name}` : item.name }));
  const prepared: RecipeChoice[] = (preparedTargets.data ?? []).map((item) => ({ target: 'ingredient' as const, id: item.id, label: item.name }));

  return {
    products: products.data ?? [],
    dishes,
    modifiers,
    prepared,
    isPending: products.isPending || modifierTargets.isPending || preparedTargets.isPending,
    error: products.error ?? modifierTargets.error ?? preparedTargets.error,
    refetch: () => {
      void products.refetch();
      void modifierTargets.refetch();
      void preparedTargets.refetch();
    },
  };
}
