// What a person does with their number from the profile. Changing it (installed app only: the server refuses it to a
// Telegram session), and proving the one the account has (both builds, for different reasons).
import { useEffect, useEffectEvent, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { checkoutTexts, type CheckoutText } from '../../i18n/extra/checkout';
import { signinTexts } from '../../i18n/extra/signin';
import { getUzPhoneDigits, UZ_PHONE_PREFIX } from '../../lib/phone';
import { platform } from '../../platform';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import type { User } from '../../types';
import { readFailure, type ServerAnswer } from '../signin/answers';
import { answerOf } from '../account-deletion/server';
import { CodeForm } from '../signin/CodeForm';
import { phoneChangeWaits } from './waits';
import { Button, Dialog, Field, fieldClass, FormError, Spinner } from '../signin/ui';
import { failureText, groupPhone, maskedPhone, phoneDigits } from '../signin/words';

const RESEND_AFTER_MS = 60_000;
const inAMinute = () => Date.now() + RESEND_AFTER_MS;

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
const ok = (answer: ServerAnswer) => answer.status >= 200 && answer.status < 300;

/** One request at a time, however fast it is pressed. */
function useCall() {
  const [busy, setBusy] = useState(false);
  const running = useRef(false);
  const call = async (request: () => Promise<{ status?: number; data?: unknown }>): Promise<ServerAnswer | null> => {
    if (running.current) return null;
    running.current = true;
    setBusy(true);
    const answer = await answerOf(request());
    running.current = false;
    setBusy(false);
    return answer;
  };
  return { busy, call };
}

type Step =
  | { name: 'phone' }
  | { name: 'old'; token: string }
  | { name: 'telegram'; token: string; matchCode: string }
  | { name: 'new'; token: string }
  | { name: 'done' }
  | { name: 'over'; why: string };

export function PhoneChangeDialog({ onClose }: { onClose: () => void }) {
  const t = checkoutTexts.use();
  const signin = signinTexts.use();
  const { user, updateUser } = useAuthStore();
  const [step, setStep] = useState<Step>({ name: 'phone' });
  const [digits, setDigits] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [resendAt, setResendAt] = useState(0);
  const { busy, call } = useCall();
  const { call: ask } = useCall();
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

  const start = async (event?: FormEvent) => {
    event?.preventDefault();
    if (digits.length !== 9) return;
    setError(null);
    const answer = await call(() => api.post('/me/phone-change', { new_phone: `${UZ_PHONE_PREFIX}${digits}` }));
    if (!answer) return;
    const token = text(answer.data?.change_token);
    if (!ok(answer) || token === '') return refused(answer, 'send');
    if (answer.data?.method === 'telegram') go({ name: 'telegram', token, matchCode: String(answer.data.match_code ?? '') });
    else go({ name: 'old', token });
  };

  const prove = async (token: string, code: string) => {
    setError(null);
    const answer = await call(() => api.post('/me/phone-change/prove', { change_token: token, code }));
    if (!answer) return;
    if (ok(answer) && answer.data?.state === 'proved') go({ name: 'new', token });
    else refused(answer, 'code');
  };

  // Telegram's answer is waited for: asked now and then, and at once on the way back from Telegram
  const look = useEffectEvent(async () => {
    if (step.name !== 'telegram') return;
    const { token } = step;
    const answer = await ask(() => api.post('/me/phone-change/prove', { change_token: token }));
    if (!answer) return;
    if (ok(answer) && answer.data?.state === 'proved') go({ name: 'new', token });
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
    const answer = await call(() => api.post('/me/phone-change/finish', { change_token: token, code }));
    if (!answer) return;
    if (!ok(answer)) return refused(answer, 'code');
    const changed = answer.data?.user as Pick<User, 'phone' | 'phone_verified_at'> | undefined;
    // The number and its proof only: the rest of the account did not change here
    updateUser(changed?.phone ? { phone: changed.phone, phone_verified_at: changed.phone_verified_at } : { phone: `${UZ_PHONE_PREFIX}${digits}` });
    go({ name: 'done' });
  };

  const restart = () => {
    setError(null);
    setStep({ name: 'phone' });
  };

  const body: Record<Step['name'], () => ReactNode> = {
    phone: () => (
      <form onSubmit={(event) => void start(event)} className="flex flex-col gap-4">
        <p className="text-body text-fg-muted">{t('phoneNewText')}</p>
        <Field label={t('phoneNewLabel')} error={error}>
          {(control) => (
            <div className="flex items-center gap-2">
              <span aria-hidden="true" className="text-headline font-bold text-fg">
                {UZ_PHONE_PREFIX}
              </span>
              <input
                {...control}
                type="tel"
                inputMode="numeric"
                autoComplete="off"
                enterKeyHint="next"
                placeholder="90 123 45 67"
                value={groupPhone(digits)}
                readOnly={busy}
                onChange={(event) => {
                  setDigits(phoneDigits(event.target.value));
                  setError(null);
                }}
                className={`${fieldClass} min-w-0 flex-1`}
                data-autofocus
              />
            </div>
          )}
        </Field>
        <Button type="submit" size="lg" fullWidth className="py-2" loading={busy} disabled={digits.length !== 9}>
          {t('phoneContinue')}
        </Button>
      </form>
    ),
    old: () =>
      step.name === 'old' && (
        <>
          <p className="text-body text-fg-muted">{t('phoneOldText', { phone: oldPhone })}</p>
          <CodeForm key="old" busy={busy} error={error} resendAt={resendAt} resent={false} onCode={(code) => void prove(step.token, code)} onResend={() => void start()} onEdit={() => setError(null)} />
          <p className="text-footnote text-fg-muted">{t('phoneLost')}</p>
        </>
      ),
    telegram: () =>
      step.name === 'telegram' && (
        <>
          <p className="text-body text-fg-muted">{t('phoneTelegramText')}</p>
          <p className="self-center rounded-card bg-brand-soft px-8 py-4 text-title font-bold text-brand-soft-fg">{step.matchCode}</p>
          <p role="status" className="flex items-center justify-center gap-2 text-footnote text-fg-muted">
            <Spinner className="size-4" />
            {t('phoneTelegramWait')}
          </p>
          <FormError message={error} />
        </>
      ),
    new: () =>
      step.name === 'new' && (
        <>
          <p className="text-body text-fg-muted">{t('phoneFinishText', { phone: maskedPhone(digits) })}</p>
          <CodeForm key="new" busy={busy} error={error} resendAt={resendAt} resent={false} onCode={(code) => void finish(step.token, code)} onResend={restart} onEdit={() => setError(null)} />
        </>
      ),
    done: () => (
      <>
        <p role="status" className="text-body text-fg">
          {t('phoneDone', { phone: maskedPhone(digits) })}
        </p>
        <Button fullWidth onClick={onClose}>
          {t('phoneClose')}
        </Button>
      </>
    ),
    over: () =>
      step.name === 'over' && (
        <>
          <FormError message={step.why} />
          <Button fullWidth onClick={restart}>
            {t('phoneStartAgain')}
          </Button>
        </>
      ),
  };

  return (
    <Dialog open onClose={onClose} busy={busy} title={t('phoneNewTitle')}>
      <div className="flex flex-col gap-4">{body[step.name]()}</div>
    </Dialog>
  );
}

/** A code to the number the account already has: it opens the installed app to a Telegram account, and renews an old proof. */
export function ProveNumberDialog({ title, done, onClose }: { title: string; done: string; onClose: () => void }) {
  const t = checkoutTexts.use();
  const signin = signinTexts.use();
  const { user, updateUser } = useAuthStore();
  const digits = getUzPhoneDigits(user?.phone) ?? '';
  const phone = `${UZ_PHONE_PREFIX}${digits}`;
  const [step, setStep] = useState<'send' | 'code' | 'done'>('send');
  const [sent, setSent] = useState({ resendAt: 0, times: 0 });
  const [error, setError] = useState<string | null>(null);
  const { busy, call } = useCall();

  const send = async () => {
    setError(null);
    const answer = await call(() => api.post('/phone/send-code', { phone }));
    if (!answer) return;
    if (!ok(answer)) return setError(failureText(signin, readFailure(answer, 'send')));
    setSent(({ times }) => ({ resendAt: inAMinute(), times: times + 1 }));
    setStep('code');
  };
  const verify = async (code: string) => {
    setError(null);
    const answer = await call(() => api.post('/phone/verify-code', { phone, code }));
    if (!answer) return;
    if (!ok(answer)) return setError(failureText(signin, readFailure(answer, 'code')));
    updateUser({ phone_verified_at: new Date().toISOString() });
    setStep('done');
  };

  return (
    <Dialog open onClose={onClose} busy={busy} title={title}>
      <div className="flex flex-col gap-4">
        {step === 'done' ? (
          <>
            <p role="status" className="text-body text-fg">
              {done}
            </p>
            <Button fullWidth onClick={onClose}>
              {t('phoneClose')}
            </Button>
          </>
        ) : (
          <>
            <p className="text-body text-fg-muted">{t(step === 'send' ? 'proveSend' : 'proveSent', { phone: maskedPhone(digits) })}</p>
            {step === 'code' ? (
              <CodeForm busy={busy} error={error} resendAt={sent.resendAt} resent={sent.times > 1} onCode={(code) => void verify(code)} onResend={() => void send()} onEdit={() => setError(null)} />
            ) : (
              <>
                <FormError message={error} />
                <Button size="lg" fullWidth className="py-2" loading={busy} onClick={() => void send()}>
                  {signin('sendCode')}
                </Button>
              </>
            )}
          </>
        )}
      </div>
    </Dialog>
  );
}
