import { act, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ackOrderAlert, fetchOrderAlerts, fetchPartnerBranches, type PartnerBranch } from '../api/partner';
import { FakePartner, type PartnerPerson } from '../test/fakePartner';
import { json, makeQueryClient, mockFetch, testApi, wrapperFor } from '../test/helpers';
import { partnerFixture } from '../test/partnerFixtures';
import { usePartnerApp, useSeenAlerts, useSilentBranches, type SeenOrder } from './partner';

const ALERTS = '/api/v1/staff/alerts';
const BOOTSTRAP = '/api/v1/staff/app/bootstrap';
const ALI: PartnerPerson = { id: 41, name: 'Ali Valiyev', role: 'owner', permissions: ['orders.view', 'orders.manage'], branchId: null };
const PAID: SeenOrder = { uuid: 'order-1', status: 'accepted', payment_status: 'paid', channel: 'telegram' };
const DOWN = () => json({ message: 'x' }, 503);

afterEach(() => vi.unstubAllGlobals());

// What is under way arrives, and the screen is drawn with it
const settle = (work: () => unknown = () => {}) =>
  act(async () => {
    await work();
    await new Promise((resolve) => setTimeout(resolve, 20));
  });

type Interfere = (key: string) => Response | undefined;

// The fake server behind fetch: `before` may answer instead of it, `after` once it has done its work (a lost answer)
function serve(fake: FakePartner, person: PartnerPerson = ALI) {
  const world: { person: PartnerPerson; before: Interfere; after: Interfere } = { person, before: () => undefined, after: () => undefined };
  const calls: string[] = [];
  const answer = async (request: Request) => {
    const url = new URL(request.url);
    const key = `${request.method} ${url.pathname}${url.search}`;
    calls.push(key);
    const early = world.before(key);
    if (early) return early;
    const reply = fake.handle({ method: request.method, path: url.pathname.replace('/api', ''), query: Object.fromEntries(url.searchParams) }, world.person)!;
    return world.after(key) ?? json(reply.body, reply.status);
  };
  const acks = Object.fromEntries(Array.from({ length: 9 }, (_, i) => [`POST ${ALERTS}/${5001 + i}/ack`, answer]));
  mockFetch({ [`GET ${ALERTS}`]: answer, [`GET ${BOOTSTRAP}`]: answer, ...acks });
  return Object.assign(world, { calls, count: (part: string) => calls.filter((call) => call.includes(part)).length });
}

function start(on = true) {
  const fake = new FakePartner(partnerFixture);
  fake.on = on;
  return fake;
}

type Board = Parameters<typeof useSeenAlerts>[0];
function openBoard(over: Partial<Board> = {}, queryClient = makeQueryClient()) {
  const initialProps: Board = { orders: [PAID], updatedAt: 1, permissions: ALI.permissions, ...over };
  const view = renderHook((props: Board) => useSeenAlerts(props), { initialProps, wrapper: wrapperFor(queryClient) });
  return { ...view, queryClient, props: initialProps };
}

describe('the answers of the contract', () => {
  it('are read as they were frozen', async () => {
    const answer = (name: string) => () => json(partnerFixture(name).response, partnerFixture(name).status);
    const { calls } = mockFetch({ [`GET ${ALERTS}`]: answer('alerts.list'), [`POST ${ALERTS}/5013/ack`]: answer('alerts.ack'), [`GET ${BOOTSTRAP}`]: answer('app.bootstrap') });
    const alerts = await fetchOrderAlerts(testApi(), 12);
    expect(alerts.map(({ id, kind, order_uuid }) => ({ id, kind, order_uuid }))).toEqual([
      { id: 5012, kind: 'accept', order_uuid: '5f0c7a52-8d1b-4a53-9a55-1c2f6f1a0001' },
      { id: 5013, kind: 'seen', order_uuid: '5f0c7a52-8d1b-4a53-9a55-1c2f6f1a0002' },
    ]);
    expect((await ackOrderAlert(testApi(), 5013)).acked_by).toEqual({ id: 41, name: 'Ali Valiyev' });
    expect(await fetchPartnerBranches(testApi())).toEqual(partnerFixture('app.bootstrap').response.data.branches);
    expect(calls.map((call) => `${call.method} ${new URL(call.url).pathname}${new URL(call.url).search}`)).toEqual([`GET ${ALERTS}?branch_id=12`, `POST ${ALERTS}/5013/ack`, `GET ${BOOTSTRAP}`]);
    expect(await calls[1]!.text()).toBe('');
  });
});

