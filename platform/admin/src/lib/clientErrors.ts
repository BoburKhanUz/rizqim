// Client error capture (ANALYTICS_PLAN step 7, docs/API.md "Ilova xatolari"): a small reporter that sends the app's own
// errors to POST /v1/client-errors. No SDK, no new dependency. It must never break the app: every step is wrapped, nothing
// it does can throw, and it never reports an error of its own.
//
// What it sends: type, a trimmed message and stack (URLs without query or hash), the release when the build has one, the
// platform "web", `location.pathname` with id/token-like segments replaced (`/invite/:token`) and a few non-personal
// facts (route segment, online status, where the error was caught). API errors (an error with an HTTP status) carry only
// their type, the status and the normalised endpoint path, never the server's message. Never cookies, request bodies, form values, names, phones or tokens (the optional Authorization header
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

interface ApiErrorInfo {
  status: number;
  endpoint?: string;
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
// Set while the reporter itself works (building, queueing, sending): an error raised meanwhile is never reported
let reporting = false;
// A batch is on its way: the next one waits for it (the keepalive quota of 64 KB is shared by all requests in flight)
let inFlight = false;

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
  reporting = false;
  inFlight = false;
}

function guarded(work: () => void): void {
  const was = reporting;
  reporting = true;
  try {
    work();
  } finally {
    reporting = was;
  }
}

