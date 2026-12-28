import { useRef, useState } from 'react';
import { formatDate } from '@rizqim/ui';
import { deletionTexts } from '../../i18n/extra/accountDeletion';
import { signinTexts, type SigninText } from '../../i18n/extra/signin';
import { siteBaseUrl } from '../../lib/legalLinks';
import { platform } from '../../platform';
import api from '../../services/api';
import { useLanguageStore } from '../../store/languageStore';
import { readFailure } from '../signin/answers';
import { Help, Screen } from '../signin/parts';
import { Button, FormError } from '../signin/ui';
import { failureText } from '../signin/words';
import { answerOf } from './server';
import { mustReopen, setWaiting, useDeletion, type WaitingDeletion } from './state';

const HELD: Record<string, SigninText> = {
  refund_due: 'deletionHeldRefund',
  open_order: 'deletionHeldOrder',
  open_complaint: 'deletionHeldComplaint',
  new_date_pending: 'deletionHeldDate',
  // K2: a former courier's account with a store; only a debt may come with the day the deletion goes ahead anyway
  courier_credit: 'deletionHeldCourierCredit',
  courier_debt: 'deletionHeldCourierDebt',
};

export default function WaitingForDeletion() {
  const deletion = useDeletion((state) => state.waiting);
  return deletion && <WaitingScreen deletion={deletion} />;
}

/**
 * In place of the Mini App while its account waits to be deleted: until when, what holds it, and the way back. (The
 * installed app has the same screen before its own doors: src/platform/app/Gate.tsx.)
 */
export function WaitingScreen({ deletion }: { deletion: WaitingDeletion }) {
  const t = signinTexts.use();
  const own = deletionTexts.use();
  const { language } = useLanguageStore();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [reopen, setReopen] = useState(mustReopen);
  const running = useRef(false);
  const held = deletion.heldReason ? HELD[deletion.heldReason] : undefined;
  const debtUntil = deletion.heldReason === 'courier_debt' ? deletion.executeAfter : null;

  const cancel = async () => {
    if (running.current) return;
    // The launch grew too old while this screen was open
    if (mustReopen()) return setReopen(true);
    running.current = true;
    setBusy(true);
    setError(null);
    const answer = await answerOf(api.post('/me/deletion/cancel'));
    running.current = false;
    // 409 not_requested: cancelled already
    if (answer.status === 200 || answer.data?.reason === 'not_requested') return setWaiting(null);
    setBusy(false);
    // The server's word on the launch
    if (mustReopen()) return setReopen(true);
    setError(failureText(t, readFailure(answer)));
  };

  return (
    <Screen
      title={t('deletionTitle')}
      text={
        <>
          <p>{debtUntil ? t('deletionHeldCourierDebtOn', { date: formatDate(debtUntil, language) }) : held ? t(held) : deletion.executeAfter ? t('deletionOn', { date: formatDate(deletion.executeAfter, language) }) : t('deletionNoDate')}</p>
          <p className="mt-2">{t('deletionLocked')}</p>
          {reopen && <p className="mt-2">{own('reopenToCancel')}</p>}
        </>
      }
      footer={<Help hints={['helpAccount']} supportUrl={siteBaseUrl()} openUrl={(url) => platform.openExternal(url)} />}
      focusTitle
    >
      <FormError message={error} />
      {reopen ? (
        <Button size="lg" fullWidth className="py-2" onClick={() => platform.close()}>
          {own('close')}
        </Button>
      ) : (
        <Button size="lg" fullWidth className="py-2" loading={busy} onClick={() => void cancel()}>
          {t('deletionCancel')}
        </Button>
      )}
    </Screen>
  );
}
