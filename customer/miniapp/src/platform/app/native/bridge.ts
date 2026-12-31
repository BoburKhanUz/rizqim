// NativeBridge over the shell's plugins (./capacitor.ts hands them in; the tests hand in fakes). Everything the phone
// tells the app comes in here: the back button, the way to the front, links, tapped notifications, the push token.
import type { PushPermission } from '../../types';
import type { NativeBridge } from '../native';
import type { SessionBridge } from '../session/SessionBridge';
import { pathOfPush, readLink } from './links';
import { createSessionBridge, type SessionPlugin } from './session';

interface Listening<Events> {
  addListener<Name extends keyof Events & string>(event: Name, listener: (event: Events[Name]) => void): Promise<unknown>;
}

/** The parts of the Capacitor plugins this app uses, and its own two (customer/mobile/android). */
export interface ShellPlugins {
  platform: 'android' | 'ios';
  shell: {
    /** `push`: the package has Firebase's values and the phone has Google's services. */
    info(): Promise<{ push: boolean }>;
    openExternal(options: { url: string }): Promise<void>;
    copiedText(options: { after: number }): Promise<{ text?: string; at?: number }>;
    ready(): Promise<void>;
  };
  app: Listening<{ backButton: unknown; appStateChange: { isActive: boolean }; appUrlOpen: { url: string } }> & { minimizeApp(): Promise<void> };
  browser: Listening<{ browserFinished: unknown }> & { open(options: { url: string }): Promise<void> };
  push: Listening<{
    registration: { value: string };
    registrationError: unknown;
    pushNotificationActionPerformed: { notification: { id?: string; data?: unknown } };
  }> & {
    checkPermissions(): Promise<{ receive: string }>;
    requestPermissions(): Promise<{ receive: string }>;
    register(): Promise<void>;
  };
  session: SessionPlugin;
}

/** What the phone's events do in the app (./effects.ts); loaded apart, since it knows the stores. */
export interface Effects {
  /** Who is signed in; null: nobody. */
  account(): string | null;
  onAccount(listener: () => void): void;
  /** Tells the server this phone's push token. Rejects when it was not heard. */
  sendToken(token: string): Promise<void>;
  /** Asks the server again for what is on the screen. */
  reread(): void;
  openPath(path: string): void;
}

const TOKEN_WAIT_MS = 10_000;
const LAST_TAP_KEY = 'rizqim-last-push';

const quiet = () => {};

function readPermission(receive: string): PushPermission {
  if (receive === 'granted' || receive === 'denied') return receive;
  return 'prompt';
}

const textsOf = (data: unknown): Record<string, string> =>
  Object.fromEntries(Object.entries(typeof data === 'object' && data !== null ? data : {}).filter((entry): entry is [string, string] => typeof entry[1] === 'string'));

// Android hands the notification that started the app over again when the app is opened from the recents after its
// process was closed. localStorage: it has to outlive the process
function isRepeatedTap(id: string | undefined): boolean {
  if (!id) return false;
  try {
    if (localStorage.getItem(LAST_TAP_KEY) === id) return true;
    localStorage.setItem(LAST_TAP_KEY, id);
  } catch {
    // No storage: every tap counts as new
  }
  return false;
}

/** Runs `then` once the page has something on it and that is on the screen. */
function whenDrawn(then: () => void): void {
  const root = document.getElementById('root');
  const drawn = () => void requestAnimationFrame(() => requestAnimationFrame(then));
  if (!root || root.childNodes.length > 0) return drawn();
  const observer = new MutationObserver(() => {
    if (root.childNodes.length === 0) return;
    observer.disconnect();
    drawn();
  });
  observer.observe(root, { childList: true });
}

