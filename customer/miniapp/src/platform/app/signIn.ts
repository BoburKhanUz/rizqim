// PlatformAccount.renew in the installed app. C1-W2: POST /auth/refresh, one at a time. Until then a 401 cannot be
// recovered: null signs the account out (services/api.ts).
export function renew(): Promise<string | null> {
  return Promise.resolve(null);
}

// PlatformAccount.accessToken in the installed app. C1-W2: the current 15-minute token, renewed first when it is about
// to run out (the socket's channel auth asks on every reconnect, lib/realtime.ts). Until then nobody is signed in.
export function accessToken(): Promise<string | null> {
  return Promise.resolve(null);
}
