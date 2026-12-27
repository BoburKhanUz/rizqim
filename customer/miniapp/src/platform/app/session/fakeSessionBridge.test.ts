import { describe, expect, it } from 'vitest';
import known from '../../../../../../packages/api-spec/fixtures/customer/verify.200.known.json';
import { createFakeSessionBridge } from './fakeSessionBridge';

const json = (status: number, body: unknown, headers: Record<string, string> = {}) => new Response(JSON.stringify(body), { status, headers });
const pair = (n: number) => ({ ...known, data: { ...known.data, token: `access-${n}`, refresh_token: `kept-${n}` } });

function setUp(...answers: Array<Response | Error>) {
  const calls: Array<{ url: string; body: Record<string, unknown> }> = [];
  const send = (url: string, init: RequestInit) => {
    calls.push({ url, body: JSON.parse(String(init.body)) as Record<string, unknown> });
    const next = answers.shift();
    return next instanceof Response ? Promise.resolve(next) : Promise.reject(next ?? new Error('no answer left'));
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
    const { bridge } = setUp(json(200, pair(1)), json(401, {}), json(200, pair(1)), json(200, other), json(200, {}));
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

  it('says how long to wait', async () => {
    const { bridge } = setUp(json(429, { message: 'Too Many Attempts.' }, { 'Retry-After': '30' }));
    expect(await bridge.verify({ phone: 'p', code: 'c' })).toEqual({ status: 429, data: null, message: 'Too Many Attempts.', retryAfter: 30 });
  });
});
