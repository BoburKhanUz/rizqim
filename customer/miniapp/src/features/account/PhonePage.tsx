import { useEffect, useEffectEvent, useId, useState, type ReactNode } from 'react';
import { ActionBar, ShopButton, TextField } from '../../components/look';
import { useFullScreenPage } from '../../components/navigation/fullScreen';
import { useLeave } from '../../components/navigation/useLeave';
import { PageHeader } from '../../components/ui';
import { useSettled } from '../../hooks/useSettled';
import { checkoutTexts, type CheckoutText } from '../../i18n/extra/checkout';
import { profileTexts } from '../../i18n/extra/profile';
import { signinTexts } from '../../i18n/extra/signin';
import { getUzPhoneDigits, UZ_PHONE_PREFIX } from '../../lib/phone';
import { platform } from '../../platform';
import { useBackLayer } from '../../platform/hooks';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import type { User } from '../../types';
import { WAIT_AT_MOST } from '../account-deletion/server';
import { readFailure, type ServerAnswer } from '../signin/answers';
import { CodeForm } from '../signin/CodeForm';
import { FormError, Spinner } from '../signin/ui';
import { failureText, groupPhone, maskedPhone, phoneDigits } from '../signin/words';
import { inAMinute, isOk, useCall } from './useCall';
import { phoneChangeWaits } from './waits';

const REFUSED: Record<string, CheckoutText> = {
  same_phone: 'phoneErrSame',
  phone_taken: 'phoneErrTaken',
  change_denied: 'phoneErrDenied',
  change_expired: 'phoneErrExpired',
  not_proved: 'phoneErrExpired',
  not_app_session: 'phoneErrUnavailable',
};
// After these the same change cannot go on
const OVER: readonly string[] = ['phone_taken', 'change_denied', 'change_expired', 'not_proved', 'not_app_session'];

const text = (value: unknown): string => (typeof value === 'string' ? value : '');

type Step =
  | { name: 'phone' }
  | { name: 'old'; token: string }
  | { name: 'telegram'; token: string; matchCode: string }
  | { name: 'new'; token: string }
  | { name: 'done' }
  | { name: 'over'; why: string };

/**
 * Changing the number the account signs in with: the old one is proved, then the new one. Installed app only: the server
 * refuses it to a Telegram session.
 */
