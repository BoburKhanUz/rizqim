// The installed app has no launch data: nobody is known until the account signs in (C1-W2 fills `openedBy` with the
// signed-in account, cleared on sign-out), and what opened the app comes from the shell (./native.ts).
import { native } from './native';

// PlatformAccount.identity
export function openedBy(): string | null {
  return null;
}

export function launchInitData(): string | null {
  return null;
}

// What opened the app, and the id of that opening: the same link opened again is a new launch, so the once-per-launch
// marks (lib/launchStart.ts) do not swallow it in a process that lives for days
export function launchStart(): { param: string | undefined; launch: string } {
  const opened = native().startLink();
  return opened ? { param: opened.param, launch: `${opened.id}|${opened.param}` } : { param: undefined, launch: '' };
}
