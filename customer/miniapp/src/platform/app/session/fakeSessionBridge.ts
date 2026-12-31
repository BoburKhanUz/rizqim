// A stand-in for the native session plugin in a plain browser: the unit tests and the web demo of the app build. It talks to
// the API with fetch and, like the plugin, hands out answers without the refresh token. It is in JavaScript, so it protects
// nothing: a release build never holds it (./bridge.ts). The e2e's fake keeps its half outside the page (e2e/app/sessionServer.ts).
import { isSessionRefused, isSignOutHeard, NATIVE_ONLY_FIELDS, SESSION_PATHS, type HeldSession, type RefreshOutcome, type SessionAnswer, type SessionBridge, type SessionDevice } from './SessionBridge';

interface FakeOptions {
  baseUrl?: string;
  device?: Omit<SessionDevice, 'sessionDevice'>;
  send?: typeof fetch;
}

type Body = Record<string, unknown>;

interface Session extends HeldSession {
  refreshToken: string;
  device: string;
  /** Its person signed out and waits for a running renewal: nobody's session, only to be revoked. */
  leaving?: boolean;
}

const INSTALL_ID = '0190a3b0-0000-7000-8000-00000000feed';

const isRecord = (value: unknown): value is Body => typeof value === 'object' && value !== null && !Array.isArray(value);

function withoutNativeFields(value: unknown): unknown {
  if (Array.isArray(value)) return value.map(withoutNativeFields);
  if (!isRecord(value)) return value;
  return Object.fromEntries(
    Object.entries(value).filter(([name]) => !(NATIVE_ONLY_FIELDS as readonly string[]).includes(name)).map(([name, inner]) => [name, withoutNativeFields(inner)]),
  );
}

export function createFakeSessionBridge(options: FakeOptions = {}): SessionBridge {
  const baseUrl = options.baseUrl ?? (import.meta.env.VITE_API_URL || '/api/v1');
  const send: typeof fetch = options.send ?? ((...args) => fetch(...args));
  const device = options.device ?? { platform: 'android' as const, appVersion: '0.0.0' };
  const values = new Map<string, string>();
  let held: Session | null = null;
  let account: unknown = null;
  let refreshing: Promise<RefreshOutcome> | null = null;

  const post = async (path: string, body: Body, bearer?: string): Promise<{ answer: SessionAnswer; data: Body | null }> => {
    try {
      const response = await send(`${baseUrl}${path}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(bearer ? { Authorization: `Bearer ${bearer}` } : {}) },
        body: JSON.stringify(body),
      });
      const parsed: unknown = await response.json().catch(() => null);
      const data = isRecord(parsed) && isRecord(parsed.data) ? parsed.data : null;
      const wait = Number(response.headers?.get('Retry-After') ?? NaN);
      return {
        data,
        answer: {
          status: response.status,
          data: withoutNativeFields(data) as Body | null,
          message: isRecord(parsed) && typeof parsed.message === 'string' ? parsed.message : '',
          retryAfter: Number.isFinite(wait) ? wait : null,
        },
      };
    } catch {
      return { data: null, answer: { status: 0, data: null, message: '', retryAfter: null } };
    }
  };

  const sessionOf = (data: Body | null): Session | null =>
    data && typeof data.token === 'string' && typeof data.refresh_token === 'string'
      ? { accessToken: data.token, accessTokenExpiresAt: String(data.token_expires_at ?? ''), refreshToken: data.refresh_token, device: isRecord(data.device) ? String(data.device.uuid) : '' }
      : null;

  const step = async (path: string, body: Body): Promise<SessionAnswer> => {
    const { answer, data } = await post(path, body);
    const session = answer.status === 200 ? sessionOf(data) : null;
    if (session) {
      // Whoever is leaving meanwhile has their own (signOut)
      held = session;
      const next = isRecord(data?.user) ? data.user.id : undefined;
      if (next === undefined || next !== account) values.clear();
      account = next;
    }
    return answer;
  };

  const wipe = () => {
    held = null;
    account = null;
    values.clear();
  };

  const runRefresh = async (): Promise<RefreshOutcome> => {
    const mine = held;
    if (!mine || mine.leaving) return { state: 'ended', reason: null };
    const { answer, data } = await post(SESSION_PATHS.refresh, { refresh_token: mine.refreshToken, device_uuid: mine.device });
    const session = answer.status === 200 ? sessionOf(data) : null;
    if (session) Object.assign(mine, session, { device: session.device || mine.device });
    // Signed out meanwhile (the new pair is the one to revoke), or somebody else signed in
    if (mine.leaving || held !== mine) return { state: 'ended', reason: null };
    if (session) return { state: 'renewed', session: { accessToken: mine.accessToken, accessTokenExpiresAt: mine.accessTokenExpiresAt } };
    const reason = answer.data?.reason;
    if (isSessionRefused(answer.status, reason)) {
      if (reason === 'account_erased') wipe();
      else held = null;
      return { state: 'ended', reason };
    }
    return { state: 'unavailable', status: answer.status };
  };

  return {
    verify: ({ phone, code, channel }) =>
      step(SESSION_PATHS.verify, { phone, code, ...(channel && { channel }), device: { type: 'customer_mobile', uuid: INSTALL_ID, name: 'Web', platform: device.platform, app_version: device.appVersion } }),
    selectAccount: (input) => step(SESSION_PATHS.selectAccount, { ...input }),
    approval: (input) => step(SESSION_PATHS.approval, { ...input }),
    decline: (input) => step(SESSION_PATHS.decline, { ...input }),
    claim: (input) => step(SESSION_PATHS.claim, { ...input }),
    current: () => Promise.resolve(held && !held.leaving ? { accessToken: held.accessToken, accessTokenExpiresAt: held.accessTokenExpiresAt } : null),
    refresh: () => (refreshing ??= runRefresh().finally(() => (refreshing = null))),
    signOut: async () => {
      // Whoever is signed in now; a step on its way brings somebody else, who stays
      const ending = held;
      account = null;
      values.clear();
      if (!ending) return { told: true };
      ending.leaving = true;
      await refreshing;
      if (held === ending) wipe();
      const { answer } = await post(SESSION_PATHS.signOut, { refresh_token: ending.refreshToken }, ending.accessToken);
      return { told: isSignOutHeard(answer.status, answer.data?.reason, answer.message) };
    },
    device: () => Promise.resolve({ ...device, sessionDevice: held && !held.leaving ? held.device : null }),
    store: {
      get: (key) => Promise.resolve(values.get(key) ?? null),
      set: (key, value) => Promise.resolve(void values.set(key, value)),
      remove: (key) => Promise.resolve(void values.delete(key)),
    },
  };
}
