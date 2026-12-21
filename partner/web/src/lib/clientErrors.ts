// Client error capture (ANALYTICS_PLAN step 7, docs/API.md "Ilova xatolari"): a small reporter that sends the app's own
// errors to POST /v1/client-errors. No SDK, no new dependency. It must never break the app: every step is wrapped, nothing
// it does can throw, and it never reports an error of its own.
//
// What it sends: type, a trimmed message and stack (URLs without query or hash), the release when the build has one, the
// platform "web", `location.pathname` only and a few non-personal facts (route segment, online status, where the error
// was caught). Never cookies, request bodies, form values, names, phones or tokens (the optional Authorization header
// carries the access token, as every other call of the app does).
// Context keys are flat and from the server's allowlist (action = where it was caught, route, online).
// Kill switch: NEXT_PUBLIC_CLIENT_ERRORS=0 (build time) turns it off.

export interface ClientErrorConfig {
  // The backend's `app` value for this panel
  app: string;
  // Full URL of POST /v1/client-errors
  endpoint: string;
  // The access token when someone is signed in (sync, never refreshes); null otherwise
  getToken?: () => string | null;
  // Same-origin proxies need the browser's own cookie; a cross-origin API call must not carry any
  credentials?: RequestCredentials;
  release?: string | null;
}

export interface ClientErrorInput {
  type?: string;
  message?: string;
  stack?: string;
  // Where it was caught: error-boundary, global-error, window.onerror, unhandledrejection
  source: string;
}

interface Report {
  app: string;
  type?: string;
  message?: string;
  stack?: string;
  release?: string;
  platform: 'web';
  path?: string;
  context: Record<string, string | number | boolean>;
}

export const MAX_BATCH = 10;
export const MAX_QUEUE = 50;
export const FLUSH_MS = 5_000;
export const DEDUPE_MS = 60_000;
export const BACKOFF_MS = 60_000;
const MAX_BACKOFF_MS = 600_000;
const MAX_TYPE = 120;
const MAX_MESSAGE = 500;
// The whole batch goes out with keepalive, whose body limit is 64 KB: 10 reports of at most ~5 KB fit
const MAX_STACK = 4_000;
const MAX_SEEN = 200;

let config: ClientErrorConfig | null = null;
let queue: Report[] = [];
let timer: ReturnType<typeof setTimeout> | null = null;
let blockedUntil = 0;
const seen = new Map<string, number>();
let installed = false;

export const clientErrorsEnabled = (): boolean => process.env.NEXT_PUBLIC_CLIENT_ERRORS !== '0';

export function configureClientErrors(next: ClientErrorConfig): void {
  try {
    config = next;
  } catch {
    // nothing to do
  }
}

// Test helper: forget everything
export function resetClientErrors(): void {
  if (timer) clearTimeout(timer);
  timer = null;
  queue = [];
  seen.clear();
  blockedUntil = 0;
  config = null;
}

