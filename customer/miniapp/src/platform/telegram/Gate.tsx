import type { ReactNode } from 'react';
import { OnlyTelegramBlocker } from './OnlyTelegramBlocker';

const isDebugMode = import.meta.env.VITE_APP_DEBUG === 'true';

// PlatformShell.Gate for Telegram: securely block direct browser access (direct web open) in production / non-dev mode
export function Gate({ children }: { children: ReactNode }) {
  const isRunningOutsideTelegram = !window.Telegram || !window.Telegram.WebApp || !window.Telegram.WebApp.initData;
  const isDevMode = isDebugMode || new URLSearchParams(window.location.search).get('dev') === 'true';

  if (isRunningOutsideTelegram && !isDevMode) {
    return <OnlyTelegramBlocker />;
  }
  return children;
}
