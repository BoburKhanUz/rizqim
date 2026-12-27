import type { PlatformShell } from '../types';

// PlatformShell.routes / staffProfile in the installed app: the customer's screens only. The staff screens are never
// named here, so their chunks are not in this build (staff have the partner and courier apps).
export const routes: PlatformShell['routes'] = () => null;

export const staffProfile: PlatformShell['staffProfile'] = () => null;
