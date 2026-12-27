import { ShoppingBag } from 'lucide-react';
import { platformTexts } from '../../i18n/extra/platform';
import type { PlatformShell } from '../types';

// PlatformShell.Gate in the installed app. C1-W2 replaces this with the sign-in screens (phone, code, Telegram
// approval, name), the renewal and the pending-deletion screen, and lets `children` (the app) render once signed in.
// Until then nobody can sign in, so the app's own screens never render.
export const Gate: PlatformShell['Gate'] = () => {
  const t = platformTexts.use();
  return (
    <div data-testid="app-sign-in-gate" className="fixed inset-0 z-50 flex flex-col items-center justify-center gap-3 bg-page p-inset-screen text-center">
      <span className="flex size-16 items-center justify-center rounded-full bg-brand text-on-brand">
        <ShoppingBag aria-hidden="true" className="size-8" />
      </span>
      <h1 className="text-title font-bold text-fg">{t('gateTitle')}</h1>
      <p className="max-w-xs text-body text-fg-muted">{t('gateText')}</p>
    </div>
  );
};