describe('a store without the partner app', () => {
  it('is asked one question, however often the board is read anew, and shows nothing', async () => {
    const fake = start(false);
    fake.addAlert({ order_uuid: PAID.uuid });
    const server = serve(fake);
    const { result, rerender, props } = openBoard();
    await waitFor(() => expect(server.calls).toHaveLength(1));
    for (let updatedAt = 2; updatedAt < 6; updatedAt++) {
      rerender({ ...props, updatedAt });
      await settle();
    }
    expect(result.current.of(PAID)).toBeNull();
    expect(server.calls).toEqual([`GET ${ALERTS}`]);
  });

  it('is asked nothing while no order could wait to be seen', () => {
    const server = serve(start(false));
    const orders: SeenOrder[] = [
      { ...PAID, status: 'new' },
      { ...PAID, status: 'preparing' },
      { ...PAID, payment_status: 'pending' },
      { ...PAID, channel: 'pos_hall' },
    ];
    openBoard({ orders });
    expect(server.calls).toEqual([]);
  });

  it('asks nothing for somebody without the right, and is off to somebody the server refuses', async () => {
    const fake = start();
    fake.addAlert({ order_uuid: PAID.uuid });
    const server = serve(fake, { ...ALI, permissions: ['orders.view'] });
    openBoard({ permissions: ['orders.view'] });
    expect(server.calls).toEqual([]);
    // Their permissions are not known on this screen: the server says it
    const { result } = openBoard({ permissions: null });
    await waitFor(() => expect(server.calls).toHaveLength(1));
    await settle();
    expect(result.current.of(PAID)).toBeNull();
    expect(server.calls).toHaveLength(1);
  });

  it('takes no failure for an answer', async () => {
    const server = serve(start());
    server.before = DOWN;
    const { result } = renderHook(() => usePartnerApp(null), { wrapper: wrapperFor(makeQueryClient()) });
    await waitFor(() => expect(result.current.failed).toBe(true), { timeout: 3000 });
    expect(result.current.on).toBeUndefined();
  });
});

describe('"Ko\'rdim"', () => {
  const ready = async (over: Partial<Board> = {}, person = ALI) => {
    const fake = start();
    const alert = fake.addAlert({ id: 5001, order_uuid: PAID.uuid });
    const server = serve(fake, person);
    const board = openBoard(over);
    await waitFor(() => expect(board.result.current.of(PAID)).toMatchObject({ state: 'waiting' }));
    const press = () => settle(() => board.result.current.see(board.result.current.of(PAID)!.alert));
    return { ...board, fake, alert, server, press, now: () => board.result.current.of(PAID) };
  };

  it('is offered for a paid order that waits to be seen, not for one that waits to be accepted', async () => {
    const { fake, result, server } = await ready();
    fake.addAlert({ order_uuid: 'order-2', kind: 'accept' });
    expect(result.current.of({ ...PAID, uuid: 'order-2' })).toBeNull();
    expect(result.current.of({ ...PAID, uuid: 'order-3' })).toBeNull();
    expect(server.calls).toEqual([`GET ${ALERTS}`, `GET ${ALERTS}`]);
  });

  it('pressed twice at once sends one request and says who saw it', async () => {
    const { result, server, now } = await ready();
    const { alert } = result.current.of(PAID)!;
    await settle(() => Promise.all([result.current.see(alert), result.current.see(alert)]));
    expect(server.count('/ack')).toBe(1);
    expect(now()).toMatchObject({ state: 'seen', by: 'Ali Valiyev' });
    await settle(() => result.current.see(alert));
    expect(server.count('/ack')).toBe(1);
  });

  it('pressed after somebody else says who was first', async () => {
    const { fake, alert, press, now } = await ready();
    fake.answerBy(alert, { id: 42, name: 'Dilnoza Karimova' });
    await press();
    expect(now()).toMatchObject({ state: 'seen', by: 'Dilnoza Karimova' });
  });

  it('whose answer was lost stays, also when the list has forgotten it, and the second press tells the same story', async () => {
    const { fake, server, press, now, rerender, props } = await ready();
    server.after = (key) => (key.includes('/ack') ? DOWN() : undefined);
    await press();
    expect(now()).toMatchObject({ state: 'unanswered' });
    const first = fake.alerts[0]!.answer;
    rerender({ ...props, updatedAt: 2 });
    await waitFor(() => expect(server.count(`GET ${ALERTS}`)).toBe(3));
    expect(now()).toMatchObject({ state: 'unanswered' });
    server.after = () => undefined;
    await press();
    expect(now()).toMatchObject({ state: 'seen', by: 'Ali Valiyev' });
    expect(fake.alerts[0]!.answer).toEqual(first);
  });

  it('is remembered by the next screen', async () => {
    const { press, queryClient, server } = await ready();
    await press();
    const other = openBoard({}, queryClient);
    expect(other.result.current.of(PAID)).toMatchObject({ state: 'seen', by: 'Ali Valiyev' });
    expect(server.count('/ack')).toBe(1);
  });

  it('is gone when the order moved on', async () => {
    const { result, press } = await ready();
    expect(result.current.of({ ...PAID, status: 'preparing' })).toBeNull();
    await press();
    expect(result.current.of({ ...PAID, status: 'preparing' })).toBeNull();
  });

  it('pressed on an order cancelled meanwhile, or an alert that is not there, says that it changed', async () => {
    const { fake, press, now } = await ready();
    fake.statusOf = () => 'canceled';
    await press();
    expect(now()).toMatchObject({ state: 'changed' });
    const other = await ready();
    other.fake.alerts = [];
    await other.press();
    expect(other.now()).toMatchObject({ state: 'changed' });
  });

  it('is taken away with the right or with the feature', async () => {
    const noRight = await ready();
    noRight.server.person = { ...ALI, permissions: [] };
    await noRight.press();
    expect(noRight.now()).toBeNull();
    const off = await ready();
    off.fake.on = false;
    off.rerender({ ...off.props, updatedAt: 2 });
    await waitFor(() => expect(off.now()).toBeNull());
    const { length } = off.server.calls;
    off.rerender({ ...off.props, updatedAt: 3 });
    await settle();
    expect(off.server.calls).toHaveLength(length);
  });

  it('follows the board: read once with it, again only when it was read anew, and never by itself', async () => {
    const { server, rerender, props, now, fake, alert } = await ready();
    const read = () => server.count(`GET ${ALERTS}`);
    const before = read();
    rerender({ ...props });
    await settle();
    expect(read()).toBe(before);
    fake.answerBy(alert, { id: 42, name: 'Dilnoza Karimova' });
    rerender({ ...props, updatedAt: 2 });
    await waitFor(() => expect(now()).toBeNull());
    expect(read()).toBe(before + 1);
  });

  it('is asked for the branch on the screen', async () => {
    const fake = start();
    fake.addAlert({ order_uuid: PAID.uuid, branch_id: 12 });
    const server = serve(fake);
    const { result } = openBoard({ branchId: 12 });
    await waitFor(() => expect(result.current.of(PAID)).not.toBeNull());
    expect(server.calls).toEqual([`GET ${ALERTS}`, `GET ${ALERTS}?branch_id=12`]);
  });
});

