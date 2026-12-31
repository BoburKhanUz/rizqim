// ../session/SessionBridge.ts over the app's own native plugin (customer/mobile/android, uz.rizqim.app.session). The
// plugin does the work: it sends the requests, keeps the tokens and answers without the refresh token.
import type { ProvedChannel } from '../../../features/signin/codeChannel';
import type { HeldSession, RefreshOutcome, SessionAnswer, SessionBridge, SessionDevice } from '../session/SessionBridge';

export interface SessionPlugin {
  verify(input: { phone: string; code: string; channel?: ProvedChannel }): Promise<SessionAnswer>;
  selectAccount(input: { selection_token: string; ref: string }): Promise<SessionAnswer>;
  approval(input: { approval_token: string }): Promise<SessionAnswer>;
  decline(input: { approval_token: string }): Promise<SessionAnswer>;
  claim(input: { claim_token: string; answer: string }): Promise<SessionAnswer>;
  current(): Promise<{ session: HeldSession | null }>;
  refresh(): Promise<RefreshOutcome>;
  signOut(): Promise<{ told: boolean; held?: false }>;
  device(): Promise<SessionDevice>;
  storeGet(input: { key: string }): Promise<{ value: string | null }>;
  storeSet(input: { key: string; value: string }): Promise<void>;
  storeRemove(input: { key: string }): Promise<void>;
}

const NO_ANSWER: SessionAnswer = { status: 0, data: null, message: '', retryAfter: null };
const noAnswer = () => NO_ANSWER;

export function createSessionBridge(plugin: SessionPlugin): SessionBridge {
  return {
    verify: ({ phone, code, channel }) => plugin.verify({ phone, code, ...(channel && { channel }) }).catch(noAnswer),
    selectAccount: ({ selection_token, ref }) => plugin.selectAccount({ selection_token, ref }).catch(noAnswer),
    approval: ({ approval_token }) => plugin.approval({ approval_token }).catch(noAnswer),
    decline: ({ approval_token }) => plugin.decline({ approval_token }).catch(noAnswer),
    claim: ({ claim_token, answer }) => plugin.claim({ claim_token, answer }).catch(noAnswer),
    current: () => plugin.current().then(({ session }) => session ?? null),
    refresh: () => plugin.refresh().catch(() => ({ state: 'unavailable', status: 0 }) as const),
    signOut: () => plugin.signOut().catch(() => ({ told: false })),
    device: () => plugin.device(),
    store: {
      get: (key) => plugin.storeGet({ key }).then(({ value }) => value ?? null),
      set: (key, value) => plugin.storeSet({ key, value }),
      remove: (key) => plugin.storeRemove({ key }),
    },
  };
}
