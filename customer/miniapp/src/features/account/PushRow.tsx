import { useEffect, useState } from 'react';
import { Bell } from 'lucide-react';
import { ListRow, ShopButton } from '../../components/look';
import { checkoutTexts, type CheckoutText } from '../../i18n/extra/checkout';
import { profileTexts } from '../../i18n/extra/profile';
import { platform, type PushPermission } from '../../platform';

const STATE: Record<PushPermission, CheckoutText> = {
  granted: 'pushRowOn',
  prompt: 'pushRowOff',
  denied: 'pushRowDenied',
  unsupported: 'pushRowUnsupported',
};

// Whether this phone shows our notifications, and the way to turn them on. Null until the phone has said
function usePushPermission() {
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

  const ask = async () => {
    setBusy(true);
    setPermission(await platform.push().request().catch((): PushPermission => 'unsupported'));
    setBusy(false);
  };
  return { permission, busy, ask };
}

function AskButton({ busy, ask }: { busy: boolean; ask: () => Promise<void> }) {
  const t = checkoutTexts.use();
  return (
    <ShopButton size="sm" loading={busy} onClick={() => void ask()}>
      {t('pushAllow')}
    </ShopButton>
  );
}

// Both are the installed app's only: Telegram brings the bot's messages.

/** On the notifications' own page: a card. */
export function PushRow() {
  return platform.features.signOut ? <PushCard /> : null;
}

/** In the settings: a row. */
export function PushSetting() {
  return platform.features.signOut ? <PushSettingRow /> : null;
}

function PushCard() {
  const t = checkoutTexts.use();
  const tx = profileTexts.use();
  const { permission, busy, ask } = usePushPermission();
  if (permission === null) return null;
  return (
    <div className="flex flex-wrap items-center gap-3 rounded-[20px] bg-soft p-4">
      <Bell aria-hidden="true" className="size-[22px] shrink-0" />
      <p role="status" className="min-w-0 flex-1 basis-40 text-body font-semibold break-words">
        {permission === 'prompt' ? tx('pushAsk') : t(STATE[permission])}
      </p>
      {permission === 'prompt' && <AskButton busy={busy} ask={ask} />}
    </div>
  );
}

function PushSettingRow() {
  const t = checkoutTexts.use();
  const { permission, busy, ask } = usePushPermission();
  if (permission === null) return null;
  const on = permission === 'granted';
  return (
    <ListRow
      icon={Bell}
      title={t('pushRowTitle')}
      note={!on && t(STATE[permission])}
      value={on && t(STATE.granted)}
      end={permission === 'prompt' && <AskButton busy={busy} ask={ask} />}
    />
  );
}
