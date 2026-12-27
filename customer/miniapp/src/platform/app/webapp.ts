// What lib/telegram has always exported, in the installed app: there is no Telegram, so no launch data and no Telegram
// user; `hapticFeedback` is the device's (./native.ts). The raw WebApp object (`tg`) does not exist in this build: an
// import of it fails the build.
import type { HapticImpact, HapticNotification } from '../types';
import { native } from './native';

export const initTelegramApp = (): void => {};

export const getTelegramUser = (): { id: number } | undefined => undefined;

export const getInitData = (): string => '';

export const hapticFeedback = (style: HapticImpact | HapticNotification = 'light'): void => {
  native().haptic(style);
};