export function PhonePage() {
  const t = checkoutTexts.use();
  const tx = profileTexts.use();
  const leave = useLeave('/profile/settings');
  const formId = useId();
  useFullScreenPage();
  const signin = signinTexts.use();
  const { user, updateUser } = useAuthStore();
  const [step, setStep] = useState<Step>({ name: 'phone' });
  const [digits, setDigits] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [resendAt, setResendAt] = useState(0);
  const { busy, call } = useCall();
  const { call: ask } = useCall();
  const settled = useSettled(step.name, false);
  // The server may be changing the number right now: its answer is waited for
  useBackLayer(busy, () => {});
  const [oldPhone] = useState(() => maskedPhone(getUzPhoneDigits(user?.phone) ?? ''));

  const refused = (answer: ServerAnswer, what: 'send' | 'code' | 'step') => {
    const reason = text(answer.data?.reason);
    const said = REFUSED[reason] ? t(REFUSED[reason]) : failureText(signin, readFailure(answer, what));
    if (OVER.includes(reason)) setStep({ name: 'over', why: said });
    else setError(said);
  };
  const go = (next: Step) => {
    setError(null);
    setResendAt(inAMinute());
    setStep(next);
  };

  const start = async () => {
    if (digits.length !== 9) return;
    setError(null);
    const answer = await call(() => api.post('/me/phone-change', { new_phone: `${UZ_PHONE_PREFIX}${digits}` }, WAIT_AT_MOST));
    if (!answer) return;
    const token = text(answer.data?.change_token);
    if (!isOk(answer) || token === '') return refused(answer, 'send');
    if (answer.data?.method === 'telegram') go({ name: 'telegram', token, matchCode: String(answer.data.match_code ?? '') });
    else go({ name: 'old', token });
  };

  const prove = async (token: string, code: string) => {
    setError(null);
    const answer = await call(() => api.post('/me/phone-change/prove', { change_token: token, code }, WAIT_AT_MOST));
    if (!answer) return;
    if (isOk(answer) && answer.data?.state === 'proved') go({ name: 'new', token });
    else refused(answer, 'code');
  };

  // Telegram's answer is waited for: asked now and then, and at once on the way back from Telegram
  const look = useEffectEvent(async () => {
    if (step.name !== 'telegram') return;
    const { token } = step;
    const answer = await ask(() => api.post('/me/phone-change/prove', { change_token: token }, WAIT_AT_MOST));
    if (!answer) return;
    if (isOk(answer) && answer.data?.state === 'proved') go({ name: 'new', token });
    // A lost or a too early question is asked again; only a clear refusal ends it
    else if (OVER.includes(text(answer.data?.reason))) refused(answer, 'step');
  });
  const waiting = step.name === 'telegram';
  useEffect(() => {
    if (!waiting) return;
    const timer = setInterval(() => void look(), phoneChangeWaits.poll);
    const stop = platform.lifecycle().onForeground(() => void look());
    return () => {
      clearInterval(timer);
      stop();
    };
  }, [waiting]);

  const finish = async (token: string, code: string) => {
    setError(null);
    const answer = await call(() => api.post('/me/phone-change/finish', { change_token: token, code }, WAIT_AT_MOST));
    if (!answer) return;
    if (!isOk(answer)) return refused(answer, 'code');
    const changed = answer.data?.user as Pick<User, 'phone' | 'phone_verified_at'> | undefined;
    // The number and its proof only: the rest of the account did not change here
    updateUser(changed?.phone ? { phone: changed.phone, phone_verified_at: changed.phone_verified_at } : { phone: `${UZ_PHONE_PREFIX}${digits}` });
    go({ name: 'done' });
  };

  // The new number stays in its field, to be asked for again
  const toNumber = () => {
    setError(null);
    setStep({ name: 'phone' });
  };
  const restart = () => {
    setDigits('');
    toNumber();
  };

  const body: Record<Step['name'], () => ReactNode> = {
    phone: () => (
      <>
        <p className="text-item text-fg-muted">{t('phoneNewText')}</p>
        <form id={formId} onSubmit={(event) => {
            event.preventDefault();
            if (settled()) void start();
          }}>
          <TextField
            label={t('phoneNewLabel')}
            hint={`${tx('phoneNote')} ${t('phoneLost')}`}
            error={error ?? undefined}
            prefix={UZ_PHONE_PREFIX}
            type="tel"
            inputMode="numeric"
            autoComplete="off"
            enterKeyHint="next"
            placeholder="90 123 45 67"
            value={groupPhone(digits)}
            readOnly={busy}
            autoFocus
            onChange={(event) => {
              setDigits(phoneDigits(event.target.value));
              setError(null);
            }}
          />
        </form>
        <ActionBar>
          <ShopButton kind="main" type="submit" form={formId} fullWidth loading={busy} disabled={digits.length !== 9}>
            {t('phoneContinue')}
          </ShopButton>
        </ActionBar>
      </>
    ),
    old: () =>
      step.name === 'old' && (
        <>
          <p className="text-item text-fg-muted">{t('phoneOldText', { phone: oldPhone })}</p>
          <CodeForm key="old" busy={busy} error={error} resendAt={resendAt} resent={false} onCode={(code) => void prove(step.token, code)} onResend={() => void start()} onEdit={() => setError(null)} />
          <p className="text-note text-fg-muted">{t('phoneLost')}</p>
        </>
      ),
    telegram: () =>
      step.name === 'telegram' && (
        <>
          <p className="text-item text-fg-muted">{t('phoneTelegramText')}</p>
          <p className="self-center rounded-panel bg-soft px-10 py-5 text-display font-extrabold">{step.matchCode}</p>
          <p role="status" className="flex items-center justify-center gap-2 text-note text-fg-muted">
            <Spinner className="size-4" />
            {t('phoneTelegramWait')}
          </p>
          <FormError message={error} />
        </>
      ),
    new: () =>
      step.name === 'new' && (
        <>
          <p className="text-item text-fg-muted">{t('phoneFinishText', { phone: maskedPhone(digits) })}</p>
          <CodeForm key="new" busy={busy} error={error} resendAt={resendAt} resent={false} onCode={(code) => void finish(step.token, code)} onResend={toNumber} onEdit={() => setError(null)} />
        </>
      ),
    done: () => (
      <>
        <p role="status" className="text-item">
          {t('phoneDone', { phone: maskedPhone(digits) })}
        </p>
        <ActionBar>
          <ShopButton kind="main" fullWidth onClick={leave}>
            {t('phoneClose')}
          </ShopButton>
        </ActionBar>
      </>
    ),
    over: () =>
      step.name === 'over' && (
        <>
          <FormError message={step.why} />
          <ActionBar>
            <ShopButton kind="main" fullWidth onClick={restart}>
              {t('phoneStartAgain')}
            </ShopButton>
          </ActionBar>
        </>
      ),
  };

  return (
    <div className="px-5 pb-4 animate-fade-in">
      <PageHeader title={t('phoneNewTitle')} back={!busy} />
      <div className="mt-2 flex flex-col gap-5">{body[step.name]()}</div>
    </div>
  );
}
