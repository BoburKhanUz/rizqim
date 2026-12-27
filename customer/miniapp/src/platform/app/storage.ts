import type { StateStorage } from 'zustand/middleware';
import { openedBy } from './launchData';
import { followAccount } from './storage/accountStorage';

// Whose storage this page load starts with: nobody's. The session is read from the native plugin after the stores exist;
// the storage below follows the account from then on.
export const launchIdentity = (): string | null => openedBy();

// PlatformAccount.storage: the person's stores under their own keys, the session and the open checkout attempt never in
// localStorage (./storage/accountStorage.ts)
export const accountStorage = (base: StateStorage): StateStorage => followAccount(base);
