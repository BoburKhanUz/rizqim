// Telegram's WebApp object and the first calls on it. The only module that touches the SDK object directly; the rest of
// src/platform/telegram reads it through lib/telegram (the name the app and the unit tests know it by).
import WebApp from '@twa-dev/sdk';

export type TelegramWebApp = typeof WebApp;

// The WebApp object Telegram injects (telegram-web-app.js in index.html), else the one the SDK exposes.
export const tg: TelegramWebApp = window.Telegram?.WebApp || WebApp;

export const initTelegramApp = () => {
  if (typeof tg.ready === 'function') {
    tg.ready();
  }
  if (typeof tg.expand === 'function') {
    tg.expand(); // Use maximum screen height
  }
  // Colours are not set here: the page background comes from the design tokens (index.css) and lib/twa.ts follows
  // Telegram's theme (startTelegramChrome)
};

export const getTelegramUser = () => {
  return tg.initDataUnsafe?.user;
};

export const getInitData = () => {
  return tg.initData || '';
};

type NotificationStyle = 'success' | 'error' | 'warning';
type ImpactStyle = 'light' | 'medium' | 'heavy' | 'rigid' | 'soft';

const isNotificationStyle = (style: ImpactStyle | NotificationStyle): style is NotificationStyle =>
  style === 'success' || style === 'error' || style === 'warning';

export const hapticFeedback = (style: ImpactStyle | NotificationStyle = 'light') => {
  if (!tg.HapticFeedback) return;

  if (isNotificationStyle(style)) {
    if (typeof tg.HapticFeedback.notificationOccurred === 'function') {
      tg.HapticFeedback.notificationOccurred(style);
    }
  } else {
    if (typeof tg.HapticFeedback.impactOccurred === 'function') {
      tg.HapticFeedback.impactOccurred(style);
    }
  }
};
