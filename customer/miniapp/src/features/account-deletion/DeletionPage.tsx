import { useRef, useState, type ReactNode } from 'react';
import { formatDate } from '@rizqim/ui';
import { ActionBar, ShopButton } from '../../components/look';
import { useFullScreenPage } from '../../components/navigation/fullScreen';
import { PageHeader } from '../../components/ui';
import { useIsOpen } from '../../hooks/useIsOpen';
import { useSettled } from '../../hooks/useSettled';
import { deletionTexts } from '../../i18n/extra/accountDeletion';
import { signinTexts } from '../../i18n/extra/signin';
import { formatMoney } from '../../lib/format';
import { parseAmount } from '../../lib/money';
import { getUzPhoneDigits } from '../../lib/phone';
import { leaveAccount } from '../../lib/leaveAccount';
import { withNodes } from '../../lib/withNodes';
import { platform } from '../../platform';
import { useBackLayer } from '../../platform/hooks';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import { useLanguageStore } from '../../store/languageStore';
import { readFailure, type ServerAnswer } from '../signin/answers';
import { CodeForm } from '../signin/CodeForm';
import { FormError } from '../signin/ui';
import { failureText, maskedPhone } from '../signin/words';
import { answerOf, WAIT_AT_MOST } from './server';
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
    <section className="flex flex-col gap-2">
      <h2 className="text-[18px]/6 font-extrabold">{title}</h2>
      <ul className="flex list-disc flex-col gap-2 pl-4 text-body marker:text-fg-muted">{children}</ul>
    </section>
  );
}

