import { afterEach, describe, expect, it, vi } from 'vitest';
import { json, mockFetch, ok, testApi } from '../test/helpers';
import { StaffApiError } from './errors';
import * as posOrders from './posOrders';
import {
  addPosRound,
  canAddPosLine,
  canEditPosOrder,
  checkPosModifierGroup,
  checkPosQuantity,
  fetchPosBootstrap,
  fetchPosCatalog,
  fetchPosFloor,
  fetchPosOrder,
  fetchPosOrderBills,
  fetchPosOrders,
  forgetPosAttempts,
  hasPendingPosAttempt,
  isUnknownPosOutcome,
  markPosItemServed,
  markPosOrderServed,
  openPosOrder,
  posFloorTabs,
  posProblemOf,
  posQuantityRule,
  removeUnsentPosItem,
  requestPosBill,
  sendPosItems,
  setPosGuests,
  type PosFloor,
  type PosOrder,
  type PosVariant,
} from './posOrders';

afterEach(() => vi.unstubAllGlobals());

const UUID = 'aaaaaaaa-0000-0000-0000-000000000001';
const TEA = 'bbbbbbbb-0000-0000-0000-000000000001';
const SAUCE = 'cccccccc-0000-0000-0000-000000000001';
const CHEESE = 'cccccccc-0000-0000-0000-000000000002';
const ORDER = `/api/v1/pos/orders/${UUID}`;

const order = (over: Record<string, unknown> = {}) => ({ uuid: UUID, version: 2, status: 'accepted', waiter: { id: 7, name: 'Aziz' }, total_price: '5000.00', items: [], ...over }) as unknown as PosOrder;

const keyOf = (request: Request) => request.headers.get('Idempotency-Key');
const refusal = (status: number, reason?: string, extra: Record<string, unknown> = {}, message = 'Rad etildi.') =>
  json({ success: false, message, data: reason === undefined ? [] : { reason, ...extra } }, status);
// A request that never gets an answer
const lost = () => {
  throw new TypeError('Failed to fetch');
};

describe('POS reads', () => {
  it('reads the bootstrap, the menu, the floor and the open orders of the caller’s own branch without naming one', async () => {
    const { calls } = mockFetch({
      'GET /api/v1/pos/bootstrap': () => ok({ branch: { id: 2 }, user: { id: 7, role: 'waiter' } }),
      'GET /api/v1/pos/catalog': () => ok({ channel: 'pos_hall', products: [] }),
      'GET /api/v1/pos/floor': () => ok({ branch_id: 2, halls: [], untabled_orders: [] }),
      'GET /api/v1/pos/orders': () => ok([{ uuid: UUID }]),
    });
    const api = testApi();
    expect((await fetchPosBootstrap(api)).user.id).toBe(7);
    expect((await fetchPosCatalog(api)).channel).toBe('pos_hall');
    expect((await fetchPosFloor(api)).branch_id).toBe(2);
    expect(await fetchPosOrders(api)).toHaveLength(1);
    expect(calls.map((call) => new URL(call.url).search)).toEqual(['', '', '', '']);
    expect(calls.every((call) => keyOf(call) === null)).toBe(true);
  });

  it('names the branch and the scope for someone who is not tied to one', async () => {
    const { calls } = mockFetch({
      'GET /api/v1/pos/catalog': () => ok({ channel: 'pos_takeaway', products: [] }),
      'GET /api/v1/pos/floor': () => ok({ branch_id: 3, halls: [], untabled_orders: [] }),
      'GET /api/v1/pos/orders': () => ok(null),
    });
    const api = testApi();
    await fetchPosCatalog(api, { branchId: 3, channel: 'pos_takeaway' });
    await fetchPosFloor(api, 3);
    expect(await fetchPosOrders(api, { branchId: 3, scope: 'closed' })).toEqual([]);
    expect(calls.map((call) => Object.fromEntries(new URL(call.url).searchParams))).toEqual([{ branch_id: '3', channel: 'pos_takeaway' }, { branch_id: '3' }, { branch_id: '3', scope: 'closed' }]);
  });

  it('reads one order and its bills, and hands a foreign order’s 404 to the caller', async () => {
    mockFetch({
      [`GET ${ORDER}`]: () => ok(order()),
      [`GET ${ORDER}/bills`]: () => ok({ order: { uuid: UUID, paid_amount: '0.00' }, bills: [{ uuid: 'b1', total: '5000.00', due_amount: '5000.00' }] }),
      'GET /api/v1/pos/orders/other': () => refusal(404, undefined, {}, 'Buyurtma topilmadi.'),
    });
    const api = testApi();
    expect((await fetchPosOrder(api, UUID)).version).toBe(2);
    expect((await fetchPosOrderBills(api, UUID)).bills[0]!.due_amount).toBe('5000.00');
    await expect(fetchPosOrder(api, 'other')).rejects.toMatchObject({ status: 404 });
  });
});

