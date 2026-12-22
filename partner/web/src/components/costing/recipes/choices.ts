'use client';

import { useCostingIngredients, useModifierGroups, useOwnerProducts, type RecipeTargetKey } from '@rizqim/staff';

export interface RecipeChoice {
  target: RecipeTargetKey;
  id: number;
  label: string;
}

// Dishes (and their variants when there is more than one), modifiers and prepared ingredients
export function useRecipeChoices() {
  const products = useOwnerProducts();
  const groups = useModifierGroups();
  const prepared = useCostingIngredients({ kind: 'prepared' });

  const dishes: RecipeChoice[] = (products.data ?? []).flatMap((product) => {
    const variants = product.variants ?? [];
    return [
      { target: 'product' as const, id: product.id, label: product.name },
      ...(variants.length > 1 ? variants.map((variant) => ({ target: 'variant' as const, id: variant.id, label: `${product.name} (${variant.name ?? variant.id})` })) : []),
    ];
  });
  const modifiers: RecipeChoice[] = (groups.data ?? []).flatMap((group) => group.modifiers.map((modifier) => ({ target: 'modifier' as const, id: modifier.id, label: `${group.name}: ${modifier.name}` })));

  return {
    products: products.data ?? [],
    dishes,
    modifiers,
    prepared: (prepared.data ?? []).map((item) => ({ target: 'ingredient' as const, id: item.id, label: item.name })),
    isPending: products.isPending || groups.isPending || prepared.isPending,
    error: products.error ?? groups.error ?? prepared.error,
    refetch: () => {
      void products.refetch();
      void groups.refetch();
      void prepared.refetch();
    },
  };
}
