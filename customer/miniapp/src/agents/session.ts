import { create } from 'zustand';
import { getInitData } from '../lib/telegram';
import { call, isReason, NoAnswer, Refusal, sayRefusal, setIsOff, setRenew, setToken, type Me, type Session } from './api';
import { forgetAgent, openDrafts } from './drafts/store';

// Opening the app is the sign-in: Telegram's launch data goes to the server, which knows the agent by it
type Phase = 'starting' | 'consent' | 'ready' | 'refused' | 'off' | 'offline' | 'outside';

interface State {
  phase: Phase;
  me: Me | null;
  consent: { version: string; text: string } | null;
  /** Why not, in the server's words. */
  message: string;
  /** Trying again cannot help: the app is to be opened anew. */
  final: boolean;
  busy: boolean;
  enter(accept?: string): Promise<void>;
}

// A blocked agent is not named by the server any more: whose drafts are theirs is kept by the Telegram account
const whoKey = (initData: string): string | null => {
  try {
    const { id } = JSON.parse(new URLSearchParams(initData).get('user') ?? '') as { id?: number };
    return id ? `rizqim-agents:who:${id}` : null;
  } catch {
    return null;
  }
};
const who = {
  keep(agent: number): void {
    const key = whoKey(getInitData());
    try {
      if (key) localStorage.setItem(key, String(agent));
    } catch {
      // storage is off: there are no drafts in it either
    }
  },
  /** The agent is blocked: what the phone has of theirs goes. */
  async forget(): Promise<void> {
    const key = whoKey(getInitData());
    try {
      const agent = Number(key && localStorage.getItem(key)) || useSession.getState().me?.id;
      if (agent) await forgetAgent(agent);
      if (key) localStorage.removeItem(key);
    } catch {
      // storage is off
    }
  },
};

let entering: Promise<void> | null = null;

export const useSession = create<State>((set, get) => ({
  phase: 'starting',
  me: null,
  consent: null,
  message: '',
  final: false,
  busy: false,
  enter(accept) {
    entering ??= (async () => {
      set({ busy: true });
      try {
        const initData = getInitData();
        if (!initData) return set({ phase: 'outside' });
        const session = await call<Session>('POST', '/session', { body: { init_data: initData, ...(accept ? { accept } : {}) }, signingIn: true });
        if (session.needs_consent) return set({ phase: 'consent', consent: session.needs_consent });
        setToken(session.token);
        const me = await call<Me>('GET', '/me', { signingIn: true });
        who.keep(me.id);
        openDrafts(me.id);
        set({ phase: 'ready', me });
      } catch (error) {
        if (error instanceof NoAnswer) {
          // In the middle of work the screens stay: what is typed is on the phone
          if (get().phase !== 'ready') set({ phase: get().phase === 'consent' ? 'consent' : 'offline', message: sayRefusal(error) });
        } else if (error instanceof Refusal && error.status === 404) set({ phase: 'off' });
        else {
          set({ phase: 'refused', message: sayRefusal(error), final: isReason(error, 'launch_invalid') });
          if (isReason(error, 'blocked')) await who.forget();
        }
      } finally {
        set({ busy: false });
      }
    })().finally(() => {
      entering = null;
    });
    return entering;
  },
}));

// The token has run out: the same launch signs in again while Telegram's signature is still fresh, else the person opens the
// app anew. Nothing typed is lost either way, it is on the phone.
let renewing: Promise<boolean> | null = null;
setRenew(() => {
  renewing ??= (async () => {
    setToken(null);
    await useSession.getState().enter();
    return useSession.getState().phase === 'ready';
  })().finally(() => {
    renewing = null;
  });
  return renewing;
});

// A 404 is either of one place or of the whole app, switched off meanwhile: the agent's own page tells which
setIsOff(async () => {
  try {
    await call<Me>('GET', '/me', { signingIn: true });
    return false;
  } catch (error) {
    if (!(error instanceof Refusal && error.status === 404)) throw error;
    useSession.setState({ phase: 'off' });
    return true;
  }
});

export const useMe = (): Me => {
  const me = useSession((state) => state.me);
  if (!me) throw new Error('No agent is signed in');
  return me;
};