describe('POS changes', () => {
  it('opens a hall order with a key and no branch for a branch-bound waiter', async () => {
    const { calls } = mockFetch({ 'POST /api/v1/pos/orders': () => json({ success: true, message: 'ok', data: order({ version: 1 }) }, 201) });
    const opened = await openPosOrder(testApi(), { tableId: 5, guestsCount: 3, note: '  Deraza yonida ' });
    expect(opened.version).toBe(1);
    expect(await calls[0]!.json()).toEqual({ channel: 'pos_hall', table_id: 5, guests_count: 3, note: 'Deraza yonida' });
    expect(keyOf(calls[0]!)).toMatch(/\S{8,}/);
  });

  it('sends a round at once, or holds it, with the modifiers named once per piece', async () => {
    const { calls } = mockFetch({ [`POST ${ORDER}/rounds`]: () => ok(order({ version: 3 })) });
    const api = testApi();
    const lines = [{ variantId: TEA, quantity: 2, modifiers: [{ id: SAUCE, quantity: 2 }, { id: CHEESE }], note: ' Shakarsiz ' }, { variantId: TEA, quantity: 0.5 }];
    await addPosRound(api, UUID, { version: 2, lines });
    await addPosRound(api, UUID, { version: 3, lines: [{ variantId: TEA, quantity: 1 }], hold: true });

    expect(await calls[0]!.json()).toEqual({
      version: 2,
      fire_mode: 'now',
      send: true,
      items: [
        { variant_id: TEA, quantity: 2, modifiers: [SAUCE, SAUCE, CHEESE], note: 'Shakarsiz' },
        { variant_id: TEA, quantity: 0.5 },
      ],
    });
    expect(await calls[1]!.json()).toEqual({ version: 3, fire_mode: 'hold', send: false, items: [{ variant_id: TEA, quantity: 1 }] });
    expect(keyOf(calls[0]!)).not.toBe(keyOf(calls[1]!));
  });

  it('sends, serves, removes an unsent line, changes the guests and asks for the bill on their own routes', async () => {
    const { calls } = mockFetch({
      [`POST ${ORDER}/send`]: () => ok(order({ version: 3 })),
      [`POST ${ORDER}/items/11/served`]: () => ok(order({ version: 4 })),
      [`POST ${ORDER}/items/12/void`]: () => ok(order({ version: 5 })),
      [`POST ${ORDER}/guests`]: () => ok(order({ version: 6 })),
      [`POST ${ORDER}/request-bill`]: () => ok(order({ version: 7, bill_requested_at: '2026-12-22T10:00:00Z' })),
    });
    const api = testApi();
    await sendPosItems(api, UUID, { version: 2 });
    await sendPosItems(api, UUID, { version: 2, itemIds: [14, 13] });
    await markPosItemServed(api, UUID, { version: 3, itemId: 11 });
    await removeUnsentPosItem(api, UUID, { version: 4, itemId: 12 });
    await setPosGuests(api, UUID, { version: 5, guestsCount: 4 });
    expect((await requestPosBill(api, UUID, { version: 6 })).bill_requested_at).not.toBeNull();

    expect(await Promise.all(calls.map((call) => call.json()))).toEqual([
      { version: 2 },
      { version: 2, item_ids: [13, 14] },
      { version: 3 },
      // No reason and no approval: only a line that never reached the kitchen goes this way
      { version: 4 },
      { version: 5, guests_count: 4 },
      { version: 6 },
    ]);
    expect(new Set(calls.map(keyOf)).size).toBe(calls.length);
    expect(calls.every((call) => keyOf(call) !== null)).toBe(true);
  });

  it('marks everything the kitchen sent or finished as served, each call with the version of the last answer', async () => {
    let version = 5;
    const { calls } = mockFetch({
      [`POST ${ORDER}/items/1/served`]: () => ok(order({ version: ++version })),
      [`POST ${ORDER}/items/3/served`]: () => ok(order({ version: ++version })),
    });
    const items = [
      { id: 1, kitchen_status: 'ready' },
      { id: 2, kitchen_status: 'pending' },
      { id: 3, kitchen_status: 'sent' },
      { id: 4, kitchen_status: 'served' },
      { id: 5, kitchen_status: 'void' },
    ];
    const served = await markPosOrderServed(testApi(), order({ version: 5, items }));
    expect(served.version).toBe(7);
    expect(await Promise.all(calls.map((call) => call.json()))).toEqual([{ version: 5 }, { version: 6 }]);
  });

  it('offers nothing that takes money, closes, refunds, discounts or approves', () => {
    const names = Object.keys(posOrders);
    expect(names.filter((name) => /pay|refund|discount|close|cancel|waive|approv|shift|fiscal|merge|movePos|transfer|tender/i.test(name))).toEqual([]);
  });
});

