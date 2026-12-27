import { useEffect, useState } from 'react';
import { Bell } from 'lucide-react';
import { Button, Card } from '../../components/ui';
import { checkoutTexts, type CheckoutText } from '../../i18n/extra/checkout';
import { platform, type PushPermission } from '../../platform';

const STATE: Record<PushPermission, CheckoutText> = {
  granted: 'pushRowOn',
  prompt: 'pushRowOff',
  denied: 'pushRowDenied',
  unsupported: 'pushRowUnsupported',
};

/** Whether this phone shows our notifications, and the switch. Installed app only: Telegram brings the bot's messages. */
export function PushRow() {
  return platform.features.signOut ? <PushState /> : null;
}

function PushState() {
  const t = checkoutTexts.use();
  const [permission, setPermission] = useState<PushPermission | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let gone = false;
    const read = () =>
      void platform.push().permission().then(
        (state) => !gone && setPermission(state),
        () => !gone && setPermission('unsupported'),
      );
    read();
    // Changed in the phone's settings meanwhile
    const stop = platform.lifecycle().onForeground(read);
    return () => {
      gone = true;
      stop();
    };
  }, []);

  if (permission === null) return null;
  const ask = async () => {
    setBusy(true);
    setPermission(await platform.push().request().catch((): PushPermission => 'unsupported'));
    setBusy(false);
  };
  return (
    <Card className="flex flex-wrap items-center gap-3">
      <Bell aria-hidden="true" className="size-5 shrink-0 text-brand" />
      <div role="status" className="min-w-0 flex-1 basis-40">
        <h2 className="text-body font-medium text-fg">{t('pushRowTitle')}</h2>
        <p className="text-footnote text-fg-muted">{t(STATE[permission])}</p>
      </div>
      {permission === 'prompt' && (
        <Button variant="secondary" loading={busy} onClick={() => void ask()}>
          {t('pushAllow')}
        </Button>
      )}
    </Card>
  );
}