describe('the branches without a phone', () => {
  type Props = Parameters<typeof useSilentBranches>[0];
  const branches: PartnerBranch[] = [
    { id: 12, name: 'Chilonzor', status: 'active', alert_ready: false },
    { id: 13, name: 'Yunusobod', status: 'active', alert_ready: true },
    { id: 14, name: 'Sergeli', status: 'temporarily_closed', alert_ready: false },
  ];
  const open = (person: PartnerPerson, over: Partial<Props> = {}) => {
    const initialProps: Props = { role: person.role, permissions: person.permissions, updatedAt: 1, ...over };
    return { ...renderHook((props: Props) => useSilentBranches(props), { initialProps, wrapper: wrapperFor(makeQueryClient()) }), props: initialProps };
  };
  const names = (list: readonly { name: string }[]) => list.map((branch) => branch.name);

  it("are the open ones of the person's own scope", async () => {
    const fake = start();
    fake.branches = branches;
    const server = serve(fake);
    const owner = open(ALI);
    await waitFor(() => expect(names(owner.result.current)).toEqual(['Chilonzor']));
    server.person = { ...ALI, role: 'manager', branchId: 13 };
    const manager = open(server.person);
    await waitFor(() => expect(server.count(BOOTSTRAP)).toBe(2));
    expect(manager.result.current).toEqual([]);
  });

  it('are not asked about for somebody who can do nothing about it, nor in a store without the app', async () => {
    const fake = start();
    fake.branches = branches;
    const server = serve(fake);
    open({ ...ALI, role: 'cashier' });
    open({ ...ALI, permissions: ['orders.view'] });
    expect(server.calls).toEqual([]);
    fake.on = false;
    const { result, rerender, props } = open(ALI);
    await waitFor(() => expect(server.calls).toEqual([`GET ${ALERTS}`]));
    rerender({ ...props, updatedAt: 2 });
    await settle();
    expect(result.current).toEqual([]);
    expect(server.calls).toHaveLength(1);
  });

  it('go when a phone is ready: read again with the board while one is missing, rarely otherwise', async () => {
    vi.useFakeTimers({ toFake: ['Date'] });
    try {
      const fake = start();
      fake.branches = structuredClone(branches);
      const server = serve(fake);
      const { result, rerender, props } = open(ALI);
      await waitFor(() => expect(result.current).toHaveLength(1));
      fake.branches[0]!.alert_ready = true;
      // A burst of events is not a reason to ask
      rerender({ ...props, updatedAt: 2 });
      await settle();
      expect(server.count(BOOTSTRAP)).toBe(1);
      vi.setSystemTime(Date.now() + 15_000);
      rerender({ ...props, updatedAt: 3 });
      await waitFor(() => expect(result.current).toEqual([]));
      expect(server.count(BOOTSTRAP)).toBe(2);
      vi.setSystemTime(Date.now() + 60_000);
      rerender({ ...props, updatedAt: 4 });
      await settle();
      expect(server.count(BOOTSTRAP)).toBe(2);
      vi.setSystemTime(Date.now() + 5 * 60_000);
      rerender({ ...props, updatedAt: 5 });
      await waitFor(() => expect(server.count(BOOTSTRAP)).toBe(3));
    } finally {
      vi.useRealTimers();
    }
  });
});