describe('the retry rule', () => {
  it('repeats a lost action as the very same request: the same key, version and body, even after the order was read again', async () => {
    let attempt = 0;
    const { calls } = mockFetch({
      [`POST ${ORDER}/rounds`]: () => (++attempt === 1 ? lost() : ok(order({ version: 3 }), {})),
      [`GET ${ORDER}`]: () => ok(order({ version: 4 })),
    });
    const api = testApi();
    const lines = [{ variantId: TEA, quantity: 1 }];

    await expect(addPosRound(api, UUID, { version: 2, lines })).rejects.toBeInstanceOf(TypeError);
    expect(hasPendingPosAttempt(api, UUID)).toBe(true);
    expect(hasPendingPosAttempt(api, 'another-order')).toBe(false);

    // Meanwhile a poll showed version 4: the repeat still carries what was first sent
    const result = await addPosRound(api, UUID, { version: 4, lines });
    const posts = calls.filter((call) => call.method === 'POST');
    expect(keyOf(posts[1]!)).toBe(keyOf(posts[0]!));
    const repeated = await posts[1]!.json();
    expect(repeated).toEqual(await posts[0]!.json());
    expect(repeated.version).toBe(2);
    // The answer of a repeat may be the stored one: the order is read again
    expect(result.version).toBe(4);
    expect(hasPendingPosAttempt(api)).toBe(false);

    // The next round is a new request
    await addPosRound(api, UUID, { version: 4, lines });
    const after = calls.filter((call) => call.method === 'POST');
    expect(keyOf(after[2]!)).not.toBe(keyOf(after[0]!));
    expect((await after[2]!.json()).version).toBe(4);
  });

  it('ends the key when the server answers with a refusal: the next attempt is a new request', async () => {
    let attempt = 0;
    const { calls } = mockFetch({
      [`POST ${ORDER}/send`]: () => (++attempt === 1 ? refusal(409, 'version_conflict', { version: 3 }) : ok(order({ version: 4 }))),
    });
    const api = testApi();
    await expect(sendPosItems(api, UUID, { version: 2 })).rejects.toMatchObject({ status: 409, reason: 'version_conflict' });
    expect(hasPendingPosAttempt(api)).toBe(false);

    await sendPosItems(api, UUID, { version: 3 });
    expect(keyOf(calls[1]!)).not.toBe(keyOf(calls[0]!));
    expect((await calls[1]!.json()).version).toBe(3);
  });

  it.each([
    ['a gateway error', () => json('<html>Bad Gateway</html>', 502)],
    ['a server error', () => refusal(500)],
    ['a key that is still being worked on', () => refusal(409)],
    ['an idempotency conflict', () => refusal(409, 'idempotency_conflict')],
  ])('keeps the key after %s: the request may have been applied', async (_name, failure) => {
    let attempt = 0;
    const { calls } = mockFetch({
      [`POST ${ORDER}/request-bill`]: () => (++attempt === 1 ? failure() : ok(order({ version: 3 }))),
      [`GET ${ORDER}`]: () => ok(order({ version: 3 })),
    });
    const api = testApi();
    await expect(requestPosBill(api, UUID, { version: 2 })).rejects.toBeInstanceOf(StaffApiError);
    await requestPosBill(api, UUID, { version: 9 });
    const posts = calls.filter((call) => call.method === 'POST');
    expect(keyOf(posts[1]!)).toBe(keyOf(posts[0]!));
    expect((await posts[1]!.json()).version).toBe(2);
  });

  it.each([
    ['a validation error', () => json({ success: false, message: 'Xato', errors: { 'items.0.quantity': ["'Osh' kamida 0.5 kg buyurtma qilinadi."] } }, 422)],
    ['a refusal by permission', () => refusal(403, 'approval_required', { permission: 'orders.manage' })],
    ['an order that is gone', () => refusal(404)],
    ['a throttled request', () => refusal(429)],
  ])('forgets the key after %s', async (_name, failure) => {
    const { calls } = mockFetch({ [`POST ${ORDER}/guests`]: () => failure() });
    const api = testApi();
    await expect(setPosGuests(api, UUID, { version: 2, guestsCount: 3 })).rejects.toBeInstanceOf(StaffApiError);
    await expect(setPosGuests(api, UUID, { version: 2, guestsCount: 3 })).rejects.toBeInstanceOf(StaffApiError);
    expect(keyOf(calls[1]!)).not.toBe(keyOf(calls[0]!));
  });

  it('treats a changed input as another action with its own key', async () => {
    let attempt = 0;
    const { calls } = mockFetch({ [`POST ${ORDER}/rounds`]: () => (++attempt === 1 ? lost() : ok(order({ version: 3 }))) });
    const api = testApi();
    await expect(addPosRound(api, UUID, { version: 2, lines: [{ variantId: TEA, quantity: 1 }] })).rejects.toBeInstanceOf(TypeError);
    await addPosRound(api, UUID, { version: 2, lines: [{ variantId: TEA, quantity: 2 }] });
    expect(keyOf(calls[1]!)).not.toBe(keyOf(calls[0]!));
    // The first one is still unresolved
    expect(hasPendingPosAttempt(api, UUID)).toBe(true);
  });

  it('keeps the attempts of each line and each order apart', async () => {
    const other = 'aaaaaaaa-0000-0000-0000-000000000002';
    const { calls } = mockFetch({
      [`POST ${ORDER}/items/1/served`]: lost,
      [`POST ${ORDER}/items/2/served`]: lost,
      [`POST /api/v1/pos/orders/${other}/items/1/served`]: lost,
    });
    const api = testApi();
    await expect(markPosItemServed(api, UUID, { version: 2, itemId: 1 })).rejects.toThrow();
    await expect(markPosItemServed(api, UUID, { version: 2, itemId: 2 })).rejects.toThrow();
    await expect(markPosItemServed(api, other, { version: 2, itemId: 1 })).rejects.toThrow();
    await expect(markPosItemServed(api, UUID, { version: 2, itemId: 1 })).rejects.toThrow();
    const keys = calls.map(keyOf);
    expect(new Set(keys.slice(0, 3)).size).toBe(3);
    expect(keys[3]).toBe(keys[0]);
  });

  it('repeats a lost opening with the same key, so the table is not opened twice', async () => {
    let attempt = 0;
    const { calls } = mockFetch({
      'POST /api/v1/pos/orders': () => (++attempt === 1 ? lost() : json({ success: true, message: 'ok', data: order({ version: 1 }) }, 201, { 'Idempotent-Replayed': 'true' })),
      [`GET ${ORDER}`]: () => ok(order({ version: 1 })),
    });
    const api = testApi();
    const onReplayed = vi.fn();
    await expect(openPosOrder(api, { tableId: 5, guestsCount: 2 })).rejects.toBeInstanceOf(TypeError);
    expect((await openPosOrder(api, { tableId: 5, guestsCount: 2 }, { onReplayed })).uuid).toBe(UUID);
    const posts = calls.filter((call) => call.method === 'POST');
    expect(keyOf(posts[1]!)).toBe(keyOf(posts[0]!));
    expect(onReplayed).toHaveBeenCalledTimes(1);
  });

  it('keeps the replayed answer when reading the order again fails', async () => {
    let attempt = 0;
    mockFetch({
      [`POST ${ORDER}/send`]: () => (++attempt === 1 ? lost() : ok(order({ version: 3 }))),
      [`GET ${ORDER}`]: lost,
    });
    const api = testApi();
    await expect(sendPosItems(api, UUID, { version: 2 })).rejects.toThrow();
    expect((await sendPosItems(api, UUID, { version: 2 })).version).toBe(3);
  });

  it('forgets the attempts of an order when the person leaves it', async () => {
    let attempt = 0;
    const { calls } = mockFetch({ [`POST ${ORDER}/send`]: () => (++attempt === 1 ? lost() : ok(order({ version: 3 }))) });
    const api = testApi();
    await expect(sendPosItems(api, UUID, { version: 2 })).rejects.toThrow();
    forgetPosAttempts(api, 'another-order');
    expect(hasPendingPosAttempt(api, UUID)).toBe(true);
    forgetPosAttempts(api, UUID);
    expect(hasPendingPosAttempt(api)).toBe(false);
    await sendPosItems(api, UUID, { version: 2 });
    expect(keyOf(calls[1]!)).not.toBe(keyOf(calls[0]!));
  });

  it('keeps the attempts of two sessions apart', async () => {
    const { calls } = mockFetch({ [`POST ${ORDER}/send`]: lost });
    const first = testApi();
    const second = testApi();
    await expect(sendPosItems(first, UUID, { version: 2 })).rejects.toThrow();
    await expect(sendPosItems(second, UUID, { version: 2 })).rejects.toThrow();
    expect(keyOf(calls[1]!)).not.toBe(keyOf(calls[0]!));
  });
});

