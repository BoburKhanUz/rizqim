import { useEffect, useState } from 'react';
import { Phone, ShieldCheck, UserRound, X } from 'lucide-react';
import { ListRow } from '../../components/look';
import { deletionTexts } from '../../i18n/extra/accountDeletion';
import { checkoutTexts } from '../../i18n/extra/checkout';
import { profileTexts } from '../../i18n/extra/profile';
import { showConfirm } from '../../lib/dialogs';
import { leaveAccount } from '../../lib/leaveAccount';
import { hapticFeedback } from '../../lib/telegram';
import { platform } from '../../platform';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import { answerOf } from '../account-deletion/server';
import { useDeletion } from '../account-deletion/state';
import { proofIsOld } from './proof';
import { ProveNumberDialog } from './ProveNumberDialog';
import { SettingsGroup } from './SettingsGroup';

// Telegram: is there an installed app to sign in to at all (GET /app/config `enabled`)? Asked only when the number is not proved
function useAppIsOpen(ask: boolean): boolean {
  const [open, setOpen] = useState(false);
  useEffect(() => {
    if (!ask) return;
    let gone = false;
    void answerOf(api.get('/app/config')).then((answer) => {
      if (!gone) setOpen(answer.status === 200 && answer.data?.enabled === true);
    });
    return () => {
      gone = true;
    };
  }, [ask]);
  return ask && open;
}

// The installed app's version: the first thing support asks for
export function AppVersion() {
  const t = checkoutTexts.use();
  const [version, setVersion] = useState<string | null>(null);
  useEffect(() => {
    let gone = false;
    void platform.version().then((known) => {
      if (!gone) setVersion(known);
    });
    return () => {
      gone = true;
    };
  }, []);
  return version && <p className="mt-6 text-center text-note text-fg-muted">{t('appVersion', { version })}</p>;
}

/** The settings' last group: the number, signing out, deleting the account. Shows nothing when none of them applies. */
export function AccountRows() {
  const t = checkoutTexts.use();
  const tx = profileTexts.use();
  const deletion = deletionTexts.use();
  const user = useAuthStore((state) => state.user);
  const canDelete = useDeletion((state) => state.available);
  const [open, setOpen] = useState<'enable' | 'prove' | null>(null);
  const installed = platform.features.signOut;
  // null, not undefined: the server said that the number is not proved
  const canEnable = useAppIsOpen(!installed && Boolean(user?.phone) && user?.phone_verified_at === null);
  const mustProve = installed && user !== null && proofIsOld(user);
  const close = () => setOpen(null);
  const tap = () => hapticFeedback('light');
  const ask = (what: 'enable' | 'prove') => () => {
    tap();
    setOpen(what);
  };

  const signOut = async () => {
    tap();
    if (await showConfirm(t('signOutConfirm'), { confirmText: t('signOut'), careful: true })) leaveAccount();
  };

  return (
    <>
      {(installed || canEnable || canDelete) && (
        <SettingsGroup title={t('accountTitle')}>
          {mustProve && <ListRow icon={ShieldCheck} title={t('proveNumber')} note={t('proveNumberHint')} onClick={ask('prove')} />}
          {canEnable && <ListRow icon={ShieldCheck} title={t('enablePhoneSignIn')} note={t('enablePhoneSignInHint')} onClick={ask('enable')} />}
          {installed && <ListRow icon={Phone} title={t('changePhone')} to="/profile/phone" onClick={tap} />}
          {installed && <ListRow icon={UserRound} title={tx('signOut')} onClick={() => void signOut()} />}
          {canDelete && <ListRow icon={X} title={deletion('row')} danger to="/profile/delete" onClick={tap} />}
        </SettingsGroup>
      )}
      {/* Outside the condition: the row goes away once it is done, the last word of the dialog stays */}
      {open === 'enable' && <ProveNumberDialog title={t('enablePhoneSignIn')} done={t('enablePhoneSignInDone')} onClose={close} />}
      {open === 'prove' && <ProveNumberDialog title={t('proveNumber')} done={t('proveNumberDone')} onClose={close} />}
    </>
  );
}
