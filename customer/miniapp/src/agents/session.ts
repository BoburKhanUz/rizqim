import { create } from 'zustand';
import { getInitData } from '../lib/telegram';
import { call, NoAnswer, Refusal, sayRefusal, setRenew, setToken, type Me, type Session } from './api';
import { openDrafts } from './drafts/store';

// Opening the app is the sign-in: Telegram's launch data goes to the server, which knows the agent by it
type Phase = 'starting' | 'consent' | 'ready' | 'refused' | 'off' | 'offline' | 'outside';

interface State {
  phase: Phase;
  me: Me | null;
  consent: { version: string; text: string } | null;
  /** Why not, in the server's words. */
  message: string;
  busy: boolean;
  enter(accept?: string): Promise<void>;
}

let entering: Promise<void> | null = null;

export const useSession = create<State>((set, get) => ({
  phase: 'starting',
  me: null,
  consent: null,
  message: '',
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
        openDrafts(me.id);
        set({ phase: 'ready', me });
      } catch (error) {
        if (error instanceof NoAnswer) {
          // In the middle of work the screens stay: what is typed is on the phone
          if (get().phase !== 'ready') set({ phase: get().phase === 'consent' ? 'consent' : 'offline', message: sayRefusal(error) });
        } else if (error instanceof Refusal && error.status === 404) set({ phase: 'off' });
        else set({ phase: 'refused', message: sayRefusal(error) });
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

export const useMe = (): Me => {
  const me = useSession((state) => state.me);
  if (!me) throw new Error('No agent is signed in');
  return me;
};
