import { useAuthStore } from '../../store/authStore';
import type { PlatformSession } from '../types';

// PlatformAccount.useSession in the installed app (the name is the one hooks/useTelegramAuth.ts keeps): the signed-in
// account. The Gate (./Gate.tsx) renders the app's screens only while there is one, so they never see it signing in or fail.
export const useTelegramAuth = (): PlatformSession => {
  const { token, user, isAuthenticated } = useAuthStore();
  return { isAuthenticating: false, error: null, reopen: false, isAuthenticated, token, user };
};
