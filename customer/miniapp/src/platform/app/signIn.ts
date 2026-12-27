import { endSession, freshToken, renewRefused } from './session/session';
import { identity } from './session/identity';

// PlatformAccount.renew in the installed app: POST /auth/refresh through the native plugin, one at a time. null: the
// session is over (services/api.ts signs out); a rejection: no connection, the person stays signed in.
export function renew(): Promise<string | null> {
  return identity() === null ? Promise.resolve(null) : renewRefused();
}

// PlatformAccount.endsSession in the installed app: only with the server's own reason
export { endsSession } from './session/session';

// PlatformAccount.accessToken in the installed app: the 15-minute token, renewed first when it is about to run out
export function accessToken(): Promise<string | null> {
  return freshToken();
}

// PlatformAccount.leave in the installed app: nothing of the person stays on this phone, their cart included
export function leave(): void {
  void endSession('left');
}
