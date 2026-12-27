import { useRef, useState, type ReactNode } from 'react';
import { formatDate } from '@rizqim/ui';
import { deletionTexts } from '../../i18n/extra/accountDeletion';
import { signinTexts } from '../../i18n/extra/signin';
import { formatMoney } from '../../lib/format';
import { parseAmount } from '../../lib/money';
import { getUzPhoneDigits } from '../../lib/phone';
import { leaveAccount } from '../../lib/leaveAccount';
import { platform } from '../../platform';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import { useLanguageStore } from '../../store/languageStore';
import { readFailure, type ServerAnswer } from '../signin/answers';
import { CodeForm } from '../signin/CodeForm';
import { Button, Dialog, FormError } from '../signin/ui';
import { failureText, maskedPhone } from '../signin/words';
import { answerOf } from './server';
import { deletionAsked, readWaiting, useDeletion, type WaitingDeletion } from './state';

const RESEND_AFTER_MS = 60_000;

type Step =
  | { name: 'explain' }
  | { name: 'code'; resendAt: number; resent: boolean }
  // An account without a proved phone: a fresh sign-in is its proof
  | { name: 'confirm' }
  | { name: 'reauth' }
  | { name: 'done'; waiting: WaitingDeletion };

function Facts({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-1.5">
      <h3 className="text-body font-bold text-fg">{title}</h3>
      <ul className="flex list-disc flex-col gap-1 pl-5 text-body text-fg-muted">{children}</ul>
    </section>
  );
}

