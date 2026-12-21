import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  BACKOFF_MS,
  configureClientErrors,
  DEDUPE_MS,
  FLUSH_MS,
  flushClientErrors,
  installClientErrorHandlers,
  normalizePath,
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

  it('sends one batch of at most ten per flush and chains the next after it resolves', async () => {
    const { fetchMock, bodies } = setup();
    for (let index = 0; index < 25; index++) reportClientError(err(`error ${index}`));
    // The tenth report already flushed: one request is in flight, the others wait for it
    expect(fetchMock).toHaveBeenCalledTimes(1);
    flushClientErrors();
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await vi.advanceTimersByTimeAsync(0);
    expect(bodies().map((body) => body.reports.length)).toEqual([10, 10, 5]);
  });

  it('on pagehide sends at most one keepalive batch', async () => {
    const { fetchMock } = setup(() => new Promise<Response>(() => undefined));
    installClientErrorHandlers();
    for (let index = 0; index < 25; index++) reportClientError(err(`page ${index}`));
    window.dispatchEvent(new Event('pagehide'));
    window.dispatchEvent(new Event('pagehide'));
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(fetchMock.mock.calls[0]![1]?.keepalive).toBe(true);
  });

  it('caps the queue at 50 and drops the oldest', async () => {
    let calls = 0;
    const { fetchMock, bodies } = setup(() => new Response('{}', { status: calls++ === 0 ? 429 : 202, headers: { 'Retry-After': '600' } }));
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
    expect(report.path).toBe('/orders/:id');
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

  it('sends the access token when signed in, and none otherwise', async () => {
    const { fetchMock } = setup();
    configureClientErrors({ app: 'platform_admin', endpoint: ENDPOINT, getToken: () => 'tok-1' });
    reportClientError(err('a'));
    flushClientErrors();
    await vi.advanceTimersByTimeAsync(0);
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

  it('never throws, and still sends without a token when the token reader fails', async () => {
    const { fetchMock, bodies } = setup();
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
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect((fetchMock.mock.calls[0]![1]!.headers as Record<string, string>).Authorization).toBeUndefined();
    expect(bodies()[0]!.reports.map((report) => report.message)).toEqual(['a', 'Non-error value thrown', 'plain text']);
  });

  it.each([
    ['throws', () => { throw new Error('boom'); }],
    ['rejects', () => Promise.reject(new Error('offline'))],
  ])('a fetch that %s drops the batch and pauses sending for a minute', async (_name, behaviour) => {
    const fetchMock = vi.fn((...args: [string, RequestInit?]) => (args.length >= 0 ? (behaviour as () => Promise<Response>)() : Promise.reject(new Error("unreachable"))));
    vi.stubGlobal('fetch', fetchMock);
    configureClientErrors({ app: 'platform_admin', endpoint: ENDPOINT, getToken: () => null });
    reportClientError(err('b'));
    expect(() => flushClientErrors()).not.toThrow();
    await vi.advanceTimersByTimeAsync(10);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    reportClientError(err('c'));
    flushClientErrors();
    await vi.advanceTimersByTimeAsync(BACKOFF_MS - 1000);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await vi.advanceTimersByTimeAsync(BACKOFF_MS);
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(JSON.parse(String(fetchMock.mock.calls[1]![1]?.body)).reports.map((report: { message: string }) => report.message)).toEqual(['c']);
  });

  it('does nothing before it is configured', () => {
    const fetchMock = vi.fn();
    vi.stubGlobal('fetch', fetchMock);
    reportClientError(err('x'));
    flushClientErrors();
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('ignores errors raised while it is reporting, whatever the file names in the stack look like', async () => {
    const { fetchMock, bodies } = setup();
    fetchMock.mockImplementationOnce(async () => {
      // An error raised inside the send (from a hashed production chunk) must not be queued
      reportError(new Error('raised by the reporter'), 'window.onerror');
      return new Response('{}', { status: 202 });
    });
    reportClientError(err('real'));
    flushClientErrors();
    await vi.advanceTimersByTimeAsync(FLUSH_MS * 2);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(bodies()[0]!.reports.map((report) => report.message)).toEqual(['real']);
    // ...and it reports again afterwards
    reportClientError(err('after'));
    flushClientErrors();
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });

  it('puts no id or token of the page path into the report', () => {
    const token = ['Ab3', 'x'.repeat(30), 'Z9'].join('');
    window.history.pushState({}, '', `/invite/${token}?ref=1`);
    const { bodies } = setup();
    reportClientError(err('on invite'));
    flushClientErrors();
    const report = bodies()[0]!.reports[0]!;
    expect(report.path).toBe('/invite/:token');
    expect(JSON.stringify(report)).not.toContain(token);
    expect(report.context).toMatchObject({ route: 'invite' });
  });

  it('normalises path segments', () => {
    expect(normalizePath('/orders/15234')).toBe('/orders/:id');
    expect(normalizePath('/invite/aB3dE5fG7hJ9kL1m')).toBe('/invite/:token');
    expect(normalizePath('/x/aB3d')).toBe('/x/:token');
    expect(normalizePath('/stores/toshkent-markaz/orders')).toBe('/stores/toshkent-markaz/orders');
    expect(normalizePath('/mijoz/Алишер')).toBe('/mijoz/:x');
    expect(normalizePath('/a/b?token=1#h')).toBe('/a/b');
    expect(normalizePath('/')).toBe('/');
  });

  it('scrubs tokens, phones in any spelling and credentials out of messages and stacks', () => {
    const { bodies } = setup();
    const sanctum = `12|${'a'.repeat(40)}`;
    const jwt = `eyJ${'x'.repeat(30)}`;
    const message = `Mijoz Ali Valiyev +998 90 123 45 67 Bearer ${sanctum} token=${jwt} 90-123-45-67 (90) 123.45.67`;
    reportClientError({ type: 'Error', message, stack: `Error: x\n    at f (https://x.test/_next/static/chunks/${'q'.repeat(30)}.js:1:2)\n    ${sanctum}`, source: 't' });
    reportClientError({ type: 'Error', message: `password=hunter2 api_key="abc def" initData user=%7B%22id%22%3A1%7D&auth_date=1 {"first_name":"Ali","username":"ali_v"} ${'B'.repeat(10)}${'9'.repeat(20)}`, source: 't' });
    flushClientErrors();
    const [first, second] = bodies()[0]!.reports;
    const text = JSON.stringify(first) + JSON.stringify(second);
    for (const secret of ['998', '90 123', '90-123', '123.45', 'a'.repeat(30), jwt, 'hunter2', 'abc def', 'Ali"', 'ali_v', '%7B', 'B'.repeat(10) + '9'.repeat(20)]) expect(text).not.toContain(secret);
    // Stack paths survive
    expect(String(first!.stack)).toContain('https://x.test/_next/static/chunks/');
    expect(String(first!.stack)).toContain(':1:2');
  });

  it('sends only type, status and the normalised endpoint for an API error', () => {
    const { bodies } = setup();
    const api = Object.assign(new Error('Telefon +998901234567 band, mijoz Ali'), {
      name: 'ApiError',
      status: 422,
      config: { url: 'https://api.example.test/api/v1/owner/customers/15234/orders?phone=998901234567' },
    });
    reportError(api, 'unhandledrejection');
    reportError(Object.assign(new Error('Bearer secret-value'), { response: { status: 500 } }), 'unhandledrejection');
    flushClientErrors();
    const [first, second] = bodies()[0]!.reports;
    expect(first).toMatchObject({ type: 'ApiError', message: 'HTTP 422 /api/v1/owner/customers/:id/orders' });
    expect(JSON.stringify(first)).not.toContain('998901234567');
    expect(JSON.stringify(first)).not.toContain('Ali');
    expect(second).toMatchObject({ type: 'ApiError', message: 'HTTP 500' });
    expect(JSON.stringify(second)).not.toContain('secret');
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
