import { describe, expect, it } from 'vitest';
import unauthenticated from '../../../../../../packages/api-spec/fixtures/customer/error.401.json';
import known from '../../../../../../packages/api-spec/fixtures/customer/verify.200.known.json';
import { createFakeSessionBridge } from './fakeSessionBridge';

const json = (status: number, body: unknown, headers: Record<string, string> = {}) => new Response(JSON.stringify(body), { status, headers });
const pair = (n: number) => ({ ...known, data: { ...known.data, token: `access-${n}`, refresh_token: `kept-${n}` } });

function setUp(...answers: Array<Response | Promise<Response> | Error>) {
  const calls: Array<{ url: string; body: Record<string, unknown> }> = [];
  const send = (url: string, init: RequestInit) => {
    calls.push({ url, body: JSON.parse(String(init.body)) as Record<string, unknown> });
    const next = answers.shift();
    return next === undefined || next instanceof Error ? Promise.reject(next ?? new Error('no answer left')) : Promise.resolve(next);
  };
  const bridge = createFakeSessionBridge({ baseUrl: 'https://api.test', send: send as unknown as typeof fetch });
  return { bridge, bodies: () => calls };
}

describe('the stand-in for the session plugin', () => {
  it('signs in and never hands out the refresh token', async () => {
    const { bridge, bodies } = setUp(json(200, pair(1)));
    const answer = await bridge.verify({ phone: '+998901234567', code: '123456' });
    expect(answer).toMatchObject({ status: 200, data: { token: 'access-1' } });
    expect(JSON.stringify([answer, await bridge.current()])).not.toMatch(/kept-1|refresh_token/);
    expect(bodies()[0]).toMatchObject({ url: 'https://api.test/auth/phone/verify', body: { phone: '+998901234567', code: '123456', device: { type: 'customer_mobile' } } });
  });

  it('renews once for everyone who asks meanwhile, with the newest refresh token each time', async () => {
    const { bridge, bodies } = setUp(json(200, pair(1)), json(200, pair(2)), json(200, pair(3)));
    await bridge.verify({ phone: 'p', code: 'c' });
    const both = await Promise.all([bridge.refresh(), bridge.refresh()]);
    expect(both[0]).toEqual(both[1]);
    expect(JSON.stringify(both)).not.toContain('kept');
    await bridge.refresh();
    expect(bodies().slice(1).map(({ body }) => body.refresh_token)).toEqual(['kept-1', 'kept-2']);
    // The device as the server names it, not the install id of `verify`
    expect(bodies().slice(1).map(({ body }) => body.device_uuid)).toEqual([known.data.device.uuid, known.data.device.uuid]);
    expect((bodies()[0].body.device as { uuid: string }).uuid).not.toBe(known.data.device.uuid);
    expect((await bridge.device()).sessionDevice).toBe(known.data.device.uuid);
  });

  it('keeps the session when nobody answers, and forgets it on a refusal', async () => {
    const { bridge } = setUp(json(200, pair(1)), new Error('offline'), json(503, {}), json(401, { data: { reason: 'refresh_expired' } }));
    await bridge.verify({ phone: 'p', code: 'c' });
    await bridge.store.set('person', '{}');
    expect(await bridge.refresh()).toEqual({ state: 'unavailable', status: 0 });
    expect(await bridge.refresh()).toEqual({ state: 'unavailable', status: 503 });
    expect(await bridge.current()).not.toBeNull();
    expect(await bridge.refresh()).toEqual({ state: 'ended', reason: 'refresh_expired' });
    expect(await bridge.current()).toBeNull();
    // What the page stored is the page's to forget: the same person may come back to it
    expect(await bridge.store.get('person')).toBe('{}');
  });

  it('empties the store for another person, and at a sign-out', async () => {
    const other = { ...pair(2), data: { ...pair(2).data, user: { ...known.data.user, id: 2000 } } };
    const { bridge } = setUp(json(200, pair(1)), json(401, { data: { reason: 'refresh_invalid' } }), json(200, pair(1)), json(200, other), json(200, {}));
    await bridge.verify({ phone: 'p', code: 'c' });
    await bridge.store.set('a', '1');
    await bridge.refresh();
    await bridge.verify({ phone: 'p', code: 'c' });
    expect(await bridge.store.get('a')).toBe('1');
    await bridge.verify({ phone: 'q', code: 'c' });
    expect(await bridge.store.get('a')).toBeNull();
    await bridge.store.set('a', '2');
    await bridge.signOut();
    expect(await bridge.store.get('a')).toBeNull();
    expect((await bridge.device()).sessionDevice).toBeNull();
  });

  it('signs out with the refresh token a running renewal brings', async () => {
    const { bridge, bodies } = setUp(json(200, pair(1)), json(200, pair(2)), json(200, {}));
    await bridge.verify({ phone: 'p', code: 'c' });
    const renewing = bridge.refresh();
    expect(await bridge.signOut()).toEqual({ told: true });
    await renewing;
    expect(bodies()[2]).toEqual({ url: 'https://api.test/auth/logout', body: { refresh_token: 'kept-2' } });
    expect(await bridge.current()).toBeNull();
  });

  it('forgets the session at once when the server cannot be told', async () => {
    const { bridge } = setUp(json(200, pair(1)), new Error('offline'));
    await bridge.verify({ phone: 'p', code: 'c' });
    expect(await bridge.signOut()).toEqual({ told: false });
    expect(await bridge.current()).toBeNull();
  });

  it('a 401 or 403 without the server’s reason does not end the session', async () => {
    const { bridge } = setUp(json(200, pair(1)), json(401, {}), json(401, { message: 'Unauthenticated.' }), json(403, {}));
    await bridge.verify({ phone: 'p', code: 'c' });
    for (const status of [401, 401, 403]) expect(await bridge.refresh()).toEqual({ state: 'unavailable', status });
    expect(await bridge.current()).not.toBeNull();
  });

  it('an erased account leaves nothing', async () => {
    const { bridge } = setUp(json(200, pair(1)), json(401, { data: { reason: 'account_erased' } }));
    await bridge.verify({ phone: 'p', code: 'c' });
    await bridge.store.set('checkout-attempt:7', '{}');
    expect(await bridge.refresh()).toEqual({ state: 'ended', reason: 'account_erased' });
    expect(await bridge.store.get('checkout-attempt:7')).toBeNull();
  });

  it.each([
    [200, {}, true],
    [401, unauthenticated, true],
    [401, { data: { reason: 'refresh_invalid' } }, true],
    [401, {}, false],
    [401, { message: 'Login to the network' }, false],
    [404, {}, false],
    [503, {}, false],
  ])('a sign-out answered with %s %o was heard: %s', async (status, body, told) => {
    const { bridge } = setUp(json(200, pair(1)), json(status, body));
    await bridge.verify({ phone: 'p', code: 'c' });
    expect(await bridge.signOut()).toEqual({ told });
  });

  it('is signed out while a renewal still hangs, and nobody gets the new token', async () => {
    let answer: (response: Response) => void = () => {};
    const { bridge, bodies } = setUp(json(200, pair(1)), new Promise<Response>((resolve) => (answer = resolve)), json(200, {}));
    await bridge.verify({ phone: 'p', code: 'c' });
    await bridge.store.set('a', '1');
    const renewing = bridge.refresh();
    const leaving = bridge.signOut();
    expect(await bridge.current()).toBeNull();
    expect((await bridge.device()).sessionDevice).toBeNull();
    expect(await bridge.store.get('a')).toBeNull();
    answer(json(200, pair(2)));
    expect(await renewing).toEqual({ state: 'ended', reason: null });
    expect(await leaving).toEqual({ told: true });
    expect(bodies()[2].body).toEqual({ refresh_token: 'kept-2' });
  });

  const other = { ...pair(2), data: { ...pair(2).data, user: { ...known.data.user, id: 2000 } } };

  it('a sign-out during a sign-in ends the one who was there, not the one who comes', async () => {
    let answer: (response: Response) => void = () => {};
    const { bridge, bodies } = setUp(json(200, pair(1)), new Promise<Response>((resolve) => (answer = resolve)), json(200, {}));
    await bridge.verify({ phone: 'p', code: 'c' });
    const step = bridge.verify({ phone: 'q', code: 'c' });
    const leaving = bridge.signOut();
    expect(await bridge.current()).toBeNull();
    answer(json(200, other));
    expect(await step).toMatchObject({ status: 200, data: { token: 'access-2' } });
    expect(await leaving).toEqual({ told: true });
    expect(bodies()[2].body).toEqual({ refresh_token: 'kept-1' });
    expect((await bridge.current())?.accessToken).toBe('access-2');
  });

  it('a sign-out behind a renewal does not end whoever signs in meanwhile either', async () => {
    let answer: (response: Response) => void = () => {};
    const { bridge, bodies } = setUp(json(200, pair(1)), new Promise<Response>((resolve) => (answer = resolve)), json(200, other), json(200, {}));
    await bridge.verify({ phone: 'p', code: 'c' });
    const renewing = bridge.refresh();
    const leaving = bridge.signOut();
    await bridge.verify({ phone: 'q', code: 'c' });
    await bridge.store.set('a', '2');
    answer(json(200, pair(3)));
    expect(await renewing).toEqual({ state: 'ended', reason: null });
    expect(await leaving).toEqual({ told: true });
    expect(bodies()[3].body).toEqual({ refresh_token: 'kept-3' });
    expect((await bridge.current())?.accessToken).toBe('access-2');
    expect(await bridge.store.get('a')).toBe('2');
  });

  it('a renewal refused after somebody else has signed in is not theirs', async () => {
    let answer: (response: Response) => void = () => {};
    const { bridge } = setUp(json(200, pair(1)), new Promise<Response>((resolve) => (answer = resolve)), json(200, other));
    await bridge.verify({ phone: 'p', code: 'c' });
    const renewing = bridge.refresh();
    await bridge.verify({ phone: 'q', code: 'c' });
    answer(json(401, { message: '', data: { reason: 'account_erased' } }));
    expect(await renewing).toEqual({ state: 'ended', reason: null });
    expect((await bridge.current())?.accessToken).toBe('access-2');
  });

  it('a sign-out with nobody signed in leaves the sign-in that is on its way alone', async () => {
    let answer: (response: Response) => void = () => {};
    const { bridge, bodies } = setUp(new Promise<Response>((resolve) => (answer = resolve)));
    const step = bridge.verify({ phone: 'p', code: 'c' });
    expect(await bridge.signOut()).toEqual({ told: true });
    answer(json(200, pair(1)));
    expect((await step).status).toBe(200);
    expect((await bridge.current())?.accessToken).toBe('access-1');
    expect(bodies()).toHaveLength(1);
  });

  it('says how long to wait', async () => {
    const { bridge } = setUp(json(429, { message: 'Too Many Attempts.' }, { 'Retry-After': '30' }));
    expect(await bridge.verify({ phone: 'p', code: 'c' })).toEqual({ status: 429, data: null, message: 'Too Many Attempts.', retryAfter: 30 });
  });
});
