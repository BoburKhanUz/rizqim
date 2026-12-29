import { act, renderHook, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { CashMove } from '../api/courierCash';
import { courierFixture } from '../test/courierFixtures';
import { FakeDispatch } from '../test/fakeDispatch';
import { json, makeQueryClient, testApi, wrapperFor } from '../test/helpers';
import { CashMoveUnansweredError, sendCashMove, useCashMove, useOpenCashMoves } from './courierCash';

// Money of a courier whose answer was lost: whatever happens in between, it is booked once. The server is the shared fake, which
// writes first and then loses the answer; like the real one it knows a key for a day, and the key of a hand-over for ever.

const PERSON = { id: 3, name: 'Aziz Karimov', permissions: ['courier_cash.manage', 'staff.manage'], branchId: null };
const AZIZ = '3:1';
const MOVES: Array<[string, CashMove, string]> = [
  ['receive', { kind: 'receive', amount: '50000.00' }, '150000.00'],
  ['payout', { kind: 'payout', amount: '50000.00' }, '-150000.00'],
  ['shortage', { kind: 'shortage', amount: '50000.00', reason: 'Egasi qarori' }, '150000.00'],
  ['charge', { kind: 'charge', amount: '50000.00', reason: "Ovqat yo'qoldi" }, '250000.00'],
];
const RECEIVE = MOVES[0]![1];
const DAY = 24 * 60 * 60_000;

let fake: FakeDispatch;
// What the next writes come to: 'lose' books and says nothing, a Response is given instead of asking the server
let next: Array<'lose' | (() => Response)>;
let keys: (string | null)[];
let person: string | null;
const api = () => testApi(() => person);
const refusal = (status: number, reason?: string) => () => json({ success: false, message: 'x', data: reason ? { reason } : [] }, status);
const send = (move: CashMove, client = makeQueryClient()) => sendCashMove(client, api(), 41, move);
const mount = (kind: CashMove['kind'], client = makeQueryClient(), orderUuid?: string) => renderHook(() => useCashMove(41, kind, orderUuid), { wrapper: wrapperFor(client, api()) });
const balance = () => (fake.account(41).balance / 100).toFixed(2);
const later = (ms: number) => vi.setSystemTime(Date.now() + ms);

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  localStorage.clear();
  fake = new FakeDispatch(courierFixture);
  Object.assign(fake, { on: true, cash: true });
  fake.addCourier(41, 'Sardor Aliyev');
  fake.book(41, 'collected', '200000.00');
  next = [];
  keys = [];
  person = AZIZ;
  vi.stubGlobal('fetch', async (request: Request) => {
    const url = new URL(request.url);
    const write = request.method !== 'GET';
    if (write) keys.push(request.headers.get('Idempotency-Key'));
    const outcome = write ? next.shift() : undefined;
    if (typeof outcome === 'function') return outcome();
    const text = write ? await request.text() : '';
    const reply = fake.handle({ method: request.method, path: url.pathname.replace('/api', ''), query: Object.fromEntries(url.searchParams), body: text ? JSON.parse(text) : null, idempotencyKey: request.headers.get('Idempotency-Key') }, PERSON) ?? { status: 404, body: {} };
    if (outcome === 'lose') throw new TypeError('Failed to fetch');
    return json(reply.body, reply.status);
  });
});
afterEach(() => {
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
  vi.useRealTimers();
});

const once = () => expect(new Set(keys).size).toBe(1);

