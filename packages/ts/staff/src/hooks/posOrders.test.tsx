import { onlineManager } from '@tanstack/react-query';
import { act, cleanup, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { PosOrder } from '../api/posOrders';
import { json, makeQueryClient, mockFetch, ok, testApi, wrapperFor } from '../test/helpers';
import {
  posOrderKeys,
  refreshPosHall,
  refreshPosMenu,
  useAddPosRound,
  useMarkPosItemServed,
  useOpenPosOrder,
  usePosBootstrap,
  usePosCatalog,
  usePosFloor,
  usePosOrder,
  usePosOrderBills,
  usePosOrders,
  useRemoveUnsentPosItem,
  useRequestPosBill,
  useSendPosItems,
  useSetPosGuests,
} from './posOrders';

afterEach(() => {
  // No vitest globals here, so nothing unmounts by itself: a render left scheduled would run after jsdom is gone
  cleanup();
  vi.unstubAllGlobals();
  onlineManager.setOnline(true);
});

const UUID = 'aaaaaaaa-0000-0000-0000-000000000001';
const TEA = 'bbbbbbbb-0000-0000-0000-000000000001';
const ORDER = `/api/v1/pos/orders/${UUID}`;

const order = (over: Record<string, unknown> = {}) => ({ uuid: UUID, version: 2, status: 'accepted', waiter: { id: 7, name: 'Aziz' }, items: [], ...over }) as unknown as PosOrder;
const refusal = (status: number, reason: string) => json({ success: false, message: 'Rad etildi.', data: { reason } }, status);
const keyOf = (request: Request) => request.headers.get('Idempotency-Key');

describe('POS hall reads', () => {
  it('loads the bootstrap, the menu, the floor and the open orders under their own keys', async () => {
    mockFetch({
      'GET /api/v1/pos/bootstrap': () => ok({ branch: { id: 2 }, user: { id: 7, role: 'waiter' } }),
      'GET /api/v1/pos/catalog': () => ok({ channel: 'pos_hall', products: [] }),
      'GET /api/v1/pos/floor': () => ok({ branch_id: 2, halls: [], untabled_orders: [] }),
      'GET /api/v1/pos/orders': () => ok([{ uuid: UUID }]),
    });
    const queryClient = makeQueryClient();
    const { result } = renderHook(() => ({ bootstrap: usePosBootstrap(), catalog: usePosCatalog(), floor: usePosFloor(), orders: usePosOrders() }), { wrapper: wrapperFor(queryClient) });
    await waitFor(() => expect(Object.values(result.current).every((query) => query.isSuccess)).toBe(true));
    expect(queryClient.getQueryData(posOrderKeys.bootstrap())).toMatchObject({ user: { id: 7 } });
    expect(queryClient.getQueryData(posOrderKeys.catalog())).toMatchObject({ channel: 'pos_hall' });
    expect(queryClient.getQueryData(posOrderKeys.floor())).toMatchObject({ branch_id: 2 });
    expect(queryClient.getQueryData(posOrderKeys.list())).toEqual([{ uuid: UUID }]);
  });

  it('reads no order and no bills until one is chosen', async () => {
    const { fetchMock } = mockFetch({
      [`GET ${ORDER}`]: () => ok(order()),
      [`GET ${ORDER}/bills`]: () => ok({ order: { uuid: UUID }, bills: [] }),
    });
    const queryClient = makeQueryClient();
    const { result, rerender } = renderHook(({ uuid }: { uuid: string | null }) => ({ order: usePosOrder(uuid), bills: usePosOrderBills(uuid) }), {
      wrapper: wrapperFor(queryClient),
      initialProps: { uuid: null as string | null },
    });
    expect(result.current.order.fetchStatus).toBe('idle');
    expect(fetchMock).not.toHaveBeenCalled();

    rerender({ uuid: UUID });
    await waitFor(() => expect(result.current.order.isSuccess && result.current.bills.isSuccess).toBe(true));
    expect(result.current.order.data?.version).toBe(2);
    expect(queryClient.getQueryData(posOrderKeys.bills(UUID))).toEqual({ order: { uuid: UUID }, bills: [] });
  });

  it('refreshes the floor, the lists and the named order on an event, and the menu on an availability change', () => {
    const queryClient = makeQueryClient();
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries');
    refreshPosHall(queryClient, UUID);
    expect(invalidate.mock.calls.map(([filters]) => filters?.queryKey)).toEqual([posOrderKeys.allFloors, posOrderKeys.lists, posOrderKeys.order(UUID)]);

    invalidate.mockClear();
    refreshPosHall(queryClient);
    expect(invalidate.mock.calls[2]![0]?.queryKey).toEqual(['pos-hall', 'order']);
    // The bills of an order hang under the order's key, so they are read again with it
    expect(posOrderKeys.bills(UUID).slice(0, 3)).toEqual(posOrderKeys.order(UUID));

    invalidate.mockClear();
    refreshPosMenu(queryClient);
    expect(invalidate).toHaveBeenCalledWith({ queryKey: posOrderKeys.allCatalogs });
  });
});

describe('POS hall changes', () => {
  it.each([
    ['a round', `POST ${ORDER}/rounds`, () => useAddPosRound(), { uuid: UUID, version: 2, lines: [{ variantId: TEA, quantity: 1 }] }],
    ['a send', `POST ${ORDER}/send`, () => useSendPosItems(), { uuid: UUID, version: 2 }],
    ['a served line', `POST ${ORDER}/items/4/served`, () => useMarkPosItemServed(), { uuid: UUID, version: 2, itemId: 4 }],
    ['a removed line', `POST ${ORDER}/items/4/void`, () => useRemoveUnsentPosItem(), { uuid: UUID, version: 2, itemId: 4 }],
    ['the guests count', `POST ${ORDER}/guests`, () => useSetPosGuests(), { uuid: UUID, version: 2, guestsCount: 3 }],
    ['a bill request', `POST ${ORDER}/request-bill`, () => useRequestPosBill(), { uuid: UUID, version: 2 }],
  ])('puts the answer of %s into the cache and reads the floor and the lists again', async (_name, route, useHook, variables) => {
    mockFetch({ [route]: () => ok(order({ version: 3 })) });
    const queryClient = makeQueryClient();
    queryClient.setQueryData(posOrderKeys.order(UUID), order({ version: 2 }));
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries');
    const { result } = renderHook(() => useHook() as { mutateAsync: (v: unknown) => Promise<PosOrder> }, { wrapper: wrapperFor(queryClient) });
    await act(async () => {
      await result.current.mutateAsync(variables);
    });
    expect(queryClient.getQueryData<PosOrder>(posOrderKeys.order(UUID))?.version).toBe(3);
    const keys = invalidate.mock.calls.map(([filters]) => filters?.queryKey);
    expect(keys).toContainEqual(posOrderKeys.allFloors);
    expect(keys).toContainEqual(posOrderKeys.lists);
    expect(keys).toContainEqual(posOrderKeys.bills(UUID));
  });

  it('stores a newly opened order for its screen', async () => {
    mockFetch({ 'POST /api/v1/pos/orders': () => json({ success: true, message: 'ok', data: order({ version: 1 }) }, 201) });
    const queryClient = makeQueryClient();
    const onSuccess = vi.fn();
    const { result } = renderHook(() => useOpenPosOrder({ onSuccess }), { wrapper: wrapperFor(queryClient) });
    await act(async () => {
      await result.current.mutateAsync({ tableId: 5, guestsCount: 2 });
    });
    expect(queryClient.getQueryData<PosOrder>(posOrderKeys.order(UUID))?.version).toBe(1);
    expect(onSuccess.mock.calls[0]![0].uuid).toBe(UUID);
  });

  it('never puts an older answer over a newer order a refresh already brought', async () => {
    mockFetch({ [`POST ${ORDER}/send`]: () => ok(order({ version: 3 })) });
    const queryClient = makeQueryClient();
    queryClient.setQueryData(posOrderKeys.order(UUID), order({ version: 5 }));
    const { result } = renderHook(() => useSendPosItems(), { wrapper: wrapperFor(queryClient) });
    await act(async () => {
      await result.current.mutateAsync({ uuid: UUID, version: 2 });
    });
    expect(queryClient.getQueryData<PosOrder>(posOrderKeys.order(UUID))?.version).toBe(5);
  });

  it.each([
    ['a version conflict', 409, 'version_conflict'],
    ['a paid bill', 409, 'paid_bill_affected'],
    ['another waiter’s order', 403, 'approval_required'],
  ])('reads the order again after %s and hands the refusal to the screen', async (_name, status, reason) => {
    mockFetch({ [`POST ${ORDER}/rounds`]: () => refusal(status, reason) });
    const queryClient = makeQueryClient();
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries');
    const onError = vi.fn();
    const { result } = renderHook(() => useAddPosRound({ onError }), { wrapper: wrapperFor(queryClient) });
    await act(async () => {
      await result.current.mutateAsync({ uuid: UUID, version: 2, lines: [{ variantId: TEA, quantity: 1 }] }).catch(() => undefined);
    });
    const keys = invalidate.mock.calls.map(([filters]) => filters?.queryKey);
    expect(keys).toContainEqual(posOrderKeys.order(UUID));
    expect(keys).toContainEqual(posOrderKeys.allFloors);
    expect((onError.mock.calls[0]![0] as { reason?: string }).reason).toBe(reason);
  });

  it('reads nothing again after a refused line or a lost answer: the screen keeps what was typed', async () => {
    let attempt = 0;
    mockFetch({
      [`POST ${ORDER}/rounds`]: () => {
        if (++attempt === 1) throw new TypeError('Failed to fetch');
        return json({ success: false, message: 'Xato', errors: { 'items.0.quantity': ['Miqdor xato.'] } }, 422);
      },
    });
    const queryClient = makeQueryClient();
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries');
    const { result } = renderHook(() => useAddPosRound(), { wrapper: wrapperFor(queryClient) });
    const round = { uuid: UUID, version: 2, lines: [{ variantId: TEA, quantity: 1 }] };
    await act(async () => {
      await result.current.mutateAsync(round).catch(() => undefined);
      await result.current.mutateAsync(round).catch(() => undefined);
    });
    expect(invalidate).not.toHaveBeenCalled();
  });

  it('repeats a lost change with the same key and version when the person taps again', async () => {
    let attempt = 0;
    const { calls } = mockFetch({
      [`POST ${ORDER}/rounds`]: () => {
        if (++attempt === 1) throw new TypeError('Failed to fetch');
        return ok(order({ version: 3 }));
      },
      [`GET ${ORDER}`]: () => ok(order({ version: 3 })),
    });
    const queryClient = makeQueryClient();
    const { result } = renderHook(() => useAddPosRound(), { wrapper: wrapperFor(queryClient) });
    const lines = [{ variantId: TEA, quantity: 1 }];
    await act(async () => {
      await result.current.mutateAsync({ uuid: UUID, version: 2, lines }).catch(() => undefined);
    });
    await act(async () => {
      // The screen has read the order again in between
      await result.current.mutateAsync({ uuid: UUID, version: 3, lines });
    });
    const posts = calls.filter((call) => call.method === 'POST');
    expect(posts).toHaveLength(2);
    expect(keyOf(posts[1]!)).toBe(keyOf(posts[0]!));
    expect((await posts[1]!.json()).version).toBe(2);
  });

  it('fails at once without a connection instead of queueing the change for later', async () => {
    const { fetchMock } = mockFetch({
      [`POST ${ORDER}/send`]: () => {
        throw new TypeError('Failed to fetch');
      },
    });
    onlineManager.setOnline(false);
    const onError = vi.fn();
    const { result } = renderHook(() => useSendPosItems({ onError }), { wrapper: wrapperFor(makeQueryClient(), testApi()) });
    await act(async () => {
      await result.current.mutateAsync({ uuid: UUID, version: 2 }).catch(() => undefined);
    });
    // The state reaches the hook on the query client's next tick
    await waitFor(() => expect(result.current.isError).toBe(true));
    expect(result.current.isPaused).toBe(false);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(onError.mock.calls[0]![0]).toBeInstanceOf(TypeError);
  });
});