describe('what went wrong', () => {
  const problem = (status: number, reason?: string, extra: Record<string, unknown> = {}, message = 'Server matni.') =>
    posProblemOf(new StaffApiError(status, { success: false, message, data: reason === undefined ? [] : { reason, ...extra } }));

  it('tells a lost answer from a refusal', () => {
    expect(posProblemOf(new TypeError('Failed to fetch'))).toMatchObject({ kind: 'network', retrySame: true, reload: false });
    expect(problem(502)).toMatchObject({ kind: 'server', retrySame: true });
    expect(isUnknownPosOutcome(new StaffApiError(422, {}))).toBe(false);
  });

  it('asks for a reload on a version conflict and on a paid bill, with plain words', () => {
    expect(problem(409, 'version_conflict', { version: 5 })).toMatchObject({ kind: 'version_conflict', reload: true, retrySame: false });
    const paid = problem(409, 'paid_bill_affected');
    expect(paid).toMatchObject({ kind: 'paid_bill_affected', reload: true, reason: 'paid_bill_affected' });
    expect(paid.message).toContain('Kassirga ayting');
  });

  it('sends the waiter to a manager for an approval and says when the order is another waiter’s', () => {
    expect(problem(403, 'approval_required', { permission: 'orders.void_item' })).toMatchObject({ kind: 'approval_required', retrySame: false });
    expect(problem(403, 'approval_required', { permission: 'orders.manage', waiter_id: 9 }).message).toContain('boshqa ofitsiantniki');
    expect(problem(403, 'approval_invalid').kind).toBe('approval_required');
  });

  it('names a switched-off module, a lost session, a missing right and a missing order', () => {
    expect(problem(403, 'module_disabled').kind).toBe('module_disabled');
    expect(problem(401).kind).toBe('signed_out');
    expect(problem(403).kind).toBe('forbidden');
    expect(problem(404, 'item_not_found')).toMatchObject({ kind: 'not_found', reload: true });
  });

  it('shows the server’s own words for a refused line or action', () => {
    const invalid = posProblemOf(new StaffApiError(422, { message: 'Xato (va yana 1 ta xato)', errors: { 'items.0.quantity': ["'Osh' kamida 0.5 kg buyurtma qilinadi."] } }));
    expect(invalid).toMatchObject({ kind: 'refused', reload: false, message: "'Osh' kamida 0.5 kg buyurtma qilinadi." });
    expect(problem(422, 'table_occupied', {}, 'Bu xonada ochiq buyurtma bor.').message).toBe('Bu xonada ochiq buyurtma bor.');
    expect(problem(422, 'nothing_to_send', {}, '').message).toBe('Amal bajarilmadi.');
  });
});

