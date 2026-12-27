// What Telegram handed this page at launch, read from window.Telegram.WebApp each time it is asked (the SDK fills it,
// ./storage.ts; a launch by another account is a new page). Plain reads: nothing here loads the SDK.

// PlatformAccount.identity: the Telegram user who has the app open, from this launch's initData. null: none.
export function openedBy(): string | null {
  const id = window.Telegram?.WebApp?.initDataUnsafe?.user?.id;
  return id === undefined || id === null || String(id) === '' ? null : String(id);
}

// What of a user openedBy() names: the Telegram account behind it
export function accountOf(user: { telegram_id?: string | number | null } | null | undefined): string | number | null | undefined {
  return user?.telegram_id;
}

// The launch data (initData), or null when there is none
export function launchInitData(): string | null {
  try {
    return window.Telegram?.WebApp?.initData || null;
  } catch {
    return null;
  }
}

// The start_param of this launch and the data that tells it from the next launch (lib/launchStart.ts)
export function launchStart(): { param: string | undefined; launch: string } {
  const webApp = window.Telegram?.WebApp;
  return { param: webApp?.initDataUnsafe?.start_param, launch: webApp?.initData ?? '' };
}
