import { useEffect, useState } from 'react';
import { ChevronRight, LogOut, Phone, ShieldCheck, Trash2, type LucideIcon } from 'lucide-react';
import { Card, Section } from '../../components/ui';
import { deletionTexts } from '../../i18n/extra/accountDeletion';
import { checkoutTexts } from '../../i18n/extra/checkout';
import { showConfirm } from '../../lib/dialogs';
import { leaveAccount } from '../../lib/leaveAccount';
import { hapticFeedback } from '../../lib/telegram';
import { platform } from '../../platform';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import { DeletionDialog } from '../account-deletion/DeletionDialog';
import { answerOf } from '../account-deletion/server';
import { useDeletion } from '../account-deletion/state';
import { proofIsOld } from './proof';
import { PhoneChangeDialog, ProveNumberDialog } from './AccountDialogs';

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

function Row({ icon: Icon, title, hint, danger = false, onClick }: { icon: LucideIcon; title: string; hint?: string; danger?: boolean; onClick: () => void }) {
  return (
    <button
      type="button"
      onClick={() => {
        hapticFeedback('light');
        onClick();
      }}
      className="flex min-h-14 w-full cursor-pointer items-center gap-3 rounded-card px-4 py-2 text-left focus-visible:outline-2 focus-visible:outline-brand"
    >
      <Icon aria-hidden="true" className={`size-5 shrink-0 ${danger ? 'text-danger' : 'text-brand'}`} />
      <span className="min-w-0 flex-1">
        <span className={`block text-body font-medium ${danger ? 'text-danger' : 'text-fg'}`}>{title}</span>
        {hint && <span className="block text-footnote text-fg-muted">{hint}</span>}
      </span>
      <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-muted" />
    </button>
  );
}

// The installed app's version: the first thing support asks for
function AppVersion() {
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
  return version && <p className="text-center text-footnote text-fg-muted">{t('appVersion', { version })}</p>;
}

type Open = 'phone' | 'enable' | 'prove' | 'delete' | null;

/** The end of the profile: the number, signing out, deleting the account. Shows nothing when none of them applies. */
export function AccountSection() {
  const t = checkoutTexts.use();
  const deletion = deletionTexts.use();
  const user = useAuthStore((state) => state.user);
  const canDelete = useDeletion((state) => state.available);
  const [open, setOpen] = useState<Open>(null);
  const installed = platform.features.signOut;
  // null, not undefined: the server said that the number is not proved
  const canEnable = useAppIsOpen(!installed && Boolean(user?.phone) && user?.phone_verified_at === null);
  const mustProve = installed && user !== null && proofIsOld(user);
  const close = () => setOpen(null);

  const signOut = async () => {
    if (await showConfirm(t('signOutConfirm'), { confirmText: t('signOut') })) leaveAccount();
  };

  return (
    <>
      {(installed || canEnable || canDelete) && (
        <Section title={t('accountTitle')}>
          <Card padded={false} className="flex flex-col divide-y divide-line">
            {mustProve && <Row icon={ShieldCheck} title={t('proveNumber')} hint={t('proveNumberHint')} onClick={() => setOpen('prove')} />}
            {canEnable && <Row icon={ShieldCheck} title={t('enablePhoneSignIn')} hint={t('enablePhoneSignInHint')} onClick={() => setOpen('enable')} />}
            {installed && <Row icon={Phone} title={t('changePhone')} onClick={() => setOpen('phone')} />}
            {installed && <Row icon={LogOut} title={t('signOut')} onClick={() => void signOut()} />}
            {canDelete && <Row icon={Trash2} title={deletion('row')} danger onClick={() => setOpen('delete')} />}
          </Card>
        </Section>
      )}
      <AppVersion />
      {/* Outside the condition: the row goes away once it is done, the last word of the dialog stays */}
      {open === 'phone' && <PhoneChangeDialog onClose={close} />}
      {open === 'enable' && <ProveNumberDialog title={t('enablePhoneSignIn')} done={t('enablePhoneSignInDone')} onClose={close} />}
      {open === 'prove' && <ProveNumberDialog title={t('proveNumber')} done={t('proveNumberDone')} onClose={close} />}
      {open === 'delete' && <DeletionDialog onClose={close} />}
    </>
  );
}
