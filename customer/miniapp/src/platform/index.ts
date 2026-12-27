// The device services of the build this is (Telegram Mini App or installed app): see ./types.ts.
//
//   import { platform } from '../platform';
//   platform.openExternal(url);
import { device } from '#platform-impl/index';
import type { PlatformDevice } from './types';

export const platform: PlatformDevice = device;

export type * from './types';
