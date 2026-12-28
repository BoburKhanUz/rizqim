import { act, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { MenuBranch } from '../api/menuAdmin';
import { canPause, hasPauses } from '../api/pause';
import { FakePartner, type PartnerPerson } from '../test/fakePartner';
import { json, makeQueryClient, mockFetch, ok, wrapperFor } from '../test/helpers';
import { partnerFixture } from '../test/partnerFixtures';
import { boardKeys, useBranchList } from './board';
import { useUpdateBranch } from './management';
import { menuAdminKeys, useMenuBranches } from './menuAdmin';
import { PAUSE_READ_MS, useBranchPause, usePausedBranches, useServerNow } from './pause';

const BRANCHES = '/api/v1/owner/branches';
const ALI: PartnerPerson = { id: 41, name: 'Ali Valiyev', role: 'owner', permissions: ['orders.manage', 'branches.manage'], branchId: null };
const NOW = '2027-01-15T08:00:00.000Z';

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

type Interfere = (key: string) => Response | Promise<Response> | undefined;

// The fake server behind fetch. `after`: once it has done its work (a lost answer)
function serve({ on = true, person = ALI } = {}) {
  const fake = new FakePartner(partnerFixture);
  fake.on = on;
  fake.setTime(NOW);
  fake.premises = (partnerFixture('branches.list').response.data as unknown as MenuBranch[]).map((branch) => ({ ...branch, status: 'active', is_open_now: true, pause: undefined }));
  const world: { after: Interfere } = { after: () => undefined };
  const calls: string[] = [];
  const answer = async (request: Request) => {
    const { pathname: path } = new URL(request.url);
    const key = `${request.method} ${path}`;
    calls.push(key);
    const text = await request.text();
    const body = text === '' ? null : JSON.parse(text);
    if (key === `GET ${BRANCHES}`) {
      const now = json({ success: true, message: '', data: fake.premises.map((branch) => fake.shownBranch(branch)) });
      return world.after(key) ?? now;
    }
    if (request.method === 'PATCH') {
      const branch = fake.premises.find((one) => path.endsWith(`/${one.id}`))!;
      fake.changeBranch(branch, body);
      return world.after(key) ?? ok(fake.shownBranch(branch));
    }
    const reply = fake.handle({ method: request.method, path: path.replace('/api', ''), query: {}, body }, person)!;
    return world.after(key) ?? json(reply.body, reply.status);
  };
  const routes = [`GET ${BRANCHES}`, `PATCH ${BRANCHES}/12`, `POST ${BRANCHES}/12/pause`, `DELETE ${BRANCHES}/12/pause`, 'GET /api/v1/staff/alerts'];
  mockFetch(Object.fromEntries(routes.map((route) => [route, answer])));
  return Object.assign(world, { fake, calls, count: (key: string) => calls.filter((call) => call === key).length, chilonzor: fake.premises[0]! });
}

// Both lists of branches are on screen, as on the panel's branch page
async function open(options?: Parameters<typeof serve>[0]) {
  const server = serve(options);
  const queryClient = makeQueryClient();
  const view = renderHook(() => ({ page: useMenuBranches(), picker: useBranchList(), pause: useBranchPause(), change: useUpdateBranch() }), { wrapper: wrapperFor(queryClient) });
  await waitFor(() => expect(view.result.current.page.isSuccess && view.result.current.picker.isSuccess).toBe(true));
  const held = () => [menuAdminKeys.branches, boardKeys.branches].map((key) => queryClient.getQueryData<MenuBranch[]>(key)![0]!.pause);
  const press = async (length: 15 | 30 | 60 | 120 | 'until_close' | null) => {
    let outcome: Awaited<ReturnType<typeof view.result.current.pause.mutateAsync>>;
    await act(async () => void (outcome = await view.result.current.pause.mutateAsync({ branchId: 12, length })));
    return outcome!;
  };
  return { ...view, ...server, server, queryClient, held, press };
}

const UNTIL_1330 = { until: expect.stringMatching(/^2027-01-15T08:30:0/) };

describe('whether a branch can be paused', () => {
  const branch = (over: Partial<MenuBranch>) => ({ ...(partnerFixture('branches.list').response.data as unknown as MenuBranch[])[1]!, ...over });
  it('goes by what the server says of it', () => {
    expect(canPause(branch({}))).toBe(true);
    expect(canPause(branch({ status: 'temporarily_closed', pause: { until: NOW } }))).toBe(true);
    expect(canPause(branch({ status: 'temporarily_closed' }))).toBe(false);
    expect(canPause(branch({ is_active: false }))).toBe(false);
    expect(canPause(branch({ pause: undefined }))).toBe(false);
    expect(hasPauses([branch({ pause: undefined })])).toBe(false);
    expect(hasPauses([branch({})])).toBe(true);
  });
});

describe('a pause', () => {
  it('is started and ended, and every screen of the device shows it at once', async () => {
    const { press, held, chilonzor } = await open();
    expect(await press(30)).toMatchObject({ kind: 'done', answer: { branch_id: 12, status: 'temporarily_closed', pause: UNTIL_1330 } });
    expect(held()).toEqual([UNTIL_1330, UNTIL_1330]);
    expect(await press('until_close')).toMatchObject({ kind: 'done', answer: { pause: { until: '2027-01-15T18:00:00.000Z' } } });
    expect(chilonzor.pause).toEqual({ until: '2027-01-15T18:00:00.000Z' });
    expect(await press(null)).toMatchObject({ kind: 'done', answer: { status: 'active', pause: null } });
    expect(held()).toEqual([null, null]);
  });

  it('refused changes nothing, and the branches are read again', async () => {
    const { press, held, chilonzor, count } = await open();
    chilonzor.status = 'temporarily_closed';
    const reads = count(`GET ${BRANCHES}`);
    expect(await press(30)).toMatchObject({ kind: 'refused', error: { status: 409, reason: 'branch_not_open' } });
    await waitFor(() => expect(count(`GET ${BRANCHES}`)).toBeGreaterThan(reads));
    expect(held()).toEqual([null, null]);
  });

  it('whose answer was lost is read, not guessed: made', async () => {
    const { press, held, server, count } = await open();
    server.after = (key) => (key.startsWith('POST') ? Promise.reject(new TypeError('network')) : undefined);
    expect(await press(30)).toMatchObject({ kind: 'unanswered', branch: { id: 12, pause: UNTIL_1330 } });
    expect(held()).toEqual([UNTIL_1330, UNTIL_1330]);
    expect(count(`POST ${BRANCHES}/12/pause`)).toBe(1);
  });

  it('whose answer was lost is read, not guessed: not made, or not known', async () => {
    const { press, server, chilonzor } = await open();
    server.after = (key) => {
      if (!key.startsWith('POST')) return undefined;
      server.fake.changeBranch(chilonzor, { status: 'active' });
      return json({ message: 'x' }, 502);
    };
    expect(await press(30)).toMatchObject({ kind: 'unanswered', branch: { id: 12, pause: null } });
    server.after = () => Promise.reject(new TypeError('network'));
    expect(await press(30)).toEqual({ kind: 'unanswered', branch: undefined });
  });

  it('is not put back by a read that began before it, also on a screen that has been left', async () => {
    const { fake } = serve();
    const queryClient = makeQueryClient();
    const old = fake.premises.map((branch) => fake.shownBranch(branch)) as MenuBranch[];
    const { result } = renderHook(() => useBranchPause(), { wrapper: wrapperFor(queryClient) });
    queryClient.setQueryData(menuAdminKeys.branches, old);
    let release = () => {};
    const read = queryClient.fetchQuery({ queryKey: menuAdminKeys.branches, queryFn: () => new Promise<MenuBranch[]>((resolve) => (release = () => resolve(old))) }).catch(() => undefined);
    await act(async () => void (await result.current.mutateAsync({ branchId: 12, length: 30 })));
    release();
    await read;
    expect(queryClient.getQueryData<MenuBranch[]>(menuAdminKeys.branches)![0]!.pause).toEqual(UNTIL_1330);
  });
});

describe('a status changed by hand', () => {
  it('ends the pause, and no screen shows the old one even if the lists cannot be read again', async () => {
    const { press, held, server, result } = await open();
    await press(30);
    server.after = (key) => (key.startsWith('GET') ? json({ message: 'x' }, 503) : undefined);
    await act(async () => void (await result.current.change.mutateAsync({ id: 12, input: { status: 'inactive' } })));
    expect(held()).toEqual([null, null]);
  });

  it('without an answer is read again', async () => {
    const { press, held, server, result } = await open();
    await press(30);
    server.after = (key) => (key.startsWith('PATCH') ? Promise.reject(new TypeError('network')) : undefined);
    await act(async () => void (await result.current.change.mutateAsync({ id: 12, input: { status: 'active' } }).catch(() => undefined)));
    await waitFor(() => expect(held()).toEqual([null, null]));
  });

  it('in a store without the partner app reads what it read before, and no more', async () => {
    const { result, calls, held } = await open({ on: false });
    expect(held()).toEqual([undefined, undefined]);
    calls.length = 0;
    await act(async () => void (await result.current.change.mutateAsync({ id: 12, input: { status: 'inactive' } })));
    await waitFor(() => expect(calls).toHaveLength(2));
    expect(calls).toEqual([`PATCH ${BRANCHES}/12`, `GET ${BRANCHES}`]);
  });
});

describe('the time at the server', () => {
  it('is asked for, and is not this device\'s', async () => {
    const { calls } = serve();
    const { result } = renderHook(() => useServerNow(ALI.permissions), { wrapper: wrapperFor(makeQueryClient()) });
    expect(result.current).toBeNull();
    await waitFor(() => expect(Math.abs(result.current! - Date.parse(NOW))).toBeLessThan(5_000));
    expect(calls).toEqual(['GET /api/v1/staff/alerts']);
  });

  it('is not known to somebody the server would refuse, who is not asked about', async () => {
    const { calls } = serve();
    const { result } = renderHook(() => useServerNow(['branches.manage']), { wrapper: wrapperFor(makeQueryClient()) });
    expect(result.current).toBeNull();
    expect(calls).toEqual([]);
  });
});

describe('the paused branches of the board', () => {
  const board = (queryClient = makeQueryClient()) => {
    const view = renderHook(
      ({ updatedAt }) => {
        const { data = [] } = useBranchList({ staleTime: Infinity });
        return usePausedBranches(data, updatedAt);
      },
      { initialProps: { updatedAt: 1 }, wrapper: wrapperFor(queryClient) },
    );
    return { ...view, queryClient, names: () => view.result.current.branches.map((branch) => branch.name) };
  };
  const wait = (ms: number) => act(async () => void (await vi.advanceTimersByTimeAsync(ms)));

  it('follow the reads of the orders until one is paused, and are read by themselves while it is', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const { fake, calls, chilonzor } = serve();
    const { names, rerender } = board();
    await wait(100);
    expect(calls).toHaveLength(1);
    rerender({ updatedAt: 2 });
    await wait(PAUSE_READ_MS * 3);
    expect(calls).toHaveLength(1);

    // A colleague pauses it on the phone
    fake.handle({ method: 'POST', path: '/v1/owner/branches/12/pause', query: {}, body: { minutes: 15 } }, ALI);
    rerender({ updatedAt: 3 });
    await wait(100);
    expect(names()).toEqual(['Chilonzor']);
    fake.changeBranch(chilonzor, { status: 'active' });
    await wait(PAUSE_READ_MS + 100);
    expect(names()).toEqual([]);
  });

  it('say that they may be old when they could not be read again', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const server = serve();
    server.fake.handle({ method: 'POST', path: '/v1/owner/branches/12/pause', query: {}, body: { minutes: 15 } }, ALI);
    const { result, names } = board();
    await wait(100);
    expect(result.current.stale).toBe(false);
    server.after = () => json({ message: 'x' }, 503);
    await wait(PAUSE_READ_MS + 100);
    expect(names()).toEqual(['Chilonzor']);
    expect(result.current.stale).toBe(true);
  });

  it('are nobody\'s business in a store without the partner app: nothing is asked', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const { calls } = serve({ on: false });
    const { names, rerender } = board();
    await wait(100);
    for (let updatedAt = 2; updatedAt < 6; updatedAt++) {
      rerender({ updatedAt });
      await wait(PAUSE_READ_MS);
    }
    expect(names()).toEqual([]);
    expect(calls).toEqual([`GET ${BRANCHES}`]);
  });
});
