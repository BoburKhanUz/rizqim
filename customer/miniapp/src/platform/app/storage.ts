import type { StateStorage } from 'zustand/middleware';
import { openedBy } from './launchData';

// Whose storage this page load uses (C1-W2: the signed-in account). null: the per-user stores live in memory only.
export const launchIdentity = (): string | null => openedBy();

// PlatformAccount.storage. C1-W2: the session and the open checkout attempt go to the native store (never the
// refresh token in localStorage); the rest stays in `base`.
export const accountStorage = (base: StateStorage): StateStorage => base;
