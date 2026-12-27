// Stands in for ../../launchData in the sample build: the sample person has the app open.
import { alwaysOnline } from './http';
import { DEMO_IDENTITY } from './backend';

// Before anything renders: this module is what every per-user store asks first
alwaysOnline();

export function openedBy(): string | null {
  return DEMO_IDENTITY;
}

// What of a user openedBy() names
export function accountOf(user: { telegram_id?: string | number | null } | null | undefined): string | number | null | undefined {
  return user?.telegram_id;
}

export function launchInitData(): string | null {
  return null;
}

export function launchStart(): { param: string | undefined; launch: string } {
  return { param: undefined, launch: '' };
}
