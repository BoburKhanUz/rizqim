import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { PendingCode } from '../../../features/signin/pendingCode';

const values = new Map<string, string>();
const slow = <T>(value: T) => new Promise<T>((done) => setTimeout(() => done(value), 5));
vi.mock('../session/bridge', () => ({
  sessionBridge: () => ({
    store: {
      get: (key: string) => Promise.resolve(values.get(key) ?? null),
      set: async (key: string, value: string) => void values.set(await slow(key), value),
      remove: (key: string) => Promise.resolve(void values.delete(key)),
    },
  }),
}));

const NOW = Date.parse('2026-12-31T10:00:00Z');
const code = (over: Partial<PendingCode> = {}): PendingCode => ({ phone: '901234567', sent: { channel: 'telegram', botUrl: 'https://t.me/rizqim_bot' }, asked: 'auto', sentAt: NOW, resendAt: 0, ...over });

/** The app as it starts: a page of its own, the phone's store as it was left. */
async function start(signedIn = false) {
  vi.resetModules();
  const app = await import('./pendingCode');
  await app.loadPendingCode(signedIn);
  return app;
}

beforeEach(() => {
  values.clear();
  vi.useFakeTimers({ now: NOW });
});
afterEach(() => vi.useRealTimers());

describe('a code that was sent, over the end of the app', () => {
  it.each([code(), code({ sent: { channel: 'sms' }, asked: 'sms', resendAt: NOW + 60_000 }), code({ clipAt: NOW + 1, clipRefused: true })])('is there when it opens again: %o', async (sent) => {
    (await start()).keepPendingCode(sent);
    await vi.advanceTimersByTimeAsync(240_000);
    expect((await start()).pendingCode()).toEqual(sent);
  });

  it('is over with the life of the code, in the open app and in the next one', async () => {
    const app = await start();
    app.keepPendingCode(code());
    await vi.advanceTimersByTimeAsync(299_000);
    expect(app.pendingCode()).not.toBeNull();
    const kept = values.get('signin-code')!;
    await vi.advanceTimersByTimeAsync(1_000);
    expect(app.pendingCode()).toBeNull();
    expect(values.size).toBe(0);

    values.set('signin-code', kept);
    expect((await start()).pendingCode()).toBeNull();
    await vi.advanceTimersByTimeAsync(0);
    expect(values.size).toBe(0);
  });

  it('taken back at once, it is not written after all', async () => {
    const app = await start();
    app.keepPendingCode(code());
    app.keepPendingCode(null);
    await vi.advanceTimersByTimeAsync(20);
    expect(values.size).toBe(0);
  });

  it('is forgotten by an app that opens signed in', async () => {
    values.set('signin-code', JSON.stringify(code()));
    expect((await start(true)).pendingCode()).toBeNull();
    await vi.advanceTimersByTimeAsync(0);
    expect(values.size).toBe(0);
  });

  it.each([
    ['cut off', '{"phone":"9012'],
    ['no object', '7'],
    ['of another shape', '{"phone":"901234567","channel":"sms"}'],
    ['without a number', JSON.stringify(code({ phone: '' }))],
    ['with an unknown channel', JSON.stringify({ ...code(), sent: { channel: 'pigeon' } })],
    ['without its time', JSON.stringify({ ...code(), sentAt: null })],
    ['from the future (the clock was set back)', JSON.stringify(code({ sentAt: NOW + 60_000 }))],
    ['with an endless countdown', JSON.stringify(code({ resendAt: NOW + 86_400_000 }))],
  ])('a record %s is ignored and removed', async (_name, text) => {
    values.set('signin-code', text);
    expect((await start()).pendingCode()).toBeNull();
    await vi.advanceTimersByTimeAsync(0);
    expect(values.size).toBe(0);
  });

  it('opens no address that is not the web\'s', async () => {
    values.set('signin-code', JSON.stringify(code({ sent: { channel: 'telegram', botUrl: 'javascript:alert(1)' } })));
    expect((await start()).pendingCode()?.sent).toEqual({ channel: 'telegram', botUrl: null });
  });
});