/** Asking for the account to be deleted: what is lost and what stays, then the proof (docs/PHASE9_PLAN.md 3.1). */
export function DeletionPage({ onClose }: { onClose: () => void }) {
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
  const open = useIsOpen();
  const settled = useSettled(`${step.name} ${proof}`);
  useFullScreenPage();
  const money = (amount: number) => formatMoney(amount, language);
  const digits = getUzPhoneDigits(user?.phone);
  const phone = digits ? maskedPhone(digits) : user?.phone ?? '';

  const call = async (request: () => Promise<{ status?: number; data?: unknown }>, then: (answer: ServerAnswer) => void, no: (answer: ServerAnswer) => void = refused) => {
    if (running.current) return;
    running.current = true;
    setBusy(true);
    setError(null);
    const answer = await answerOf(request());
    running.current = false;
    setBusy(false);
    if (answer.status >= 200 && answer.status < 300) then(answer);
    else no(answer);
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
    return call(() => api.post('/me/deletion/code', undefined, WAIT_AT_MOST), () => setStep({ name: 'code', resendAt: Date.now() + RESEND_AFTER_MS, resent: again }));
  };

  const request = (code?: string) => {
    const { token } = useAuthStore.getState();
    return call(
      () => api.post('/me/deletion', { ...(code ? { code } : {}), ...(keshbek > 0 ? { forfeit_keshbek: true } : {}) }, WAIT_AT_MOST),
      (answer) => {
        const waiting = readWaiting(answer.data) ?? { executeAfter: null, heldReason: null };
        // The server has ended every session, this one too. In Telegram the waiting screen takes the app's place and the
        // next request signs in again by itself; the installed app says goodbye first
        if (!platform.features.signOut) deletionAsked(waiting, token);
        else if (open.current) setStep({ name: 'done', waiting });
        else leaveAccount();
      },
      (answer) => {
        if (answer.status !== 0) return refused(answer, code);
        // It may have been taken all the same. Asked again, the server answers the request that stands. Meanwhile the account
        // says it: Telegram then shows the waiting screen (state.ts), the installed app, signed out by the server, its sign-in
        setError(t('errNoAnswer'));
        void api.get('/user', WAIT_AT_MOST).catch(() => {});
      },
    );
  };

  const done = step.name === 'done';
  // Asked, the server may already have ended the session: its answer is waited for. Then the only way is out of the account
  useBackLayer(busy || done, done ? leaveAccount : () => {});

  return (
    <div className="px-5 pb-4 animate-fade-in">
      <PageHeader title={done ? t('doneTitle') : t('title')} back={!done && !busy} />
      <div className="mt-2 flex flex-col gap-5">
        {step.name === 'explain' && (
          <>
            <p className="text-item">{withNodes(t('wait'), { when: <b>{t('waitWhen')}</b> })}</p>
            <Facts title={t('lostTitle')}>
              {keshbek > 0 && <li className="font-bold">{t('lostKeshbek', { amount: money(keshbek) })}</li>}
              <li>{t('lostPerson')}</li>
              <li>{t(platform.features.signOut ? 'lostAddressesApp' : 'lostAddresses')}</li>
              <li>{t('lostSettings')}</li>
            </Facts>
            <Facts title={t('staysTitle')}>
              {keshbek < 0 ? <li className="font-bold">{t('staysDebt', { amount: money(-keshbek) })}</li> : <li>{t('staysDebtAny')}</li>}
              <li>{t('staysPromo')}</li>
              <li>{t('staysOrders')}</li>
              <li>{t('staysReviews')}</li>
            </Facts>
            <p className="text-body text-fg-muted">{t('owed')}</p>
            {keshbek > 0 && (
              <label className="flex min-h-14 cursor-pointer items-center gap-3.5 rounded-[20px] bg-danger-soft px-4.5 py-4 text-item font-bold text-danger-soft-fg">
                <input type="checkbox" checked={agreed} disabled={busy} onChange={(event) => setAgreed(event.target.checked)} className="size-[22px] shrink-0 accent-danger" />
                {t('agreeKeshbek', { amount: money(keshbek) })}
              </label>
            )}
            <ActionBar className="gap-1 pb-3">
              <FormError message={error} />
              <ShopButton kind="main" fullWidth disabled={busy} onClick={onClose}>
                {t('keep')}
              </ShopButton>
              <ShopButton kind="link" fullWidth className="enabled:text-danger-soft-fg" loading={busy} disabled={keshbek > 0 && !agreed} onClick={() => void (proof === null ? sendCode() : settled() && request(proof || undefined))}>
                {t('continue')}
              </ShopButton>
            </ActionBar>
          </>
        )}
        {step.name === 'code' && (
          <>
            <p className="text-item text-fg-muted">{t('codeText', { phone })}</p>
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
            <p className="text-item">{t('confirmText')}</p>
            <ActionBar className="gap-1 pb-3">
              <FormError message={error} />
              {/* The other way round than on the first step: where "continue" stood is the way to keep the account */}
              <ShopButton kind="link" fullWidth className="enabled:text-danger-soft-fg" loading={busy} onClick={() => void (settled() && request())}>
                {t('confirm')}
              </ShopButton>
              <ShopButton kind="main" fullWidth disabled={busy} onClick={onClose}>
                {t('keep')}
              </ShopButton>
            </ActionBar>
          </>
        )}
        {step.name === 'reauth' && (
          <>
            <p role="alert" className="text-item">
              {t('errReauth')}
            </p>
            <ActionBar>
              <ShopButton kind="main" fullWidth onClick={() => platform.close()}>
                {t('close')}
              </ShopButton>
            </ActionBar>
          </>
        )}
        {step.name === 'done' && (
          <>
            <div role="status" className="flex flex-col gap-2 text-item">
              {step.waiting.executeAfter && <p>{t('doneOn', { date: formatDate(step.waiting.executeAfter, language) })}</p>}
              <p>{t('doneCancel')}</p>
            </div>
            <ActionBar>
              <ShopButton kind="main" fullWidth onClick={leaveAccount}>
                {t('done')}
              </ShopButton>
            </ActionBar>
          </>
        )}
      </div>
    </div>
  );
}
