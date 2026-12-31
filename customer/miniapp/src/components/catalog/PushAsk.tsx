import { useEffect, useState } from 'react';
import { Bell } from 'lucide-react';
import { checkoutTexts } from '../../i18n/extra/checkout';
import { platform } from '../../platform';
import { ShopButton } from '../look';

const ASKED_KEY = 'push-asked';

const wasAsked = (): boolean => {
  try {
    return localStorage.getItem(ASKED_KEY) !== null;
  } catch {
    return true; // nowhere to remember it: not asking beats asking every time
  }
};

// After the first order, once per phone: why, and only then the system's own question. Whatever the answer, it is not asked
// here again; the profile and the notifications page have the switch. Never in Telegram (no notifications of its own)
export function PushAsk() {
  const t = checkoutTexts.use();
  const [shown, setShown] = useState(false);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (wasAsked()) return;
    let gone = false;
    platform.push().permission().then(
      (permission) => {
        if (gone || permission !== 'prompt') return;
        localStorage.setItem(ASKED_KEY, '1');
        setShown(true);
      },
      () => {},
    );
    return () => {
      gone = true;
    };
  }, []);

  if (!shown) return null;
  const allow = async () => {
    setBusy(true);
    await platform.push().request().catch(() => {});
    setShown(false);
  };
  return (
    <section aria-label={t('pushTitle')} className="mt-4 flex flex-col gap-3 rounded-photo bg-soft px-4.5 py-4">
      <div className="flex items-start gap-3">
        <Bell aria-hidden="true" className="mt-px size-[22px] shrink-0" />
        <div>
          <h2 className="text-item font-bold text-fg">{t('pushTitle')}</h2>
          <p className="text-note text-fg-muted">{t('pushReason')}</p>
        </div>
      </div>
      <div className="flex flex-wrap gap-2 [&>*]:flex-1">
        <ShopButton kind="link" disabled={busy} onClick={() => setShown(false)}>
          {t('pushLater')}
        </ShopButton>
        <ShopButton size="sm" loading={busy} onClick={() => void allow()}>
          {t('pushAllow')}
        </ShopButton>
      </div>
    </section>
  );
}
