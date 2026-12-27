// The installed app has no launch data: nobody is known until the account signs in (./session/identity.ts, cleared on
// sign-out), and what opened the app comes from the shell (./native.ts).
import { native } from './native';
import { identity } from './session/identity';

// PlatformAccount.identity: the signed-in account
export function openedBy(): string | null {
  return identity();
}

// What of a user openedBy() names: here the account's own id (an account opened in the app has no Telegram)
export function accountOf(user: { id?: number } | null | undefined): string | number | null | undefined {
  return user?.id;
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