function createPush({ shell, push }: ShellPlugins, effects: () => Promise<Effects>) {
  const opened = new Set<(data: Record<string, string>) => void>();
  // Tapped while nobody listened (the app was closed, or nobody was signed in): kept for the first who does
  let unheard: Record<string, string> | null = null;
  const waiting = new Set<(token: string | null) => void>();
  let token: string | null = null;
  // Whose phone the server knows this token for
  let sent = '';

  const answerWaiting = () => {
    for (const answer of [...waiting]) answer(token);
    waiting.clear();
  };

  const send = async () => {
    const { account, sendToken } = await effects();
    const who = account();
    const now = `${who}|${token}`;
    if (!who || !token || sent === now) return;
    sent = now;
    await sendToken(token).catch(() => {
      if (sent === now) sent = '';
    });
  };

  const supported = shell.info().then(({ push: has }) => has, () => false);
  void supported.then((has) => {
    if (!has) return;
    void push.addListener('registration', ({ value }) => {
      token = value;
      answerWaiting();
      void send();
    });
    void push.addListener('registrationError', answerWaiting);
    void push.addListener('pushNotificationActionPerformed', ({ notification }) => {
      if (isRepeatedTap(notification.id)) return;
      const data = textsOf(notification.data);
      if (opened.size === 0) unheard = data;
      for (const listener of [...opened]) listener(data);
      const path = pathOfPush(data);
      if (path !== null) void effects().then(({ openPath }) => openPath(path));
    });
  });

  const permission = async (): Promise<PushPermission> => ((await supported) ? readPermission((await push.checkPermissions()).receive) : 'unsupported');

  const getToken = async (): Promise<string | null> => {
    if ((await permission()) !== 'granted') return null;
    if (token) return token;
    return new Promise((resolve) => {
      const timer = setTimeout(() => answer(null), TOKEN_WAIT_MS);
      const answer = (value: string | null) => {
        clearTimeout(timer);
        waiting.delete(answer);
        resolve(value);
      };
      waiting.add(answer);
      push.register().catch(() => answer(null));
    });
  };

  // While somebody is signed in and notifications are allowed, the server knows this phone's token
  const sync = async () => {
    const { account } = await effects();
    if (!account()) {
      // The sign-out took the token off the phone's record (docs/PUSH.md, 4)
      sent = '';
      return;
    }
    if (token) return send();
    // A new token sends itself (`registration`)
    await getToken().catch(quiet);
  };
  void effects().then(({ onAccount }) => {
    onAccount(() => void sync());
    void sync();
  });

  return {
    sync,
    access: {
      permission,
      request: async () => {
        if (!(await supported)) return 'unsupported';
        const answer = readPermission((await push.requestPermissions()).receive);
        if (answer === 'granted') void sync();
        return answer;
      },
      token: getToken,
      onOpen: (listener) => {
        opened.add(listener);
        if (unheard) {
          const data = unheard;
          unheard = null;
          listener(data);
        }
        return () => opened.delete(listener);
      },
    } satisfies NativeBridge['push'],
  };
}

export function createBridge(plugins: ShellPlugins, effects: () => Promise<Effects>): NativeBridge & { session: SessionBridge } {
  const { shell, app, browser } = plugins;
  const backs = new Set<() => void>();
  const actives = new Set<() => void>();
  const push = createPush(plugins, effects);

  const toBackground = () => void app.minimizeApp().catch(quiet);
  const openExternal = (url: string) => void shell.openExternal({ url }).catch(quiet);
  const reread = () => void effects().then((app) => app.reread());

  void app.addListener('backButton', () => {
    if (backs.size === 0) return toBackground();
    for (const back of [...backs]) back();
  });
  void app.addListener('appStateChange', ({ isActive }) => {
    if (!isActive) return;
    for (const active of [...actives]) active();
    void push.sync();
  });
  void app.addListener('appUrlOpen', ({ url }) => {
    if (readLink(url) === 'payReturn') reread();
  });
  // The payment tab was closed by hand: paid or not, only the server says
  void browser.addListener('browserFinished', reread);

  whenDrawn(() => void shell.ready().catch(quiet));

  return {
    // Not in the app (plan, section 10): the shell has no vibration plugin
    haptic: quiet,
    openExternal,
    openPayment: (url) => {
      if (!/^https:\/\/[^/]/i.test(url)) return;
      browser.open({ url }).catch(() => openExternal(url));
    },
    share: (url, text) => openExternal(`https://t.me/share/url?url=${encodeURIComponent(url)}&text=${encodeURIComponent(text)}`),
    restart: () => window.location.reload(),
    onBack: (listener) => {
      backs.add(listener);
      return () => backs.delete(listener);
    },
    toBackground,
    onActive: (listener) => {
      actives.add(listener);
      return () => actives.delete(listener);
    },
    // No link of the first version carries a start parameter (plan 3.6)
    startLink: () => undefined,
    onStartLink: () => quiet,
    copiedText: (after) =>
      shell.copiedText({ after }).then(
        ({ text, at }) => (typeof text === 'string' && typeof at === 'number' ? { text, at } : null),
        () => null,
      ),
    // The shell makes the page smaller for the keyboard (Capacitor's SystemBars), so it never covers anything; that it
    // is open the page sees from its own height (features/appshell/keyboard.ts)
    keyboard: () => ({ open: false, height: 0 }),
    onKeyboard: () => quiet,
    hostName: () => plugins.platform,
    push: push.access,
    session: createSessionBridge(plugins.session),
  };
}
