// The agreement between the sign-in code (C1-W2, this folder) and the native session plugin (C1-N: customer/mobile and
// src/platform/app/native). Plan 3.2 and 8.
//
// The rule it exists for: THE REFRESH TOKEN NEVER REACHES JAVASCRIPT. Every call whose answer can carry one is sent by the
// plugin itself; it writes `refresh_token` to the Keystore-backed store and hands the page the same answer without
// `refresh_token` and `refresh_token_expires_at`. The page sees the 15-minute access token only, and keeps it in memory.
//
// C1-N: put the implementation on the native object as `session` (NativeBridge.session in ../native.ts). In a page without
// one the sign-in says that it cannot work here; a build made with VITE_FAKE_NATIVE=true uses ./fakeSessionBridge.ts.
//
// General rules for the plugin
// - Requests go to `<VITE_API_URL><path>` as JSON with `Accept: application/json`. The page passes no address and no
//   header; the plugin knows the API address of its build (https only in a release).
// - The plugin adds `device: {type: "customer_mobile", uuid, name, platform, app_version}` to `verify`. This `uuid` is the
//   install id: made once per install, kept in the native store, survives a sign-out, is never logged and never reaches
//   the page.
// - To `refresh` it adds `device_uuid`: `data.device.uuid` of the sign-in answer, the server's own id of the device. It is
//   NOT the install id; for any other value the server revokes the whole session.
// - A promise of this interface is never rejected for what the server or the network did: no answer is `status: 0`.
//   It may reject only when the plugin itself is broken, or when the phone cannot open its store now (the page then shows
//   the "try again" text, and never takes it for "signed out").
// - Calls that write the session (the sign-in steps, `refresh`, `signOut`) run one after another inside the plugin: a
//   sign-out waits for a running refresh and then ends the session with the NEWEST refresh token.
// - A sign-out holds from the moment it is asked for: before it waits, the plugin writes to the disk that the person left.
//   From then on `current` is null, the refresh that still runs answers "ended", and a process that dies meanwhile finishes
//   the rest at its next start.
// - Who leaves is whoever is signed in when `signOut` is called. A sign-in step that waits for the server at that moment goes
//   on, and the session it brings stays, also when nobody was signed in: a step that answered 200 is never undone by it.
// - A refresh whose answer got lost is repeated at once, twice at most, while the server still takes the spent token.
// - One plugin state per process: a page or an activity that starts again finds the same session.
// - Nothing of a request or an answer goes to the system log.

import type { ProvedChannel } from '../../../features/signin/codeChannel';

/** POST paths behind each step: the plugin sends to these and to no other. */
export const SESSION_PATHS = {
  verify: '/auth/phone/verify',
  selectAccount: '/auth/phone/select-account',
  approval: '/auth/phone/approval',
  decline: '/auth/phone/approval/decline',
  claim: '/auth/phone/claim',
  refresh: '/auth/refresh',
  signOut: '/auth/logout',
} as const;

/** What the server says of a token it does not know (error.401.json of the API's fixtures). */
const UNAUTHENTICATED = 'Unauthenticated.';

/** Whether an answer to `signOut` counts as heard: 200, or the server's own 401. The plugin and both its stand-ins do the same. */
export const isSignOutHeard = (status: number, reason: unknown, message: unknown): boolean =>
  status === 200 || (status === 401 && (typeof reason === 'string' || message === UNAUTHENTICATED));

/** Whether an answer to `refresh` ends the session: the server always says why, a bare 401 or 403 can be anybody's on the way. */
export const isSessionRefused = (status: number, reason: unknown): reason is string => (status === 401 || status === 403) && typeof reason === 'string';

/** Never in anything handed to the page, at any depth. */
export const NATIVE_ONLY_FIELDS = ['refresh_token', 'refresh_token_expires_at'] as const;

/** The server's answer as it came, minus NATIVE_ONLY_FIELDS. */
export interface SessionAnswer {
  /**
   * The HTTP status; 0: no answer (no connection, TLS failure, time-out). Mostly within 20 s, but nothing promises that: the
   * phone's time-outs are for each address of the server (8 s) and each wait for bytes (12 s), without the name lookup.
   * The server may have heard the request, even twice (HttpWire.java). 503: also the plugin's own "not now".
   */
  status: number;
  /** `data` of the body: an object, or null when there is none (`[]` from PHP is null too). */
  data: Record<string, unknown> | null;
  /** `message` of the body, '' when there is none. */
  message: string;
  /** The Retry-After header in seconds, on 429 and 503; null: not said. */
  retryAfter: number | null;
}

