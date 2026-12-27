import type { PlatformSession } from '../types';

const SIGNED_OUT: PlatformSession = { isAuthenticating: false, error: null, reopen: false, isAuthenticated: false, token: null, user: null };

// PlatformAccount.useSession in the installed app (the name is the one hooks/useTelegramAuth.ts keeps). C1-W2: the
// session of the signed-in account. Until then nobody is signed in, and the Gate (./Gate.tsx) never lets the app's
// screens render.
export const useTelegramAuth = (): PlatformSession => SIGNED_OUT;
