import { beforeEach, describe, expect, it } from 'vitest';
import type { Order, StoreCatalog, StoreListItem } from '../../../../types';
import { DEMO_TOKEN, DemoApi, STATE_KEY } from './backend';

const AUTH = `Bearer ${DEMO_TOKEN}`;
type Reply = { success: boolean; data: unknown; meta?: unknown; message?: string };

// Works the backend with a clock of its own
function open(storage: Storage | null = window.localStorage) {
  let now = Date.parse('2026-12-27T09:00:00Z');
  const api = new DemoApi(storage, () => now);
  const call = (method: string, path: string, options: { query?: Record<string, string>; body?: Record<string, unknown> } = {}) => {
    const reply = api.handle(method, path, options.query ?? {}, options.body ?? null, AUTH);
    return { status: reply.status, ...(reply.body as Reply) };
  };
  return { api, call, pass: (seconds: number) => { now += seconds * 1000; } };
}

const storesOf = (call: ReturnType<typeof open>['call']) => call('GET', '/stores').data as StoreListItem[];

function placeOrder(call: ReturnType<typeof open>['call'], store: StoreListItem, type: 'delivery' | 'pickup' = 'delivery') {
  const menu = call('GET', '/catalog', { query: { store_id: store.uuid } }).data as StoreCatalog;
  const plain = menu.products.find((product) => (product.modifier_groups ?? []).length === 0 && product.variants[0].unit !== 'kg')!;
  const order = {
    store_id: store.id,
    items: [{ variant_id: plain.variants[0].uuid, quantity: 3 }],
    type,
    payment_method: 'cash',
    branch_id: type === 'pickup' ? store.branches![0].id : null,
    ...(type === 'delivery' ? { address: 'Namuna', latitude: 39.65, longitude: 66.96 } : {}),
  };
  const preview = call('POST', '/orders/preview', { body: order }).data as { total: string };
  return call('POST', '/orders', { body: { ...order, expected_total: preview.total } });
}

beforeEach(() => window.localStorage.clear());

