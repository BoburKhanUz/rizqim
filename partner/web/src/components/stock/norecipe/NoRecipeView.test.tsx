import { screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { mockFetch, renderPage } from '@/test/helpers';
import { ok, signIn, stockRoutes } from '../balances/fixtures';
import { NoRecipeView } from './NoRecipeView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ push: vi.fn(), replace: vi.fn(), refresh: vi.fn() }) }));

signIn();

const answer = (over: object = {}) => ({
  sees_money: true,
  store_has_recipes: true,
  dishes: [{ product_variant_id: 9, product_name: 'Osh', variant_name: 'Katta', quantity: '12', lines: 3, last_sold_at: '2026-12-21T07:00:00Z', revenue: '420000.00' }],
  batches: [
    { product_id: 6, product_variant_id: 11, product_name: "Sho'rva", variant_name: null, batches: 2 },
    { product_id: 8, product_variant_id: null, product_name: 'Ayron', variant_name: null, batches: 1 },
  ],
  ...over,
});

const routes = (data: object, permissions: string[] = ['stock.view', 'costs.view']) => ({
  ...stockRoutes(permissions),
  'GET /api/v1/owner/stock/no-recipe': () => ok(data),
});

describe('Retseptsiz taomlar', () => {
  it('lists the dishes with a link to the recipe, the revenue and the batches', async () => {
    mockFetch(routes(answer()));
    renderPage(<NoRecipeView />);
    expect(await screen.findByRole('link', { name: 'Osh · Katta' })).toHaveAttribute('href', '/costing/recipes/variant/9');
    expect(screen.getByText(/420\s000 so'm/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: "Sho'rva" })).toHaveAttribute('href', '/costing/recipes/variant/11');
    expect(screen.getByRole('link', { name: 'Ayron' })).toHaveAttribute('href', '/costing/recipes/product/8');
  });

  it('shows no revenue when the server sends no money, and no link without a cost permission', async () => {
    mockFetch(routes(answer({ sees_money: false }), ['stock.view']));
    renderPage(<NoRecipeView />);
    expect(await screen.findByText('Osh · Katta')).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Osh · Katta' })).not.toBeInTheDocument();
    expect(screen.queryByRole('columnheader', { name: 'Tushum' })).not.toBeInTheDocument();
    expect(screen.queryByText(/so'm/)).not.toBeInTheDocument();
  });

  it('asks a store without recipes to write the first one', async () => {
    mockFetch(routes(answer({ store_has_recipes: false, dishes: [], batches: [] }), ['costs.manage']));
    renderPage(<NoRecipeView />);
    expect(await screen.findByText('Avval birinchi retseptni yozing')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: "Tannarx bo'limida retsept yozish" })).toHaveAttribute('href', '/costing/recipes');
  });
});