// Cuts everything personal or secret out of a text: URL query strings and hashes, Bearer/Authorization values, Sanctum
// and JWT tokens, token=/key=/password= values, Telegram initData, e-mails, long token runs and phone-like digit groups.
// Slashes and dots are not part of the long-run rule, so stack paths and file names survive.
export function scrub(text: string, max: number): string {
  return text
    .replace(/(https?:\/\/[^\s)'"?#]+|\/[\w\-./]+)[?#][^\s)'"]*/g, '$1')
    .replace(/\b(Bearer|Basic)\s+[^\s,;'")]+/gi, '$1 [token]')
    .replace(/\bAuthorization(["']?\s*[:=]\s*)(?!\[)[^\s,;'")]+/gi, 'Authorization$1[token]')
    .replace(/\b\d+\|[A-Za-z0-9]{20,}/g, '[token]')
    .replace(/\beyJ[\w-]{8,}(?:\.[\w-]+){0,2}/g, '[token]')
    .replace(/\b((?:access_|refresh_|api_|auth_)?(?:token|key|password|passwd|secret|hash|signature|query_id|auth_date|chat_instance|start_param|user|initData))=("[^"]*"|'[^']*'|[^\s&,;'")]+)/gi, '$1=[redacted]')
    .replace(/"(first_name|last_name|username|phone_number|photo_url|language_code|password|token|access_token)"\s*:\s*"[^"]*"/gi, '"$1":"[redacted]"')
    .replace(/[\w.+-]+@[\w-]+\.[\w.-]+/g, '[email]')
    .replace(/(?<![\w/.-])[A-Za-z0-9_-]{24,}(?![\w/-]|\.[A-Za-z]{1,4}\b)/g, '[token]')
    .replace(/\+?\d(?:[\s.\-()/]{0,3}\d){6,}/g, '[num]')
    .slice(0, max);
}

// One path segment as a safe label: non-ASCII -> :x, long or mixed-case-with-digits -> :token, any digit -> :id
function normalizeSegment(segment: string): string {
  let text = segment;
  try {
    text = decodeURIComponent(segment);
  } catch {
    // keep the raw segment
  }
  if (/[^\x00-\x7f]/.test(text)) return ':x';
  if (/^v\d{1,2}$/.test(text)) return text;
  const hasDigit = /\d/.test(text);
  if (text.length >= 16 || (hasDigit && /[a-z]/.test(text) && /[A-Z]/.test(text))) return ':token';
  if (hasDigit) return ':id';
  return text;
}

// "/invite/Ab12..." -> "/invite/:token", "/orders/15234" -> "/orders/:id"; no query, no hash
export function normalizePath(pathname: string): string {
  const clean = (pathname.split(/[?#]/)[0] ?? '').trim();
  const segments = clean.split('/').filter(Boolean).slice(0, 8).map(normalizeSegment);
  return `/${segments.join('/')}`;
}

function apiErrorInfo(error: unknown): ApiErrorInfo | null {
  if (!error || typeof error !== 'object') return null;
  const e = error as { status?: unknown; response?: { status?: unknown; url?: unknown }; config?: { url?: unknown }; url?: unknown; endpoint?: unknown; path?: unknown };
  const status = typeof e.status === 'number' ? e.status : typeof e.response?.status === 'number' ? e.response.status : null;
  if (status === null || status < 100 || status > 599) return null;
  const raw = [e.config?.url, e.response?.url, e.url, e.endpoint, e.path].find((value): value is string => typeof value === 'string' && value !== '');
  if (!raw) return { status };
  try {
    return { status, endpoint: normalizePath(new URL(raw, 'http://placeholder.invalid').pathname) };
  } catch {
    return { status, endpoint: normalizePath(raw) };
  }
}

const firstLine = (stack: string | undefined): string => (stack ?? '').split('\n').find((line) => /\S/.test(line) && !/^\s*(\w*Error|Error)\b.*:/.test(line)) ?? '';

function pathOnly(): string | undefined {
  try {
    return typeof location !== 'undefined' ? normalizePath(location.pathname) : undefined;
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
  if (segment && !segment.startsWith(':')) context.route = segment.slice(0, 40);
  if (typeof navigator !== 'undefined' && typeof navigator.onLine === 'boolean') context.online = navigator.onLine;
  return {
    app: config.app,
    ...(type ? { type } : {}),
    ...(message ? { message } : {}),
    ...(input.stack ? { stack: scrub(input.stack, MAX_STACK) } : {}),
    ...(config.release ? { release: config.release.slice(0, 40) } : {}),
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
    // An error raised while the reporter itself is working is never reported (works for hashed production chunks too)
    if (reporting) return;
    guarded(() => {
      const report = build(input);
      if (!report) return;
      if (duplicate(report, input, Date.now())) return;
      if (queue.length >= MAX_QUEUE) queue.shift();
      queue.push(report);
      if (queue.length >= MAX_BATCH) flushClientErrors();
      else if (!timer) timer = setTimeout(() => flushClientErrors(), FLUSH_MS);
    });
  } catch {
    // swallowed
  }
}

export function reportError(error: unknown, source: string): void {
  try {
    if (reporting) return;
    const api = apiErrorInfo(error);
    if (api) {
      // An API error: type, status and endpoint only; the server's message can hold anything
      const name = error instanceof Error && error.name && error.name !== 'Error' ? error.name : 'ApiError';
      reportClientError({
        type: name,
        message: `HTTP ${api.status}${api.endpoint ? ` ${api.endpoint}` : ''}`,
        // Only the frames: the stack's first line repeats the server's message
        ...(error instanceof Error && error.stack ? { stack: error.stack.split('\n').filter((line) => /^\s+at\s/.test(line)).join('\n') } : {}),
        source,
      });
    } else if (error instanceof Error) reportClientError({ type: error.name, message: error.message, stack: error.stack, source });
    else if (typeof error === 'string') reportClientError({ type: 'Error', message: error, source });
    else reportClientError({ type: 'Error', message: 'Non-error value thrown', source });
  } catch {
    // swallowed
  }
}

// Sends one batch of up to 10 from the queue; the next one is chained after it resolves. Called by the timer, when the
// page is hidden or closed and when a batch is full. On pagehide that is at most one keepalive batch.
export function flushClientErrors(): void {
  try {
    if (timer) clearTimeout(timer);
    timer = null;
    if (!config || queue.length === 0 || inFlight) return;
    if (Date.now() < blockedUntil) {
      // Still backing off: try again after the pause
      timer = setTimeout(() => flushClientErrors(), Math.max(FLUSH_MS, blockedUntil - Date.now()));
      return;
    }
    guarded(() => {
      inFlight = true;
      send(queue.splice(0, MAX_BATCH)).then(() => {
        inFlight = false;
        if (queue.length > 0) flushClientErrors();
      });
    });
  } catch {
    inFlight = false;
  }
}

// Never rejects. A network failure or a 5xx pauses sending, a 429 pauses by Retry-After, other 4xx drop the batch.
function send(reports: Report[]): Promise<void> {
  try {
    if (!config || typeof fetch !== 'function') return Promise.resolve();
    let token: string | null = null;
    try {
      token = config.getToken?.() ?? null;
    } catch {
      // sent without a token
    }
    const request = fetch(config.endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
      body: JSON.stringify({ reports }),
      keepalive: true,
      credentials: config.credentials ?? 'omit',
    });
    return Promise.resolve(request)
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
    blockedUntil = Date.now() + BACKOFF_MS;
    return Promise.resolve();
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