describe('checking a line', () => {
  const variant = (over: Partial<PosVariant> = {}) => ({ unit: 'piece', quantity_step: null, min_quantity: null, is_available: true, ...over }) as PosVariant;
  const kg = variant({ unit: 'kg', quantity_step: '0.5', min_quantity: '0.5' });

  it('takes whole pieces only', () => {
    expect(checkPosQuantity(variant(), 2)).toBeNull();
    expect(checkPosQuantity(variant(), 1.5)).toBe('not_whole');
    expect(checkPosQuantity(variant(), 0)).toBe('not_positive');
    expect(checkPosQuantity(variant(), Number.NaN)).toBe('not_positive');
  });

  it('takes a weight in the variant’s steps from its minimum, without float noise', () => {
    expect(checkPosQuantity(kg, 0.5)).toBeNull();
    expect(checkPosQuantity(kg, 1.5)).toBeNull();
    expect(checkPosQuantity(kg, 0.3)).toBe('below_minimum');
    expect(checkPosQuantity(kg, 0.7)).toBe('off_step');
    const fine = variant({ unit: 'kg', quantity_step: '0.1', min_quantity: '0.2' });
    expect(checkPosQuantity(fine, 0.1 + 0.2)).toBeNull();
    expect(checkPosQuantity(fine, 0.7)).toBeNull();
    expect(checkPosQuantity(fine, 0.1)).toBe('below_minimum');
  });

  it('reads the step and the minimum as the server does when they are not set', () => {
    expect(posQuantityRule(variant({ unit: 'l' }))).toEqual({ measured: true, step: 0.1, minimum: 0.1 });
    expect(posQuantityRule(variant({ unit: 'kg', quantity_step: '0.25', min_quantity: '0' }))).toEqual({ measured: true, step: 0.25, minimum: 0.25 });
    expect(posQuantityRule(variant())).toEqual({ measured: false, step: 1, minimum: 1 });
  });

  const group = (over: Record<string, unknown> = {}) => ({
    id: 1,
    min_select: 0,
    max_select: 2 as number | null,
    is_required: false,
    modifiers: [
      { uuid: SAUCE, max_quantity: 2, is_available: true },
      { uuid: CHEESE, max_quantity: 1, is_available: true },
    ],
    ...over,
  });

  it('checks the least and the most of a modifier group', () => {
    expect(checkPosModifierGroup(group(), [])).toBeNull();
    expect(checkPosModifierGroup(group({ is_required: true }), [])).toBe('required');
    expect(checkPosModifierGroup(group({ min_select: 2 }), [{ id: SAUCE }])).toBe('too_few');
    expect(checkPosModifierGroup(group(), [{ id: SAUCE, quantity: 2 }, { id: CHEESE }])).toBe('too_many');
    expect(checkPosModifierGroup(group({ max_select: null }), [{ id: SAUCE, quantity: 2 }, { id: CHEESE }])).toBeNull();
    expect(checkPosModifierGroup(group(), [{ id: CHEESE, quantity: 2 }])).toBe('over_quantity');
    // A pick of another group is not this group's business
    expect(checkPosModifierGroup(group(), [{ id: 'dddddddd-0000-0000-0000-000000000001' }])).toBeNull();
  });

  it('refuses a stopped modifier, a stop-listed dish and a sold-out variant', () => {
    const stopped = group({ modifiers: [{ uuid: SAUCE, max_quantity: 1, is_available: false }] });
    expect(checkPosModifierGroup(stopped, [{ id: SAUCE }])).toBe('unavailable');

    const product = { is_available: true, modifier_groups: [group({ is_required: true })] };
    expect(canAddPosLine(product, variant(), 1, [{ id: SAUCE }])).toBe(true);
    expect(canAddPosLine(product, variant(), 1)).toBe(false);
    expect(canAddPosLine({ ...product, is_available: false }, variant(), 1, [{ id: SAUCE }])).toBe(false);
    expect(canAddPosLine(product, variant({ is_available: false }), 1, [{ id: SAUCE }])).toBe(false);
    expect(canAddPosLine(product, kg, 0.7, [{ id: SAUCE }])).toBe(false);
  });
});

