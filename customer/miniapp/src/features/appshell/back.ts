// The system back of the installed app (Android's button and gesture), one step per press:
//   1. an open window (sheet, dialog, picker): the one opened last is closed          (platform/hooks: useBackLayer)
//   2. a page that is not a tab: back in the history, or the catalog when there is none
//   3. a tab: the catalog
//   4. the catalog: the app goes to the background (it is never closed)
// In Telegram none of it runs: Telegram's own BackButton is hooks/useTelegramBackButton.ts.

export interface BackState {
  /** How many windows are open over the page. */
  layers: number;
  pathname: string;
  /** The paths of the tabs (components/navigation/navItems.ts, getRootPaths). */
  tabs: ReadonlySet<string>;
  /** There is a page of the app behind this one. */
  hasHistory: boolean;
}

export type BackStep =
  | { kind: 'layer' }
  | { kind: 'history' }
  | { kind: 'go'; to: string }
  | { kind: 'tab'; to: string }
  | { kind: 'background' };

const HOME = '/';

export function nextBackStep({ layers, pathname, tabs, hasHistory }: BackState): BackStep {
  if (layers > 0) return { kind: 'layer' };
  const path = pathname.replace(/\/+$/, '') || HOME;
  if (path === HOME) return { kind: 'background' };
  // Behind the confirmation is the cart that was just ordered: the way on is the order itself
  if (path === '/success') return { kind: 'go', to: '/orders' };
  if (tabs.has(path)) return { kind: 'tab', to: HOME };
  return hasHistory ? { kind: 'history' } : { kind: 'go', to: HOME };
}

type Close = () => void;
type PageBack = (toBackground: () => void) => void;

// The open windows, in the order they were opened, and the way back of the page under them (null: no page is shown,
// the sign-in screens stand there)
let layers: Close[] = [];
let pageBack: PageBack | null = null;

// The system is listened to only while there is something of the app to go back in. Otherwise (nobody is signed in and
// no window is open) the press is the shell's own: the app goes to the background
let connect: (() => () => void) | null = null;
let disconnect: (() => void) | null = null;

function follow(): void {
  const needed = connect !== null && (layers.length > 0 || pageBack !== null);
  if (needed && !disconnect) disconnect = connect!();
  else if (!needed && disconnect) {
    disconnect();
    disconnect = null;
  }
}

/** Ties the presses to the shell's back (NativeBridge.onBack); returns the function that unties them. */
export function connectBack(onBack: (listener: () => void) => () => void, toBackground: () => void): () => void {
  const mine = () => onBack(() => pressBack(toBackground));
  connect = mine;
  follow();
  return () => {
    if (connect !== mine) return;
    connect = null;
    follow();
  };
}

export const hasBackLayer = (): boolean => layers.length > 0;

/** A window was opened; returns what to call when it is gone. `close` may do nothing: the press is then swallowed. */
export function openBackLayer(close: Close): () => void {
  const layer: Close = () => close();
  layers = [...layers, layer];
  follow();
  return () => {
    layers = layers.filter((other) => other !== layer);
    follow();
  };
}

/** What a press does with no window open; returns the function that takes it back. */
export function setPageBack(back: PageBack): () => void {
  pageBack = back;
  follow();
  return () => {
    if (pageBack === back) pageBack = null;
    follow();
  };
}

/** One press of the system back. */
export function pressBack(toBackground: () => void): void {
  const top = layers.at(-1);
  if (top) top();
  else if (pageBack) pageBack(toBackground);
  else toBackground();
}

export function resetBackForTests(): void {
  layers = [];
  pageBack = null;
  follow();
  connect = null;
}
