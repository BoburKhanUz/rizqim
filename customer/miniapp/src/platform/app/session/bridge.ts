// The native session plugin of this page (./SessionBridge.ts). A test build (VITE_FAKE_NATIVE=true) whose fake native object
// brings none gets the in-page fake; a release without the plugin gets one that says so and never signs anyone in.
import { native } from '../native';
import type { SessionAnswer, SessionBridge } from './SessionBridge';
import { createFakeSessionBridge } from './fakeSessionBridge';

/** SessionAnswer.status of a page that has no session plugin at all (not an HTTP status, not "no connection"). */
export const NO_PLUGIN = -1;

const missing: SessionAnswer = { status: NO_PLUGIN, data: null, message: '', retryAfter: null };
const none = () => Promise.resolve(missing);

const unavailable: SessionBridge = {
  verify: none,
  selectAccount: none,
  approval: none,
  decline: none,
  claim: none,
  current: () => Promise.resolve(null),
  refresh: () => Promise.resolve({ state: 'ended', reason: null }),
  signOut: () => Promise.resolve({ told: false }),
  device: () => Promise.reject(new Error('no session plugin')),
  store: { get: () => Promise.resolve(null), set: () => Promise.resolve(), remove: () => Promise.resolve() },
};

let inPage: SessionBridge | null = null;

export function sessionBridge(): SessionBridge {
  const own = native().session;
  if (own) return own;
  if (import.meta.env.VITE_FAKE_NATIVE === 'true') return (inPage ??= createFakeSessionBridge());
  return unavailable;
}
