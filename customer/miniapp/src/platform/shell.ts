// What stands around the app's own screens in the build this is: the gate and the routes besides the customer's.
// For App.tsx only: it loads the screens (see ./types.ts, PlatformShell).
import { shell as impl } from '#platform-impl/shell';
import type { PlatformShell } from './types';

export const shell: PlatformShell = impl;
