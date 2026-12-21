import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  BACKOFF_MS,
  configureClientErrors,
  DEDUPE_MS,
  FLUSH_MS,
  flushClientErrors,
  installClientErrorHandlers,
  reportClientError,
  reportError,
  resetClientErrors,
} from './clientErrors';

const ENDPOINT = 'https://api.example.test/api/v1/client-errors';

function setup(response: () => Response | Promise<Response> = () => new Response('{}', { status: 202 })) {
  const fetchMock = vi.fn(async (...args: [string, RequestInit?]) => (args.length >= 0 ? response() : response()));
  vi.stubGlobal('fetch', fetchMock);
  configureClientErrors({ app: 'platform_admin', endpoint: ENDPOINT, getToken: () => null });
  const bodies = () => fetchMock.mock.calls.map(([, init]) => JSON.parse(String(init?.body)) as { reports: Array<Record<string, unknown>> });
  return { fetchMock, bodies };
}

const err = (message: string, stack = `Error: ${message}\n    at Thing (https://x.test/a.js:1:2)`) => ({ type: 'TypeError', message, stack, source: 'test' });

describe('client error reporter', () => {
  beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-12-21T10:00:00Z'));
    window.history.pushState({}, '', '/orders/15234?tab=pay&phone=998901234567#top');
  });
  afterEach(() => {
    resetClientErrors();
    vi.useRealTimers();
    vi.unstubAllEnvs();
  });

  it('queues reports and sends them as one batch after the flush delay, with keepalive', async () => {
    const { fetchMock, bodies } = setup();
    reportClientError(err('first'));
    reportClientError(err('second'));
    expect(fetchMock).not.toHaveBeenCalled();
    await vi.advanceTimersByTimeAsync(FLUSH_MS);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    const [url, init] = fetchMock.mock.calls[0]!;
    expect(url).toBe(ENDPOINT);
    expect(init?.keepalive).toBe(true);
    expect(init?.credentials).toBe('omit');
    expect(bodies()[0]!.reports.map((report) => report.message)).toEqual(['first', 'second']);
    expect(bodies()[0]!.reports[0]).toMatchObject({ app: 'platform_admin', platform: 'web', type: 'TypeError' });
  });

  it('sends at once when ten are queued, and never more than ten per request', () => {
    const { fetchMock, bodies } = setup();
    for (let index = 0; index < 25; index++) reportClientError(err(`error ${index}`));
    flushClientErrors();
    const sizes = bodies().map((body) => body.reports.length);
    expect(fetchMock).toHaveBeenCalledTimes(3);
    expect(sizes).toEqual([10, 10, 5]);
  });

  it('caps the queue at 50 and drops the oldest', async () => {
    const { fetchMock, bodies } = setup(() => new Response('{}', { status: 429, headers: { 'Retry-After': '600' } }));
    reportClientError(err('seed'));
    flushClientErrors();
    await vi.advanceTimersByTimeAsync(0);
    for (let index = 0; index < 60; index++) reportClientError(err(`e${index}`));
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await vi.advanceTimersByTimeAsync(601_000);
    const sent = bodies().slice(1).flatMap((body) => body.reports.map((report) => report.message));
    expect(sent).toHaveLength(50);
    expect(sent[0]).toBe('e10');
  });

  it('keeps the path without query or hash and adds only small non-personal context', async () => {
    const { bodies } = setup();
    reportClientError({ type: 'Error', message: 'Failed at https://api.example.test/x?phone=998901234567#frag for 998901234567', source: 'window.onerror' });
    flushClientErrors();
    const report = bodies()[0]!.reports[0]!;
    expect(report.path).toBe('/orders/15234');
    expect(String(report.message)).not.toContain('?phone');
    expect(String(report.message)).not.toContain('998901234567');
    expect(report.context).toEqual({ action: 'window.onerror', route: 'orders', online: true });
    expect(JSON.stringify(report)).not.toContain('tab=pay');
  });

  it('trims long messages and stacks', () => {
    const { bodies } = setup();
    reportClientError({ type: 'Error', message: 'm'.repeat(2000), stack: 's'.repeat(20000), source: 't' });
    flushClientErrors();
    const report = bodies()[0]!.reports[0]!;
    expect(String(report.message).length).toBeLessThanOrEqual(500);
    expect(String(report.stack).length).toBeLessThanOrEqual(4000);
  });

  it('sends the access token when signed in, and none otherwise', () => {
    const { fetchMock } = setup();
    configureClientErrors({ app: 'platform_admin', endpoint: ENDPOINT, getToken: () => 'tok-1' });
    reportClientError(err('a'));
    flushClientErrors();
    expect((fetchMock.mock.calls[0]![1]!.headers as Record<string, string>).Authorization).toBe('Bearer tok-1');
    configureClientErrors({ app: 'platform_admin', endpoint: ENDPOINT, getToken: () => null });
    reportClientError(err('b'));
    flushClientErrors();
    expect((fetchMock.mock.calls[1]![1]!.headers as Record<string, string>).Authorization).toBeUndefined();
  });

  it('reports the same error once a minute, again after it', async () => {
    const { bodies } = setup();
    reportClientError(err('same'));
    reportClientError(err('same'));
    reportClientError(err('other'));
    flushClientErrors();
    expect(bodies()[0]!.reports.map((report) => report.message)).toEqual(['same', 'other']);
    await vi.advanceTimersByTimeAsync(DEDUPE_MS + 1);
    reportClientError(err('same'));
    flushClientErrors();
    expect(bodies()[1]!.reports.map((report) => report.message)).toEqual(['same']);
  });

  it('backs off after a 429 and sends nothing until the pause is over', async () => {
    const { fetchMock } = setup(() => new Response('{}', { status: 429, headers: { 'Retry-After': '120' } }));
    reportClientError(err('one'));
    flushClientErrors();
    await vi.advanceTimersByTimeAsync(0);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    reportClientError(err('two'));
    flushClientErrors();
    await vi.advanceTimersByTimeAsync(60_000);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await vi.advanceTimersByTimeAsync(61_000);
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });

  it('uses a default pause when a 429 carries no Retry-After', async () => {
    const { fetchMock } = setup(() => new Response('{}', { status: 429 }));
    reportClientError(err('one'));
    flushClientErrors();
    await vi.advanceTimersByTimeAsync(0);
    reportClientError(err('two'));
    flushClientErrors();
    await vi.advanceTimersByTimeAsync(BACKOFF_MS - 1000);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await vi.advanceTimersByTimeAsync(BACKOFF_MS);
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });

  it('does nothing with the kill switch NEXT_PUBLIC_CLIENT_ERRORS=0', async () => {
    vi.stubEnv('NEXT_PUBLIC_CLIENT_ERRORS', '0');
    const { fetchMock } = setup();
    reportClientError(err('x'));
    reportError(new Error('y'), 'test');
    installClientErrorHandlers();
    flushClientErrors();
    await vi.advanceTimersByTimeAsync(FLUSH_MS * 2);
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('never throws: a failing fetch, a throwing token reader, odd input', async () => {
    const fetchMock = vi.fn(() => {
      throw new Error('boom');
    });
    vi.stubGlobal('fetch', fetchMock);
    configureClientErrors({
      app: 'platform_admin',
      endpoint: ENDPOINT,
      getToken: () => {
        throw new Error('no token');
      },
    });
    expect(() => {
      reportClientError(err('a'));
      reportClientError({ source: 'x' });
      reportError(undefined, 'x');
      reportError({ weird: true }, 'x');
      reportError('plain text', 'x');
      flushClientErrors();
    }).not.toThrow();
    vi.stubGlobal('fetch', vi.fn(() => Promise.reject(new Error('offline'))));
    reportClientError(err('b'));
    expect(() => flushClientErrors()).not.toThrow();
    await vi.advanceTimersByTimeAsync(10);
  });

  it('does nothing before it is configured, and ignores its own errors', () => {
    const fetchMock = vi.fn();
    vi.stubGlobal('fetch', fetchMock);
    reportClientError(err('x'));
    flushClientErrors();
    expect(fetchMock).not.toHaveBeenCalled();
    setup();
    reportClientError({ type: 'Error', message: 'inner', stack: 'Error: inner\n    at send (https://x.test/lib/clientErrors.ts:1:1)', source: 't' });
    flushClientErrors();
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('catches window errors and unhandled rejections once installed, and flushes when the page hides', async () => {
    const { fetchMock, bodies } = setup();
    installClientErrorHandlers();
    installClientErrorHandlers();
    window.dispatchEvent(new ErrorEvent('error', { error: new RangeError('bad range'), message: 'bad range' }));
    const rejection = new Event('unhandledrejection') as Event & { reason: unknown };
    rejection.reason = new Error('rejected');
    window.dispatchEvent(rejection);
    expect(fetchMock).not.toHaveBeenCalled();
    window.dispatchEvent(new Event('pagehide'));
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(bodies()[0]!.reports.map((report) => report.message)).toEqual(['bad range', 'rejected']);
    expect(bodies()[0]!.reports[0]!.context).toMatchObject({ action: 'window.onerror' });
  });
});
