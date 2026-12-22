import { renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { makeQueryClient, mockFetch, ok, json, wrapperFor } from '../test/helpers';
import { useCostingIngredients, useCopyRecipe, useRecipe, useRecipeTargets, useRemoveRecipe, useSaveRecipe, useSetIngredientPrices } from './costing';

afterEach(() => vi.unstubAllGlobals());

const ref = { target: 'variant', id: 7 } as const;
const input = { expected_version: 2, yield_quantity: '1', note: null, lines: [{ ingredient_id: 1, quantity: '150', unit: 'g', loss_percent: '0' }] } as const;

describe('costing hooks', () => {
  it('lists ingredients with the archived and kind filters', async () => {
    const { calls } = mockFetch({ 'GET /api/v1/owner/costing/ingredients': () => ok({ ingredients: [{ id: 1, name: "Go'sht" }] }) });
    const { result } = renderHook(() => useCostingIngredients({ kind: 'prepared' }), { wrapper: wrapperFor(makeQueryClient()) });
    await waitFor(() => expect(result.current.data).toHaveLength(1));
    const url = new URL(calls[0]!.url);
    expect(url.searchParams.get('archived')).toBe('0');
    expect(url.searchParams.get('kind')).toBe('prepared');
  });

  it("lists the picker's targets of a type", async () => {
    const { calls } = mockFetch({ 'GET /api/v1/owner/costing/targets': () => ok({ targets: [{ target: 'modifier', id: 3, name: 'Qatiq' }] }) });
    const { result } = renderHook(() => useRecipeTargets('modifier'), { wrapper: wrapperFor(makeQueryClient()) });
    await waitFor(() => expect(result.current.data).toHaveLength(1));
    const url = new URL(calls[0]!.url);
    expect(url.searchParams.get('type')).toBe('modifier');
    expect(url.searchParams.get('limit')).toBe('1000');
  });

  it('sends the bulk prices as typed strings', async () => {
    const { calls } = mockFetch({ 'POST /api/v1/owner/costing/ingredients/prices': () => ok({ changed: [1], unchanged: [] }) });
    const { result } = renderHook(() => useSetIngredientPrices(), { wrapper: wrapperFor(makeQueryClient()) });
    result.current.mutate([{ ingredient_id: 1, price: '95000' }]);
    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(await calls[0]!.json()).toEqual({ prices: [{ ingredient_id: 1, price: '95000' }] });
  });

  it('reads, saves and removes a recipe at its target', async () => {
    const { calls } = mockFetch({
      'GET /api/v1/owner/costing/recipes/variant/7': () => ok({ target: 'variant', target_id: 7, recipe: null, versions: [] }),
      'PUT /api/v1/owner/costing/recipes/variant/7': () => ok(null),
      'DELETE /api/v1/owner/costing/recipes/variant/7': () => ok(null),
    });
    const client = makeQueryClient();
    const { result } = renderHook(() => ({ read: useRecipe(ref), save: useSaveRecipe(ref), remove: useRemoveRecipe(ref) }), { wrapper: wrapperFor(client) });
    await waitFor(() => expect(result.current.read.data?.target_id).toBe(7));
    result.current.save.mutate({ ...input, lines: [...input.lines] });
    await waitFor(() => expect(result.current.save.isSuccess).toBe(true));
    result.current.remove.mutate(3);
    await waitFor(() => expect(result.current.remove.isSuccess).toBe(true));
    const put = calls.find((call) => call.method === 'PUT')!;
    expect(await put.json()).toMatchObject({ expected_version: 2 });
    expect(new URL(calls.find((call) => call.method === 'DELETE')!.url).searchParams.get('expected_version')).toBe('3');
  });

  it('keeps the 409 of a stale version', async () => {
    mockFetch({ 'PUT /api/v1/owner/costing/recipes/variant/7': () => json({ message: "Retsept o'zgartirilgan", data: { reason: 'version_conflict', version: 4 } }, 409) });
    const { result } = renderHook(() => useSaveRecipe(ref), { wrapper: wrapperFor(makeQueryClient()) });
    result.current.mutate({ ...input, lines: [...input.lines] });
    await waitFor(() => expect(result.current.isError).toBe(true));
    expect(result.current.error).toMatchObject({ status: 409, reason: 'version_conflict' });
  });

  it('copies a recipe to targets', async () => {
    const { calls } = mockFetch({ 'POST /api/v1/owner/costing/recipes/copy': () => ok({ copied: [], skipped: [] }) });
    const { result } = renderHook(() => useCopyRecipe(), { wrapper: wrapperFor(makeQueryClient()) });
    result.current.mutate({ from: { target: 'product', id: 1 }, to: [{ target: 'product', id: 2 }], replace: true });
    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(await calls[0]!.json()).toEqual({ from: { target: 'product', id: 1 }, to: [{ target: 'product', id: 2 }], replace: true });
  });
});