describe.each(MOVES)('a lost answer (%s)', (kind, move, after) => {
  beforeEach(() => {
    if (kind === 'payout') fake.book(41, 'handover', '-400000.00');
    next = ['lose'];
  });

  it('is booked once however long it takes to send it again', async () => {
    const client = makeQueryClient();
    await expect(send(move, client)).rejects.toThrow(TypeError);
    later(6 * 60_000);
    await expect(send({ ...move, amount: '10000.00' } as CashMove, client)).rejects.toThrow(CashMoveUnansweredError);
    await send(move, client);
    once();
    expect(balance()).toBe(after);
  });

  it('is known after a reload, and is the only one the dialog has', async () => {
    await expect(send(move)).rejects.toThrow();
    later(DAY / 2);
    const { result } = mount(move.kind);
    expect(result.current.lost).toEqual(move);
    // Whatever the form would say
    await act(() => result.current.mutateAsync({ ...move, amount: '10000.00' } as CashMove).then((answer) => expect(answer).toMatchObject({ balance: after, move })));
    once();
    expect(balance()).toBe(after);
    // Settled: the next one is another movement
    expect(mount(move.kind).result.current.lost).toBeNull();
    expect(localStorage).toHaveLength(0);
  });

  it.each([
    ['the session ended', refusal(401)],
    ['the right was taken away', refusal(403)],
    ['the app was off', refusal(403, 'courier_app_off')],
    ['the server did not have the route', refusal(501, 'not_implemented')],
    ['the account was busy', refusal(409, 'busy')],
    ['a proxy had no such page', refusal(404)],
  ])('stays open when %s', async (_, refused) => {
    const client = makeQueryClient();
    next = ['lose', refused, refused];
    await expect(send(move, client)).rejects.toThrow();
    await expect(send(move, client)).rejects.toThrow();
    later(6 * 60_000);
    await expect(send(move)).rejects.toThrow();
    expect(mount(move.kind).result.current.lost).toEqual(move);
    await expect(send({ ...move, amount: '10000.00' } as CashMove, client)).rejects.toThrow(CashMoveUnansweredError);
    await send(move, client);
    once();
    expect(balance()).toBe(after);
  });
});

it('a debt is not written twice after the server forgot the key: its history is read first', async () => {
  for (const [, move] of MOVES.slice(2)) {
    next = ['lose'];
    await expect(send(move)).rejects.toThrow();
    const written = fake.account(41).balance;
    later(2 * DAY);
    keys = [];
    // The server knows the key no more
    expect(await sendCashMove(makeQueryClient(), api(), 41, move)).toMatchObject({ balance: (written / 100).toFixed(2) });
    expect(keys).toEqual([]);
    expect(fake.account(41).balance).toBe(written);
    expect(mount(move.kind).result.current.lost).toBeNull();
    // Never written: it is sent
    next = [() => { throw new TypeError('Failed to fetch'); }];
    await expect(send(move)).rejects.toThrow();
    later(2 * DAY);
    await send(move);
    expect(fake.account(41).balance).not.toBe(written);
    fake.book(41, 'adjustment', ((20_000_000 - fake.account(41).balance) / 100).toFixed(2));
  }
});

describe('who it belongs to', () => {
  beforeEach(() => void (next = ['lose']));

  it('is there again when the person signs in again, and nobody else sees or sends it', async () => {
    const client = makeQueryClient();
    await expect(send(RECEIVE, client)).rejects.toThrow();
    for (const other of ['4:1', '3:2', null]) {
      person = other;
      expect(mount('receive', client).result.current.lost).toBeNull();
      expect(mount('receive').result.current.lost).toBeNull();
    }
    person = AZIZ;
    expect(mount('receive', client).result.current.lost).toEqual(RECEIVE);
    expect(mount('receive').result.current.lost).toEqual(RECEIVE);
  });

  it('is one per courier and kind; a transfer is one per order, which the server books once', async () => {
    await expect(send(RECEIVE)).rejects.toThrow();
    expect(mount('payout').result.current.lost).toBeNull();
    expect(renderHook(() => useCashMove(42, 'receive'), { wrapper: wrapperFor(makeQueryClient(), api()) }).result.current.lost).toBeNull();
    next = ['lose', 'lose'];
    await expect(send({ kind: 'charge', amount: '1000.00', reason: 'abc', orderUuid: 'o-1' })).rejects.toThrow();
    expect(mount('charge').result.current.lost).toMatchObject({ orderUuid: 'o-1' });
    await expect(send({ kind: 'non_cash', orderUuid: 'o-1', note: 'abc' })).rejects.toThrow();
    expect(mount('non_cash', undefined, 'o-1').result.current.lost).toMatchObject({ orderUuid: 'o-1' });
    expect(mount('non_cash', undefined, 'o-2').result.current.lost).toBeNull();
  });

  it('keeps no names: the courier by number, the movement, its key and the time', async () => {
    await expect(send(RECEIVE)).rejects.toThrow();
    expect(localStorage).toHaveLength(1);
    expect(JSON.parse(localStorage.getItem(localStorage.key(0)!)!)).toEqual({ move: RECEIVE, key: keys[0], at: expect.any(Number) });
  });
});

