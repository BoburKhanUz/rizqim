// Who is signed in (PlatformAccount.identity in the installed app): the account's id as text, null when nobody is. A
// module of its own with no imports: lib/session and lib/userStorage read it before anything else is loaded.
let current: string | null = null;

export const identity = (): string | null => current;

// Only ./accountStores.ts calls this: the per-user stores change hands together with it
export function setIdentity(account: string | null): void {
  current = account;
}
