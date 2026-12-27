// The sample build's stand-in for the network: every request of the API client is answered in the page by DemoApi, and
// the page counts as online whatever the phone says (nothing here needs a connection).
import axios, { AxiosError, AxiosHeaders, type AxiosAdapter, type AxiosResponse } from 'axios';
import { DemoApi } from './backend';

// A short wait, so that the loading states show as they do with a server
const ANSWER_MS = 150;

function bodyOf(data: unknown): Record<string, unknown> | null {
  if (typeof data !== 'string') return (data as Record<string, unknown> | undefined) ?? null;
  try {
    return JSON.parse(data) as Record<string, unknown>;
  } catch {
    return null;
  }
}

export function demoAdapter(api: DemoApi, answerMs = ANSWER_MS): AxiosAdapter {
  return async (config) => {
    const url = new URL(axios.getUri(config), 'https://namuna.invalid');
    const headers = AxiosHeaders.from(config.headers);
    const text = (name: string): string | null => {
      const value = headers.get(name);
      return typeof value === 'string' ? value : null;
    };
    await new Promise((resolve) => setTimeout(resolve, answerMs));
    const path = decodeURIComponent(url.pathname).replace(/^\/api\/v1/, '');
    const reply = api.handle((config.method ?? 'get').toUpperCase(), path, Object.fromEntries(url.searchParams), bodyOf(config.data), text('Authorization'), text('Idempotency-Key'));
    // A copy, as from a server: the page never holds the backend's own objects
    const response: AxiosResponse = { data: structuredClone(reply.body), status: reply.status, statusText: '', headers: new AxiosHeaders({ 'content-type': 'application/json' }), config };
    if (!config.validateStatus || config.validateStatus(reply.status)) return response;
    throw new AxiosError(`Request failed with status code ${reply.status}`, reply.status < 500 ? AxiosError.ERR_BAD_REQUEST : AxiosError.ERR_BAD_RESPONSE, config, undefined, response);
  };
}

// The few calls that use fetch() instead of the API client (the real-time status): the same backend
export function demoFetch(api: () => DemoApi): typeof fetch {
  return async (input, init) => {
    const request = input instanceof Request ? input : new Request(new URL(String(input), window.location.href), init);
    const url = new URL(request.url);
    const body = request.method === 'GET' ? null : bodyOf(await request.text());
    const reply = api().handle(request.method, url.pathname.replace(/^\/api\/v1/, ''), Object.fromEntries(url.searchParams), body, request.headers.get('Authorization'));
    return new Response(JSON.stringify(reply.body), { status: reply.status, headers: { 'content-type': 'application/json' } });
  };
}

export function alwaysOnline(): void {
  Object.defineProperty(navigator, 'onLine', { configurable: true, get: () => true });
  window.addEventListener('offline', (event) => event.stopImmediatePropagation(), true);
}

function deviceStorage(): Storage | null {
  try {
    return window.localStorage;
  } catch {
    return null;
  }
}

let shared: DemoApi | null = null;
export const demoApi = (): DemoApi => (shared ??= new DemoApi(deviceStorage()));