it('a page is told which kinds are open, so that they can be settled when the account has nothing left to take', async () => {
  const { result: open } = renderHook(() => useOpenCashMoves(41), { wrapper: wrapperFor(makeQueryClient(), api()) });
  expect(open.current).toEqual([]);
  next = ['lose'];
  await act(() => send(RECEIVE).then(() => expect.unreachable(), () => undefined));
  expect(open.current).toEqual(['receive']);
  await act(() => send(RECEIVE).then(() => undefined));
  expect(open.current).toEqual([]);
  // From another tab
  localStorage.setItem('rizqim-courier-cash:3:1:41:charge', JSON.stringify({ move: MOVES[3]![1], key: 'k', at: Date.now() }));
  act(() => void window.dispatchEvent(new StorageEvent('storage')));
  expect(open.current).toEqual(['charge']);
});

describe('two tabs', () => {
  it('the second offers what the first one lost, also in a dialog that was open before', async () => {
    const second = mount('receive');
    next = ['lose'];
    await expect(send(RECEIVE)).rejects.toThrow();
    await act(() => result(second).mutateAsync({ kind: 'receive', amount: '10000.00' }).then(() => expect.unreachable(), (error) => expect(error).toBeInstanceOf(CashMoveUnansweredError)));
    await waitFor(() => expect(result(second).lost).toEqual(RECEIVE));
    expect(keys).toHaveLength(1);
    await act(() => result(second).mutateAsync(RECEIVE).then(() => undefined));
    once();
    expect(balance()).toBe('150000.00');
  });

  it('what one tab settled, the other sends with the same key or not at all', async () => {
    const first = makeQueryClient();
    next = ['lose'];
    const open = mount('receive', first);
    await act(() => result(open).mutateAsync(RECEIVE).then(() => expect.unreachable(), () => undefined));
    await waitFor(() => expect(result(open).lost).toEqual(RECEIVE));
    await send(RECEIVE);
    // A dialog opened now starts anew; the one still open repeats the answered movement
    expect(mount('receive', first).result.current.lost).toBeNull();
    await act(() => result(open).mutateAsync(RECEIVE).then(() => undefined));
    once();
    expect(balance()).toBe('150000.00');
    await send(RECEIVE, first);
    expect(balance()).toBe('100000.00');
  });
});
const result = <T,>(hook: { result: { current: T } }): T => hook.result.current;

it.each([
  ['blocked', () => vi.spyOn(window, 'localStorage', 'get').mockImplementation(() => { throw new DOMException('denied', 'SecurityError'); })],
  ['full', () => vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new DOMException('full', 'QuotaExceededError'); })],
])('without a storage (%s) the page itself remembers', async (_, breakIt) => {
  breakIt();
  next = ['lose', refusal(401)];
  const client = makeQueryClient();
  await expect(send(RECEIVE, client)).rejects.toThrow();
  later(DAY);
  expect(mount('receive', client).result.current.lost).toEqual(RECEIVE);
  await expect(send(RECEIVE, client)).rejects.toThrow();
  await send(RECEIVE, client);
  once();
  expect(balance()).toBe('150000.00');
});

it('a storage somebody else wrote into is not taken for a movement', async () => {
  next = ['lose'];
  await expect(send(RECEIVE)).rejects.toThrow();
  const name = localStorage.key(0)!;
  for (const broken of ['', '{', 'null', '{"move":{"kind":"payout","amount":"1.00"},"key":"k","at":1}', '{"move":{"kind":"receive"},"key":"k","at":1}', '{"move":{"kind":"receive","amount":"1.00"},"at":1}']) {
    localStorage.setItem(name, broken);
    expect(mount('receive').result.current.lost).toBeNull();
  }
});