/** Asking for the account to be deleted: what is lost and what stays, then the proof (docs/PHASE9_PLAN.md 3.1). */
export function DeletionDialog({ onClose }: { onClose: () => void }) {
  const t = deletionTexts.use();
  const signin = signinTexts.use();
  const { language } = useLanguageStore();
  const user = useAuthStore((state) => state.user);
  const [step, setStep] = useState<Step>({ name: 'explain' });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // The server's word on the balance, when it differs from what this screen knew
  const [keshbek, setKeshbek] = useState(user?.balance ?? 0);
  const [agreed, setAgreed] = useState(false);
  // A proof the server has not used yet: it asked about the cashback first. '': none is needed (no proved phone)
  const [proof, setProof] = useState<string | null>(null);
  const running = useRef(false);
  const money = (amount: number) => formatMoney(amount, language);
  const digits = getUzPhoneDigits(user?.phone);
  const phone = digits ? maskedPhone(digits) : user?.phone ?? '';

  const call = async (request: () => Promise<{ status?: number; data?: unknown }>, then: (answer: ServerAnswer) => void, code?: string) => {
    if (running.current) return;
    running.current = true;
    setBusy(true);
    setError(null);
    const answer = await answerOf(request());
    running.current = false;
    setBusy(false);
    if (answer.status >= 200 && answer.status < 300) then(answer);
    else refused(answer, code);
  };

  const refused = (answer: ServerAnswer, code?: string) => {
    switch (answer.data?.reason) {
      case 'active_orders':
        return setError(t('errActiveOrders'));
      case 'staff_account':
        return setError(t('errStaff'));
      case 'phone_not_verified':
        return setStep({ name: 'confirm' });
      case 'reauth_required':
        return setStep({ name: 'reauth' });
      case 'keshbek_confirmation_required': {
        const amount = parseAmount(answer.data.keshbek_at_stake ?? answer.data.balance) ?? keshbek;
        setKeshbek(amount);
        setAgreed(false);
        setProof(code ?? '');
        setStep({ name: 'explain' });
        return setError(t('errKeshbek', { amount: money(amount) }));
      }
      case 'account_deletion_off':
        useDeletion.setState({ available: false });
        return setError(t('errOff'));
      case 'code_invalid':
        // The kept one ran out meanwhile: another can be typed, or asked for
        setProof(null);
        if (step.name === 'explain') setStep({ name: 'code', resendAt: 0, resent: false });
        return setError(failureText(signin, readFailure(answer, 'code')));
      default:
        return setError(failureText(signin, readFailure(answer, step.name === 'code' ? 'code' : 'step')));
    }
  };

  const sendCode = () => {
    const again = step.name === 'code';
    return call(() => api.post('/me/deletion/code'), () => setStep({ name: 'code', resendAt: Date.now() + RESEND_AFTER_MS, resent: again }));
  };

  const request = (code?: string) =>
    call(
      () => api.post('/me/deletion', { ...(code ? { code } : {}), ...(keshbek > 0 ? { forfeit_keshbek: true } : {}) }),
      (answer) => {
        const waiting = readWaiting(answer.data) ?? { executeAfter: null, heldReason: null };
        // The server has ended every session, this one too. In Telegram the waiting screen takes the app's place and the
        // next request signs in again by itself; the installed app says goodbye first
        if (platform.features.signOut) setStep({ name: 'done', waiting });
        else deletionAsked(waiting);
      },
      code,
    );

  const leave = () => (step.name === 'done' ? leaveAccount() : onClose());

  return (
    <Dialog open onClose={leave} busy={busy} title={step.name === 'done' ? t('doneTitle') : t('title')}>
      <div className="flex flex-col gap-4">
        {step.name === 'explain' && (
          <>
            <p className="text-body text-fg">{t('wait')}</p>
            <Facts title={t('lostTitle')}>
              {keshbek > 0 && <li className="font-bold text-fg">{t('lostKeshbek', { amount: money(keshbek) })}</li>}
              <li>{t('lostPerson')}</li>
              <li>{t(platform.features.signOut ? 'lostAddressesApp' : 'lostAddresses')}</li>
              <li>{t('lostSettings')}</li>
            </Facts>
            <Facts title={t('staysTitle')}>
              {keshbek < 0 ? <li className="font-bold text-fg">{t('staysDebt', { amount: money(-keshbek) })}</li> : <li>{t('staysDebtAny')}</li>}
              <li>{t('staysPromo')}</li>
              <li>{t('staysOrders')}</li>
              <li>{t('staysReviews')}</li>
            </Facts>
            <p className="text-body text-fg-muted">{t('owed')}</p>
            {keshbek > 0 && (
              <label className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control bg-surface-2 px-3 py-2 text-body font-medium text-fg">
                <input type="checkbox" checked={agreed} disabled={busy} onChange={(event) => setAgreed(event.target.checked)} className="size-5 shrink-0 accent-brand" />
                {t('agreeKeshbek', { amount: money(keshbek) })}
              </label>
            )}
            <FormError message={error} />
            <Button variant="danger" size="lg" fullWidth className="py-2" loading={busy} disabled={keshbek > 0 && !agreed} onClick={() => void (proof === null ? sendCode() : request(proof || undefined))}>
              {t('continue')}
            </Button>
            <Button variant="secondary" fullWidth disabled={busy} onClick={onClose}>
              {t('keep')}
            </Button>
          </>
        )}
        {step.name === 'code' && (
          <>
            <p className="text-body text-fg-muted">{t('codeText', { phone })}</p>
            <CodeForm
              busy={busy}
              error={error}
              resendAt={step.resendAt}
              resent={step.resent}
              onCode={(code) => void request(code)}
              onResend={() => void sendCode()}
              onEdit={() => setError(null)}
            />
          </>
        )}
        {step.name === 'confirm' && (
          <>
            <p className="text-body text-fg">{t('confirmText')}</p>
            <FormError message={error} />
            <Button variant="danger" size="lg" fullWidth className="py-2" loading={busy} onClick={() => void request()}>
              {t('confirm')}
            </Button>
            <Button variant="secondary" fullWidth disabled={busy} onClick={onClose}>
              {t('keep')}
            </Button>
          </>
        )}
        {step.name === 'reauth' && (
          <>
            <p role="alert" className="text-body text-fg">
              {t('errReauth')}
            </p>
            <Button fullWidth onClick={() => platform.close()}>
              {t('close')}
            </Button>
          </>
        )}
        {step.name === 'done' && (
          <>
            <div role="status" className="flex flex-col gap-2 text-body text-fg">
              {step.waiting.executeAfter && <p>{t('doneOn', { date: formatDate(step.waiting.executeAfter, language) })}</p>}
              <p>{t('doneCancel')}</p>
            </div>
            <Button fullWidth onClick={leave}>
              {t('done')}
            </Button>
          </>
        )}
      </div>
    </Dialog>
  );
}
