import { useState } from 'react';
import { ShopButton } from '../../components/look';
import { checkoutTexts } from '../../i18n/extra/checkout';
import { signinTexts } from '../../i18n/extra/signin';
import { getUzPhoneDigits, UZ_PHONE_PREFIX } from '../../lib/phone';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import { readFailure } from '../signin/answers';
import { CodeForm } from '../signin/CodeForm';
import { Dialog, FormError } from '../signin/ui';
import { failureText, maskedPhone } from '../signin/words';
import { inAMinute, isOk, useCall } from './useCall';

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
    if (!isOk(answer)) return setError(failureText(signin, readFailure(answer, 'send')));
    setSent(({ times }) => ({ resendAt: inAMinute(), times: times + 1 }));
    setStep('code');
  };
  const verify = async (code: string) => {
    setError(null);
    const answer = await call(() => api.post('/phone/verify-code', { phone, code }));
    if (!answer) return;
    if (!isOk(answer)) return setError(failureText(signin, readFailure(answer, 'code')));
    updateUser({ phone_verified_at: new Date().toISOString() });
    setStep('done');
  };

  return (
    <Dialog open onClose={onClose} busy={busy} title={title}>
      <div className="flex flex-col gap-4">
        {step === 'done' ? (
          <>
            <p role="status" className="text-item text-fg">
              {done}
            </p>
            <ShopButton fullWidth onClick={onClose}>
              {t('phoneClose')}
            </ShopButton>
          </>
        ) : (
          <>
            <p className="text-item text-fg-muted">{t(step === 'send' ? 'proveSend' : 'proveSent', { phone: maskedPhone(digits) })}</p>
            {step === 'code' ? (
              <CodeForm busy={busy} error={error} resendAt={sent.resendAt} resent={sent.times > 1} onCode={(code) => void verify(code)} onResend={() => void send()} onEdit={() => setError(null)} />
            ) : (
              <>
                <FormError message={error} />
                <ShopButton kind="main" fullWidth loading={busy} onClick={() => void send()}>
                  {signin('sendCode')}
                </ShopButton>
              </>
            )}
          </>
        )}
      </div>
    </Dialog>
  );
}