describe('the floor and the waiter rule', () => {
  const table = (id: number, status: string, orders: { waiter: { id: number } | null }[] = []) => ({ id, name: `Stol ${id}`, status, orders });
  const floor = {
    branch_id: 2,
    halls: [
      { id: 1, name: 'Asosiy', tables: [table(1, 'occupied', [{ waiter: { id: 7 } }]), table(2, 'free'), table(3, 'occupied', [{ waiter: { id: 8 } }])] },
      { id: 2, name: 'VIP', tables: [table(4, 'reserved_soon'), table(5, 'occupied', [{ waiter: null }, { waiter: { id: 7 } }])] },
    ],
    untabled_orders: [],
  } as unknown as PosFloor;

  it('splits the places into mine, all and free', () => {
    const tabs = posFloorTabs(floor, 7);
    expect(tabs.all.map((place) => place.table.id)).toEqual([1, 2, 3, 4, 5]);
    expect(tabs.mine.map((place) => place.table.id)).toEqual([1, 5]);
    expect(tabs.mine[1]!.hall).toEqual({ id: 2, name: 'VIP' });
    // A place about to be taken by a booking is not offered as free
    expect(tabs.free.map((place) => place.table.id)).toEqual([2]);
  });

  it('lets a waiter change their own and unassigned orders only', () => {
    const waiter = { id: 7, role: 'waiter' };
    expect(canEditPosOrder({ waiter: { id: 7 } }, waiter)).toBe(true);
    expect(canEditPosOrder({ waiter: null }, waiter)).toBe(true);
    expect(canEditPosOrder({ waiter: { id: 8 } }, waiter)).toBe(false);
    expect(canEditPosOrder({ waiter: { id: 8 } }, { id: 1, role: 'manager' })).toBe(true);
  });
});