/** The session the plugin holds, as much of it as the page may know. */
export interface HeldSession {
  accessToken: string;
  /** ISO 8601. The page renews a minute before it. */
  accessTokenExpiresAt: string;
}

export type RefreshOutcome =
  /** A new pair was stored; this is its access token. */
  | { state: 'renewed'; session: HeldSession }
  /**
   * The server refused the refresh token (401 or 403 with its `reason`), or there is none, or the person signed out
   * meanwhile: the plugin wiped the session. What the page put into `store` is still there, for the same person's next
   * sign-in, but for `account_erased`: then it is gone too.
   */
  | { state: 'ended'; reason: string | null }
  /** No answer, 429, 5xx, or a 401 without the server's `reason`: the session is untouched and may be tried again. */
  | { state: 'unavailable'; status: number };

export interface SessionDevice {
  /** The server's id of this device in the session that is held; null: signed out. */
  sessionDevice: string | null;
  platform: 'android' | 'ios';
  /** Semver, sent as X-Rizqim-App-Version with GET /app/config. */
  appVersion: string;
}

export interface SessionBridge {
  /* The sign-in steps. When `status` is 200 and `data.token` is there, the plugin stores the pair BEFORE it resolves
     (replacing any session it held), so a killed app is signed in when it opens again. */
  /** `channel` is sent as it came, and left out when it is: only a code from the bot has one. */
  verify(input: { phone: string; code: string; channel?: ProvedChannel }): Promise<SessionAnswer>;
  selectAccount(input: { selection_token: string; ref: string }): Promise<SessionAnswer>;
  approval(input: { approval_token: string }): Promise<SessionAnswer>;
  decline(input: { approval_token: string }): Promise<SessionAnswer>;
  claim(input: { claim_token: string; answer: 'mine' | 'not_mine' }): Promise<SessionAnswer>;

  /**
   * The stored session, also when its access token ran out (the page then calls `refresh`); null: signed out. No request.
   * Rejects when the phone cannot say.
   */
  current(): Promise<HeldSession | null>;

  /** Spends the stored refresh token. The plugin runs one at a time: a call made meanwhile gets the same outcome. */
  refresh(): Promise<RefreshOutcome>;

  /**
   * Ends the session: POST /auth/logout, ALWAYS with `refresh_token` in the body (and the access token as the bearer when
   * there is one), and wipes the session and `store` whatever the server said. Not heard (`told: false`, isSignOutHeard), the plugin
   * keeps that refresh token in a slot of its own, used for nothing but sending this sign-out again: whenever the app comes
   * to the front, and before every step of a sign-in. When the phone cannot open its store just then, the sealed token stays
   * where it lies and is sent once it can; until then a sign-in answers 503.
   * `held: false`, left out otherwise: the phone could neither write the sign-out down nor delete what it had stored. Nobody is
   * signed in until the app is closed, but the next start may find the former person again: the page says so.
   */
  signOut(): Promise<{ told: boolean; held?: false }>;

  device(): Promise<SessionDevice>;

  /**
   * Small values that must not lie in the WebView's localStorage (the signed-in person, the open checkout attempt, the
   * number a sign-in code was sent to). Works signed out too.
   * Encrypted at rest, wiped by `signOut` and when another person signs in. Keys: [a-z0-9_.:-]{1,64}, 32 at most; values up
   * to 64 KB.
   */
  store: {
    get(key: string): Promise<string | null>;
    set(key: string, value: string): Promise<void>;
    remove(key: string): Promise<void>;
  };

  /**
   * One-time code from the SMS, where the platform hands it over without a permission (Android: SMS User Consent, which asks
   * the person; no READ_SMS). Calls `onCode` with the six digits at most once. Returns the function that stops listening.
   * Optional: without it the keyboard's own suggestion (autocomplete="one-time-code") is what there is.
   */
  listenForCode?(onCode: (code: string) => void): () => void;
}