// Cuts URL query strings and hashes, e-mail addresses and long digit runs (phones, ids) out of a text
export function scrub(text: string, max: number): string {
  return text
    .replace(/(https?:\/\/[^\s)'"?#]+|\/[\w\-./]+)[?#][^\s)'"]*/g, '$1')
    .replace(/[\w.+-]+@[\w-]+\.[\w.-]+/g, '[email]')
    .replace(/\d{7,}/g, '[num]')
    .slice(0, max);
}

const firstLine = (stack: string | undefined): string => (stack ?? '').split('\n').find((line) => /\S/.test(line) && !/^\s*(\w*Error|Error)\b.*:/.test(line)) ?? '';

function pathOnly(): string | undefined {
  try {
    return typeof location !== 'undefined' ? location.pathname : undefined;
  } catch {
    return undefined;
  }
}

function build(input: ClientErrorInput): Report | null {
  if (!config) return null;
  const type = input.type ? scrub(input.type.split('\n')[0] ?? '', MAX_TYPE) : undefined;
  const message = input.message ? scrub(input.message.trim(), MAX_MESSAGE) : undefined;
  if (!type && !message) return null;
  const path = pathOnly();
  const segment = path?.split('/').filter(Boolean)[0];
  const context: Report['context'] = { action: input.source };
  if (segment) context.route = segment.slice(0, 40);
  if (typeof navigator !== 'undefined' && typeof navigator.onLine === 'boolean') context.online = navigator.onLine;
  return {
    app: config.app,
    ...(type ? { type } : {}),
    ...(message ? { message } : {}),
    ...(input.stack ? { stack: scrub(input.stack, MAX_STACK) } : {}),
    ...(config.release ? { release: config.release.slice(0, 32) } : {}),
    platform: 'web',
    ...(path ? { path } : {}),
    context,
  };
}

// Same type + message + first stack line within a minute is one report
function duplicate(report: Report, input: ClientErrorInput, now: number): boolean {
  const key = `${report.type ?? ''}|${report.message ?? ''}|${firstLine(input.stack)}`;
  const last = seen.get(key);
  if (last !== undefined && now - last < DEDUPE_MS) return true;
  if (seen.size >= MAX_SEEN) {
    for (const [name, at] of seen) if (now - at >= DEDUPE_MS) seen.delete(name);
    if (seen.size >= MAX_SEEN) seen.clear();
  }
  seen.set(key, now);
  return false;
}

// Reports one error. Never throws, never waits.
export function reportClientError(input: ClientErrorInput): void {
  try {
    if (!clientErrorsEnabled() || typeof window === 'undefined') return;
    // An error raised by the reporter itself is never reported
    if (input.stack && /clientErrors\.(?:ts|js):/.test(input.stack)) return;
    const report = build(input);
    if (!report) return;
    if (duplicate(report, input, Date.now())) return;
    if (queue.length >= MAX_QUEUE) queue.shift();
    queue.push(report);
    if (queue.length >= MAX_BATCH) flushClientErrors();
    else if (!timer) timer = setTimeout(() => flushClientErrors(), FLUSH_MS);
  } catch {
    // swallowed
  }
}

export function reportError(error: unknown, source: string): void {
  try {
    if (error instanceof Error) reportClientError({ type: error.name, message: error.message, stack: error.stack, source });
    else if (typeof error === 'string') reportClientError({ type: 'Error', message: error, source });
    else reportClientError({ type: 'Error', message: 'Non-error value thrown', source });
  } catch {
    // swallowed
  }
}

// Sends what is queued, in batches of up to 10. Called by the timer, when the page is hidden or closed and when a batch is full.
export function flushClientErrors(): void {
  try {
    if (timer) clearTimeout(timer);
    timer = null;
    if (!config || queue.length === 0) return;
    if (Date.now() < blockedUntil) {
      // Still backing off: try again after the pause
      timer = setTimeout(() => flushClientErrors(), Math.max(FLUSH_MS, blockedUntil - Date.now()));
      return;
    }
    while (queue.length > 0) send(queue.splice(0, MAX_BATCH));
  } catch {
    // swallowed
  }
}

function send(reports: Report[]): void {
  try {
    if (!config || typeof fetch !== 'function') return;
    const token = config.getToken?.() ?? null;
    const request = fetch(config.endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
      body: JSON.stringify({ reports }),
      keepalive: true,
      credentials: config.credentials ?? 'omit',
    });
    Promise.resolve(request)
      .then((response) => {
        if (response.status === 429) {
          const wait = Number(response.headers?.get?.('Retry-After'));
          blockedUntil = Date.now() + (Number.isFinite(wait) && wait > 0 ? Math.min(wait * 1000, MAX_BACKOFF_MS) : BACKOFF_MS);
          // Nothing is retried after a 429: the batch is dropped
        } else if (response.status >= 500) {
          blockedUntil = Date.now() + BACKOFF_MS;
        }
        // Any other 4xx: dropped silently
      })
      .catch(() => {
        // The network is down: pause, drop the batch
        blockedUntil = Date.now() + BACKOFF_MS;
      });
  } catch {
    // swallowed
  }
}

// Installs window.onerror, unhandledrejection and the flush on hide/close, once per page
export function installClientErrorHandlers(): void {
  try {
    if (installed || typeof window === 'undefined' || !clientErrorsEnabled()) return;
    installed = true;
    window.addEventListener('error', (event) => {
      try {
        // A failed <img>/<script> load has no message; only script errors are reported
        if (!(event instanceof ErrorEvent)) return;
        if (event.error instanceof Error) reportError(event.error, 'window.onerror');
        else reportClientError({ type: 'Error', message: event.message, source: 'window.onerror' });
      } catch {
        // swallowed
      }
    });
    window.addEventListener('unhandledrejection', (event) => {
      try {
        reportError(event.reason, 'unhandledrejection');
      } catch {
        // swallowed
      }
    });
    window.addEventListener('pagehide', () => flushClientErrors());
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'hidden') flushClientErrors();
    });
  } catch {
    // swallowed
  }
}

// Test helper
export function uninstallForTests(): void {
  installed = false;
}
