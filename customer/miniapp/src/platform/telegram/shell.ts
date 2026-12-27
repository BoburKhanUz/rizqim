import type { PlatformShell } from '../types';
import { Gate } from './Gate';
import { routes, staffProfile } from './routes';

export const shell: PlatformShell = { Gate, routes, staffProfile };