describe('the sample backend', () => {
  it('lists several stores, each with its own menu, categories and seller', () => {
    const { call } = open();
    const stores = storesOf(call);
    expect(stores.length).toBeGreaterThanOrEqual(3);
    expect(new Set(stores.map((store) => store.uuid)).size).toBe(stores.length);
    for (const store of stores) {
      const menu = call('GET', '/catalog', { query: { store_id: store.uuid } }).data as StoreCatalog;
      expect(menu.store.name).toBe(store.name);
      expect(menu.products.length).toBeGreaterThan(2);
      const categories = menu.categories.map((category) => category.id);
      for (const product of menu.products) {
        expect(product.store_id).toBe(store.id);
        expect(categories).toContain(product.category_id);
        expect(product.image_url).toBeTruthy();
      }
    }
  });

  it('pages the stores and fills the home feed with cards of every store', () => {
    const { call } = open();
    const page = call('GET', '/stores', { query: { page: '1', per_page: '2' } });
    expect(page.data).toHaveLength(2);
    expect(page.meta).toMatchObject({ page: 1, per_page: 2, total: storesOf(call).length });
    const feed = call('GET', '/catalog', { query: { view: 'cards' } }).data as { products: Array<{ store_id: number }>; categories: unknown[] };
    expect(new Set(feed.products.map((card) => card.store_id)).size).toBe(storesOf(call).length);
    expect(feed.categories.length).toBeGreaterThan(3);
  });

  it('narrows the feed to a category', () => {
    const { call } = open();
    const all = call('GET', '/catalog', { query: { view: 'cards' } }).data as { products: Array<{ category_id: number }> };
    const id = all.products[0].category_id;
    const some = call('GET', '/catalog', { query: { view: 'cards', category_id: String(id) } }).data as { products: Array<{ category_id: number }> };
    expect(some.products.length).toBeGreaterThan(0);
    expect(some.products.every((card) => card.category_id === id)).toBe(true);
    expect(some.products.length).toBeLessThan(all.products.length);
  });

  it('delivers anywhere, so that a tester in any city can order', () => {
    const { call } = open();
    const store = storesOf(call)[0];
    expect(call('GET', '/delivery/quote', { query: { store: store.uuid, lat: '39.65', lng: '66.96' } }).status).toBe(200);
  });

  it('places orders in two stores under different ids and shows both, newest first', () => {
    const { call, pass } = open();
    const [first, second] = storesOf(call);
    expect(placeOrder(call, first).status).toBe(201);
    pass(5);
    expect(placeOrder(call, second, 'pickup').status).toBe(201);
    const active = call('GET', '/orders', { query: { scope: 'active' } }).data as Order[];
    expect(active.map((order) => order.store_id)).toEqual([second.id, first.id]);
    expect(new Set(active.map((order) => order.uuid)).size).toBe(2);
    expect(new Set(active.map((order) => order.id)).size).toBe(2);
  });

  it('answers a placed order with the uuid its list has', () => {
    const { call } = open();
    const placed = placeOrder(call, storesOf(call)[1]).data as { order_uuid: string; order_number: string };
    const active = call('GET', '/orders', { query: { scope: 'active' } }).data as Order[];
    expect(active[0]).toMatchObject({ uuid: placed.order_uuid, short_code: placed.order_number });
  });

  it('moves an order along by itself until it is delivered', () => {
    const { call, pass } = open();
    placeOrder(call, storesOf(call)[0]);
    const status = () => (call('GET', '/orders', { query: { scope: 'active' } }).data as Order[])[0]?.status;
    const seen = [status()];
    for (let i = 0; i < 60; i++) {
      pass(10);
      const next = status();
      if (next !== seen.at(-1)) seen.push(next);
    }
    expect(seen).toEqual(['new', 'accepted', 'preparing', 'ready', 'on_the_way', undefined]);
    const history = call('GET', '/orders', { query: { scope: 'history' } }).data as Order[];
    expect(history[0]).toMatchObject({ status: 'delivered', payment_status: 'paid' });
  });

  it('cancels a new order, and it stays canceled', () => {
    const { call, pass } = open();
    const placed = placeOrder(call, storesOf(call)[0]).data as { order_uuid: string };
    expect(call('POST', `/orders/${placed.order_uuid}/cancel`, { body: { reason: 'customer_request' } }).status).toBe(200);
    pass(600);
    const history = call('GET', '/orders', { query: { scope: 'history' } }).data as Order[];
    expect(history[0]).toMatchObject({ uuid: placed.order_uuid, status: 'canceled' });
  });

  it('keeps the orders and the name when the app is closed and opened again', () => {
    const first = open();
    placeOrder(first.call, storesOf(first.call)[0]);
    first.call('POST', '/user/profile', { body: { name: 'Namuna Mijoz' } });
    const again = open();
    expect(again.call('GET', '/orders', { query: { scope: 'active' } }).data).toHaveLength(1);
    expect(again.call('GET', '/user').data).toMatchObject({ user: { name: 'Namuna Mijoz' } });
  });

  it('starts over when what it kept cannot be read, and works without a storage', () => {
    window.localStorage.setItem(STATE_KEY, '{"orders": 5');
    expect(storesOf(open().call).length).toBeGreaterThan(0);
    expect(placeOrder(open(null).call, storesOf(open(null).call)[0]).status).toBe(201);
  });

  // Asked before every order (Cart.tsx, platform.update)
  it('says that the app is open and up to date', () => {
    expect(open().call('GET', '/app/config').data).toMatchObject({ enabled: true, release: { state: 'ok' } });
  });

  it('takes a rating and a complaint, and refuses a promo code in words', () => {
    const { call } = open();
    expect(call('POST', '/stores/1/rate', { body: { rating: 5 } }).status).toBe(200);
    expect(call('POST', '/complaints', { body: { order_id: 1, type: 'OTHER', description: 'Sinov' } }).status).toBeLessThan(300);
    expect(call('GET', '/complaints').data).toHaveLength(1);
    const promo = call('POST', '/promo/validate', { body: { code: 'X' } });
    expect(promo.status).toBe(422);
    expect(promo.message).toBeTruthy();
  });
});
